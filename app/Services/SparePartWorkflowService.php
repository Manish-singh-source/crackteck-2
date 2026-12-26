<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Notifications\CrmActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Web-panel steps of a spare part request that sit between the engineer's request
 * and the engineer receiving the part:
 *
 *   admin approved -> quotation sent to customer -> customer approves (app or recorded by staff)
 *   -> payment confirmed (when chargeable) -> issued from warehouse (serials verified, stock deducted)
 *   -> picked -> OTP handover -> used on the case.
 */
class SparePartWorkflowService
{
    /** Statuses in which the customer can still be quoted / can decide. */
    private const QUOTABLE = ['pending', 'admin_approved', 'warehouse_approved'];

    /** Statuses in which the part can be issued from the warehouse. */
    private const ISSUABLE = ['customer_approved', 'warehouse_approved', 'assigned', 'ap_approved'];

    public function sendQuote(Part $part, float $unitPrice, float $taxPercent, bool $chargeable, ?string $note): Part
    {
        if (! in_array($part->status, self::QUOTABLE, true)) {
            throw ValidationException::withMessages(['quote' => 'A quotation can only be sent before the customer has decided (status: '.$part->status.').']);
        }

        $qty = max(1, (int) $part->requested_quantity);
        $amount = $chargeable ? round($unitPrice * $qty * (1 + $taxPercent / 100), 2) : 0;

        $part->update([
            'unit_price' => $chargeable ? $unitPrice : 0,
            'tax_percent' => $chargeable ? $taxPercent : 0,
            'quoted_amount' => $amount,
            'quote_note' => $note,
            'quote_sent_at' => now(),
            'payment_status' => $chargeable ? 'pending' : 'not_required',
        ]);

        $name = $part->product?->product_name ?? 'spare part';
        $this->notifyCustomer($part, 'Spare part quotation',
            $chargeable
                ? "{$name} × {$qty} is needed for your service #{$part->serviceRequest?->request_id}: ₹".number_format($amount, 2).' incl. tax. Please approve in the app.'
                : "{$name} × {$qty} is needed for your service #{$part->serviceRequest?->request_id} at no charge (covered). Please approve in the app.",
            'part_quotation');

        return $part->fresh();
    }

    /** Customer decision taken by phone / in person and recorded by staff. */
    public function recordCustomerDecision(Part $part, bool $approved, string $note): Part
    {
        if (! in_array($part->status, self::QUOTABLE, true)) {
            throw ValidationException::withMessages(['decision' => 'The customer decision has already been recorded (status: '.$part->status.').']);
        }
        if (! $part->quote_sent_at) {
            throw ValidationException::withMessages(['decision' => 'Send the quotation to the customer first.']);
        }

        $part->update($approved
            ? ['status' => 'customer_approved', 'customer_approved_at' => now(), 'customer_decision_via' => 'staff', 'customer_decision_note' => $note]
            : ['status' => 'customer_rejected', 'customer_rejected_at' => now(), 'customer_decision_via' => 'staff', 'customer_decision_note' => $note]);

        return $part->fresh();
    }

    public function confirmPayment(Part $part, string $mode, ?string $reference, float $amount, int $staffId): Part
    {
        if ($part->payment_status !== 'pending') {
            throw ValidationException::withMessages(['payment' => $part->payment_status === 'paid' ? 'Payment is already confirmed.' : 'No payment is due for this part.']);
        }
        if (! $part->customer_approved_at || $part->status === 'customer_rejected') {
            throw ValidationException::withMessages(['payment' => 'The customer has not approved this part yet.']);
        }
        if (round($amount, 2) < round((float) $part->quoted_amount, 2)) {
            throw ValidationException::withMessages(['payment' => 'Amount received (₹'.number_format($amount, 2).') is less than the quotation (₹'.number_format((float) $part->quoted_amount, 2).').']);
        }

        $part->update([
            'payment_status' => 'paid',
            'payment_mode' => $mode,
            'payment_reference' => $reference,
            'paid_amount' => $amount,
            'paid_at' => now(),
            'payment_confirmed_by' => $staffId,
        ]);

        $this->notifyCustomer($part, 'Payment received', 'We received ₹'.number_format($amount, 2).' for '.($part->product?->product_name ?? 'the spare part').'. Thank you.', 'part_payment');

        return $part->fresh();
    }

