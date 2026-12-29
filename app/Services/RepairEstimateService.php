<?php

namespace App\Services;

use App\Helpers\StatusUpdateHelper;
use App\Jobs\SendFcmNotification;
use App\Models\Product;
use App\Models\RepairEstimate;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestQuotation;
use App\Notifications\CrmActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * In-house repair of a picked-up device:
 *
 *   received + diagnosed (product on_hold)
 *     -> estimate drafted and sent to the customer
 *     -> customer approves (app or via staff)  -> repair in progress (product in_progress)
 *        customer rejects                       -> revise, or return without repair
 *     -> repair completed: parts deducted from stock, invoice raised,
 *        product completed so the existing "Assign Return" step opens.
 */
class RepairEstimateService
{
    /** Product is in the workshop, diagnosed, and waiting for an estimate / approval / repair. */
    public const PRODUCT_AWAITING = 'on_hold';

    /** Product states in which a new repair estimate may be prepared. */
    public const ESTIMATE_ELIGIBLE_STATUSES = ['on_hold', 'diagnosis_completed', 'in_progress'];

    /** Approved estimate, repair being done. */
    public const PRODUCT_REPAIRING = 'in_progress';

    /**
     * Save a new estimate (draft, or sent straight away).
     *
     * @param  array<int, array{type:string, product_id?:int|null, description?:string|null, quantity:int, unit_price:float}>  $lines
     */
    public function create(ServiceRequestProduct $product, array $lines, array $meta, int $staffId, bool $send): RepairEstimate
    {
        $this->assertAwaitingEstimate($product);

        if (RepairEstimate::where('service_request_product_id', $product->id)->whereIn('status', ['draft', 'sent', 'approved'])->exists()) {
            throw ValidationException::withMessages(['items' => 'This device already has an open estimate. Cancel it before creating a new one.']);
        }

        [$items, $parts, $labour] = $this->buildItems($lines);
        $taxPercent = round((float) ($meta['tax_percent'] ?? 0), 2);
        $taxAmount = round(($parts + $labour) * $taxPercent / 100, 2);

        $pickup = ServiceRequestProductPickup::where('product_id', $product->id)->where('status', 'received')->latest('id')->first();

        $estimate = RepairEstimate::create([
            'estimate_number' => RepairEstimate::nextNumber(),
            'service_request_id' => $product->service_requests_id,
            'service_request_product_id' => $product->id,
            'pickup_id' => $pickup?->id,
            'items' => $items,
            'parts_total' => $parts,
            'labour_total' => $labour,
            'tax_percent' => $taxPercent,
            'tax_amount' => $taxAmount,
            'grand_total' => round($parts + $labour + $taxAmount, 2),
            'notes' => $meta['notes'] ?? null,
            'valid_until' => $meta['valid_until'] ?? now()->addDays(7)->toDateString(),
            'status' => 'draft',
            'created_by' => $staffId,
        ]);

        return $send ? $this->send($estimate) : $estimate;
    }

    public function send(RepairEstimate $estimate): RepairEstimate
    {
        if ($estimate->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft estimate can be sent.']);
        }

        $estimate->update(['status' => 'sent', 'sent_at' => now()]);

        $this->notifyCustomer(
            $estimate,
            'Repair estimate ready',
            "Estimate {$estimate->estimate_number} for your {$estimate->product?->name}: ₹".number_format((float) $estimate->grand_total, 2).'. Please approve or reject it in the app.',
            'repair_estimate_sent'
        );

        return $estimate;
    }

    /**
     * Customer decision. $via = customer_app (from the app) or staff (recorded by staff on the customer's behalf).
     */
    public function respond(RepairEstimate $estimate, bool $approve, string $via, ?string $note, ?int $staffId = null): RepairEstimate
    {
        if (! $estimate->awaitingCustomer()) {
            throw ValidationException::withMessages(['status' => 'This estimate is not waiting for the customer (status: '.$estimate->status.').']);
        }
        if ($estimate->valid_until && $estimate->valid_until->lt(today()) && $approve) {
            throw ValidationException::withMessages(['status' => 'This estimate expired on '.$estimate->valid_until->format('d M Y').'. Ask staff for a revised estimate.']);
        }

        DB::transaction(function () use ($estimate, $approve, $via, $note, $staffId) {
            $estimate->update([
                'status' => $approve ? 'approved' : 'rejected',
                'responded_at' => now(),
                'responded_via' => $via,
                'responded_by_staff_id' => $via === 'staff' ? $staffId : null,
                'response_note' => $note,
                'repair_status' => $approve ? 'in_progress' : 'not_started',
                'repair_started_at' => $approve ? now() : null,
            ]);

            if ($approve) {
                ServiceRequestProduct::whereKey($estimate->service_request_product_id)->update(['status' => self::PRODUCT_REPAIRING]);
                ServiceRequest::whereKey($estimate->service_request_id)->whereNotIn('status', ['completed', 'closed'])->update(['status' => 'in_progress']);
            }
        });

        $this->notifyStaff($estimate->fresh(), $approve ? 'Repair estimate approved' : 'Repair estimate rejected');

        return $estimate->fresh();
    }

    public function cancel(RepairEstimate $estimate): RepairEstimate
    {
        if (! in_array($estimate->status, ['draft', 'sent', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'An approved estimate cannot be cancelled; complete the repair instead.']);
        }

        $estimate->update(['status' => 'cancelled']);

        return $estimate;
    }

    /**
     * Finish the repair of an approved estimate: deduct the parts from stock,
     * record the work, raise / refresh the invoice and release the device for return.
     */
    public function completeRepair(RepairEstimate $estimate, string $repairNotes, int $staffId): RepairEstimate
    {
        if ($estimate->status !== 'approved' || $estimate->repair_status === 'completed') {
            throw ValidationException::withMessages(['status' => 'Only an approved estimate whose repair is still open can be completed.']);
        }

        DB::transaction(function () use ($estimate, $repairNotes, $staffId) {
            // Lock and check every part before touching any stock. Parts are deducted once:
            // a rework after a failed QC does not take them again.
            $needed = $estimate->parts_deducted_at ? collect() : collect($estimate->partLines())
                ->filter(fn ($line) => ! empty($line['product_id']))
                ->groupBy('product_id')
                ->map(fn ($lines) => (int) collect($lines)->sum('quantity'));

            $stock = Product::whereIn('id', $needed->keys())->lockForUpdate()->get()->keyBy('id');
            foreach ($needed as $productId => $quantity) {
                $part = $stock->get($productId);
                $free = $part ? \App\Services\Warehouse\StockFigures::free($part) : 0;
                if ($free < $quantity) {
                    throw ValidationException::withMessages(['stock' => 'Not enough stock for '.($part->product_name ?? 'part #'.$productId).': '.$free." available, {$quantity} needed."]);
                }
            }
            foreach ($needed as $productId => $quantity) {
                $part = $stock->get($productId);
                $left = (int) $part->stock_quantity - $quantity;
                $part->update(['stock_quantity' => $left, 'stock_status' => Product::stockStatusFor($left)]);
            }

            $estimate->update([
                'repair_status' => 'completed',
                'repair_completed_at' => now(),
                'repair_completed_by' => $staffId,
                'repair_notes' => $repairNotes,
                'parts_deducted_at' => $estimate->parts_deducted_at ?? ($needed->isNotEmpty() ? now() : null),
                // Device now goes to testing; it is released for return only when QC passes.
                'qc_status' => 'pending',
            ]);
        });

        return $estimate->fresh();
    }