    /**
     * Hand the part out of the warehouse: check approvals and payment, verify the serial
     * numbers being issued belong to this part and are in stock, then deduct stock.
     *
     * @param  array<int,string>  $serials
     */
    public function issue(Part $part, array $serials, int $staffId, ?int $warehouseId = null): Part
    {
        if (! $part->needsIssuance()) {
            throw ValidationException::withMessages(['issue' => 'The engineer already holds this part (stock in hand); nothing to issue.']);
        }
        if ($part->issued_at) {
            throw ValidationException::withMessages(['issue' => 'This part was already issued on '.$part->issued_at->format('d M Y, h:i A').'.']);
        }
        if (! in_array($part->status, self::ISSUABLE, true) || ! $part->customer_approved_at) {
            throw ValidationException::withMessages(['issue' => 'The customer must approve the part before it is issued (status: '.$part->status.').']);
        }
        if ($part->payment_status === 'pending') {
            throw ValidationException::withMessages(['issue' => 'Payment is pending. Confirm the payment before issuing the part.']);
        }

        $qty = max(1, (int) $part->requested_quantity);
        $serials = array_values(array_unique(array_filter(array_map('trim', $serials))));

        DB::transaction(function () use ($part, $serials, $qty, $staffId, $warehouseId) {
            $product = Product::whereKey($part->part_id)->lockForUpdate()->first();
            if (! $product) {
                throw ValidationException::withMessages(['issue' => 'The requested part no longer exists in the catalogue.']);
            }
            // Units promised to other approved requests or transfers are not free to hand out.
            if ($warehouseId && ($free = Warehouse\StockFigures::available($product->id, $warehouseId, ['part' => $part->id])) < $qty) {
                throw ValidationException::withMessages(['issue' => "Not enough free stock of {$product->product_name} in the selected warehouse: {$free} available, {$qty} needed."]);
            }
            if ((int) $product->stock_quantity < $qty) {
                throw ValidationException::withMessages(['issue' => "Not enough stock for {$product->product_name}: {$product->stock_quantity} available, {$qty} needed."]);
            }

            // Serial number verification: required when the part is tracked by serial.
            $tracked = $product->isSerialized();
            $issued = [];
            if ($tracked) {
                if (count($serials) !== $qty) {
                    throw ValidationException::withMessages(['serials' => "Scan or enter exactly {$qty} serial number(s) for {$product->product_name} (got ".count($serials).').']);
                }
                foreach ($serials as $sn) {
                    $serial = ProductSerial::where(fn ($q) => $q->where('auto_generated_serial', $sn)->orWhere('manual_serial', $sn))->lockForUpdate()->first();
                    if (! $serial) {
                        throw ValidationException::withMessages(['serials' => "Serial {$sn} was not found in stock."]);
                    }
                    if ((int) $serial->product_id !== (int) $product->id) {
                        throw ValidationException::withMessages(['serials' => "Serial {$sn} belongs to a different product, not {$product->product_name}."]);
                    }
                    if ($serial->status !== 'active') {
                        throw ValidationException::withMessages(['serials' => "Serial {$sn} is not available (status: {$serial->status})."]);
                    }
                    if ($warehouseId && $serial->warehouse_id && (int) $serial->warehouse_id !== $warehouseId) {
                        throw ValidationException::withMessages(['serials' => "Serial {$sn} is in ".($serial->warehouse?->name ?? 'another warehouse').', not in the warehouse issuing the part.']);
                    }
                    $issued[] = ['id' => $serial->id, 'serial' => $sn];
                }
            }

            // Deduct from the right branch: the chosen warehouse, else the one the issued serials sit in.
            $warehouseId = $warehouseId ?: BranchStockService::warehouseOfSerials(array_column($issued, 'id'));
            if ($warehouseId && ! $tracked && BranchStockService::quantity($product->id, $warehouseId) < $qty) {
                throw ValidationException::withMessages(['issue' => "Not enough stock of {$product->product_name} in the selected warehouse: ".BranchStockService::quantity($product->id, $warehouseId)." available, {$qty} needed."]);
            }

            $left = (int) $product->stock_quantity - $qty;
            // update() (not a raw query) so the restock alert and branch-stock hooks on Product fire.
            BranchStockService::using($warehouseId, fn () => $product->update(['stock_quantity' => $left, 'stock_status' => Product::stockStatusFor($left)]),
                'Issued to service case for part request #'.$part->id);

            $part->update([
                'warehouse_id' => $warehouseId,
                'issued_serials' => $issued ?: null,
                'issued_at' => now(),
                'issued_by' => $staffId,
                // Issuing is the warehouse's approval; the status stays where it is so the
                // existing "assign to engineer / delivery man" step (needs customer_approved) still follows.
                'warehouse_approved_at' => $part->warehouse_approved_at ?? now(),
            ]);

            // From here the units are on the engineer's account until they are used on the case or returned.
            if ($engineerId = $part->engineer_id ?: ($part->assigned_person_type === 'engineer' ? $part->assigned_person_id : null)) {
                app(Warehouse\EngineerStockService::class)->hold((int) $engineerId, $product, $qty, ProductSerial::whereIn('id', array_column($issued, 'id'))->get(), [
                    'warehouse_id' => $warehouseId, 'request_part_id' => $part->id, 'remarks' => 'Spare part request #'.$part->id,
                ]);
            } else {
                ProductSerial::whereIn('id', array_column($issued, 'id'))->update(['status' => 'sold']);
            }
        });

        return $part->fresh();
    }

    /** Error message when the part may not be marked picked yet, or null. */
    public function pickBlocker(Part $part): ?string
    {
        if ($part->needsIssuance() && ! $part->issued_at) {
            return 'Issue the part from the warehouse first (serial verification and stock deduction) on the spare part request page.';
        }

        return null;
    }

    private function notifyCustomer(Part $part, string $title, string $body, string $type): void
    {
        try {
            $customer = $part->serviceRequest?->customer;
            if (! $customer) {
                return;
            }
            $customer->notify(new CrmActivityNotification([
                'title' => $title,
                'message' => $body,
                'category' => 'spare_part',
                'route_name' => $type,
                'url' => null,
                'created_at' => now()->toIso8601String(),
            ]));
            SendFcmNotification::dispatch([], $title, $body, [
                'type' => $type,
                'part_request_id' => (string) $part->id,
                'service_request_id' => (string) $part->request_id,
            ], [$customer->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