    /**
     * Testing / quality check of a repaired device.
     * Pass: device is released for return, invoice raised, customer told.
     * Fail: repair goes back to in progress for rework and the workshop engineer is told.
     *
     * @param  array<int,string>  $checksPassed  keys of RepairEstimate::QC_CHECKS that passed
     */
    public function recordQc(RepairEstimate $estimate, bool $passed, array $checksPassed, string $notes, int $staffId): RepairEstimate
    {
        if ($estimate->repair_status !== 'completed' || $estimate->qc_status !== 'pending') {
            throw ValidationException::withMessages(['qc' => 'This repair is not waiting for a quality check.']);
        }
        $checklist = collect(RepairEstimate::QC_CHECKS)->map(fn ($label, $key) => in_array($key, $checksPassed, true))->all();
        if ($passed && in_array(false, $checklist, true)) {
            throw ValidationException::withMessages(['qc' => 'Every check must be ticked to pass QC. Mark it as failed if any check did not pass.']);
        }

        DB::transaction(function () use ($estimate, $passed, $checklist, $notes, $staffId) {
            $estimate->update([
                'qc_status' => $passed ? 'passed' : 'failed',
                'qc_checklist' => $checklist,
                'qc_notes' => $notes,
                'qc_by' => $staffId,
                'qc_at' => now(),
                'qc_failed_count' => $estimate->qc_failed_count + ($passed ? 0 : 1),
                'qc_history' => [...$estimate->qcAttempts(), [
                    'result' => $passed ? 'passed' : 'failed',
                    'checklist' => $checklist,
                    'notes' => $notes,
                    'by' => $staffId,
                    'at' => now()->toDateTimeString(),
                    'repair_notes' => $estimate->repair_notes,
                    'repaired_by' => $estimate->repair_completed_by,
                    'repaired_at' => $estimate->repair_completed_at?->toDateTimeString(),
                ]],
            ] + ($passed ? [] : [
                // Back to the bench.
                'repair_status' => 'in_progress',
                'repair_completed_at' => null,
            ]));

            if ($passed) {
                $this->finishProduct($estimate->product, trim($estimate->repair_notes."\nQC passed: ".$notes), $staffId, (float) $estimate->labour_total);
                $this->syncInvoice($estimate->service_request_id);
            }
        });

        if ($passed) {
            $this->notifyCustomer(
                $estimate,
                'Repair completed',
                "Your {$estimate->product?->name} has been repaired, tested and will be returned to you shortly.",
                'repair_completed'
            );
        } else {
            $this->notifyStaffMember($estimate->product?->workshop_engineer_id ?? $estimate->repair_completed_by, 'Repair failed QC',
                "{$estimate->product?->name} ({$estimate->estimate_number}) failed the quality check and needs rework: {$notes}", $estimate->service_request_id);
        }

        return $estimate->fresh();
    }

    /** Assign the device to an in-house (workshop) engineer. */
    public function assignWorkshopEngineer(ServiceRequestProduct $product, int $engineerId, int $staffId): void
    {
        $product->update(['workshop_engineer_id' => $engineerId, 'workshop_assigned_at' => now()]);

        if ($engineerId !== $staffId) {
            $this->notifyStaffMember($engineerId, 'Device assigned for repair',
                "{$product->name} (case #".($product->serviceRequest?->request_id ?? $product->service_requests_id).') has been assigned to you for in-house repair.', $product->service_requests_id);
        }
    }

    private function notifyStaffMember(?int $staffId, string $title, string $message, int $serviceRequestId): void
    {
        if (! $staffId) {
            return;
        }
        try {
            \App\Models\Staff::find($staffId)?->notify(new CrmActivityNotification([
                'title' => $title,
                'message' => $message,
                'category' => 'repair_estimate',
                'route_name' => 'service-request.view-quick-service-request',
                'url' => route('service-request.view-quick-service-request', $serviceRequestId),
                'created_at' => now()->toIso8601String(),
            ]));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Release a diagnosed device without repairing it: no repair needed,
     * or the customer declined the estimate.
     */
    public function releaseWithoutRepair(ServiceRequestProduct $product, string $reason, int $staffId): void
    {
        $this->assertAwaitingEstimate($product);

        if (RepairEstimate::where('service_request_product_id', $product->id)->whereIn('status', ['draft', 'sent', 'approved'])->exists()) {
            throw ValidationException::withMessages(['status' => 'Cancel or finish the open estimate first.']);
        }

        DB::transaction(fn () => $this->finishProduct($product, $reason, $staffId, null));
    }

    /** Device is ready to go back: hand it to the existing return flow. */
    private function finishProduct(ServiceRequestProduct $product, string $notes, int $staffId, ?float $labour): void
    {
        $update = [
            'status' => 'diagnosis_completed',
            'work_performed' => $notes,
            'work_performed_by' => $staffId,
            'work_performed_at' => now(),
        ];
        if ($labour !== null) {
            $update['service_charge'] = $labour;
        }
        $product->update($update);

        // Existing rule: all products diagnosis_completed -> completed -> "Assign Return" becomes available.
        StatusUpdateHelper::checkAllStatusConditions($product->service_requests_id);
    }

    /** One invoice per case, totalling every completed repair estimate of the case. */
    public function syncInvoice(int $serviceRequestId): void
    {
        $done = RepairEstimate::where('service_request_id', $serviceRequestId)
            ->where('status', 'approved')
            ->where('repair_status', 'completed')
            ->get();

        if ($done->isEmpty() || (float) $done->sum('grand_total') <= 0) {
            return;
        }

        $invoice = ServiceRequestQuotation::firstOrNew(['request_id' => $serviceRequestId]);
        if ($invoice->exists && $invoice->payment_status === 'paid') {
            return; // never rewrite a paid invoice
        }

        $parts = (float) $done->sum('parts_total');
        $labour = (float) $done->sum('labour_total');
        $tax = (float) $done->sum('tax_amount');

        $invoice->fill([
            'invoice_number' => $invoice->invoice_number ?: 'SRQ-'.date('Ymd').'-'.str_pad((string) $serviceRequestId, 4, '0', STR_PAD_LEFT),
            'invoice_date' => $invoice->invoice_date ?: now(),
            'due_date' => $invoice->due_date ?: now()->addDays(7),
            'service_charge_total' => $labour,
            'product_price_total' => $parts,
            'part_count' => (int) $done->sum(fn ($e) => collect($e->partLines())->sum('quantity')),
            'subtotal' => $parts + $labour,
            'total_tax' => $tax,
            'grand_total' => $parts + $labour + $tax,
            'payment_status' => $invoice->payment_status ?: 'unpaid',
        ])->save();
    }

    /** @return array{0: array, 1: float, 2: float} items, parts total, labour total */
    private function buildItems(array $lines): array
    {
        $items = [];
        $parts = 0.0;
        $labour = 0.0;

        $catalog = Product::whereIn('id', collect($lines)->pluck('product_id')->filter())->get()->keyBy('id');

        foreach ($lines as $line) {
            $type = $line['type'] ?? null;
            $quantity = max(1, (int) ($line['quantity'] ?? 1));
            $unitPrice = round(max(0, (float) ($line['unit_price'] ?? 0)), 2);
            $productId = $type === 'part' ? ($line['product_id'] ?? null) : null;
            $description = trim((string) ($line['description'] ?? ''));

            if ($type === 'part' && $productId) {
                $part = $catalog->get($productId);
                if (! $part) {
                    throw ValidationException::withMessages(['items' => 'A selected part no longer exists.']);
                }
                $description = $description ?: $part->product_name.($part->sku ? " ({$part->sku})" : '');
            }

            if (! in_array($type, ['part', 'labour'], true) || $description === '') {
                continue; // blank row from the form
            }

            $amount = round($quantity * $unitPrice, 2);
            $type === 'part' ? $parts += $amount : $labour += $amount;

            $items[] = [
                'type' => $type,
                'product_id' => $productId ? (int) $productId : null,
                'description' => $description,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => $amount,
            ];
        }

        if (empty($items)) {
            throw ValidationException::withMessages(['items' => 'Add at least one part or labour line.']);
        }

        return [$items, round($parts, 2), round($labour, 2)];
    }

    private function assertAwaitingEstimate(ServiceRequestProduct $product): void
    {
        if (! in_array($product->status, self::ESTIMATE_ELIGIBLE_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'This device is not waiting for a repair decision (status: '.$product->status.').']);
        }
    }

    private function notifyCustomer(RepairEstimate $estimate, string $title, string $body, string $type): void
    {
        try {
            $customer = $estimate->serviceRequest?->customer;
            if (! $customer) {
                return;
            }

            $customer->notify(new CrmActivityNotification([
                'title' => $title,
                'message' => $body,
                'category' => 'repair_estimate',
                'route_name' => $type,
                'url' => null,
                'created_at' => now()->toIso8601String(),
            ]));

            SendFcmNotification::dispatch([], $title, $body, [
                'type' => $type,
                'repair_estimate_id' => (string) $estimate->id,
                'service_request_id' => (string) $estimate->service_request_id,
            ], [$customer->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notifyStaff(RepairEstimate $estimate, string $title): void
    {
        try {
            $who = $estimate->responded_via === 'customer_app' ? 'Customer' : 'Staff (for the customer)';
            $payload = [
                'title' => $title,
                'message' => "{$who} {$estimate->status} estimate {$estimate->estimate_number} (₹".number_format((float) $estimate->grand_total, 2).')'
                    .($estimate->response_note ? ': '.$estimate->response_note : '.'),
                'category' => 'crm',
                'route_name' => 'service-request.repair-estimate-approval',
                'url' => route('service-request.view-quick-service-request', $estimate->service_request_id),
                'created_at' => now()->toIso8601String(),
            ];

            $staff = \App\Models\Staff::query()
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']))
                ->get();
            $staff->each(fn ($member) => $member->notify(new CrmActivityNotification($payload)));
            SendFcmNotification::dispatch($staff->pluck('id')->all(), $payload['title'], $payload['message'], ['category' => 'crm', 'url' => $payload['url']], []);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
