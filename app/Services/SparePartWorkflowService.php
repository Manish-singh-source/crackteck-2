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
    public function __construct(private Warehouse\Handovers $handovers) {}

    /** Statuses in which the customer can still be quoted / can decide. */
    public const QUOTABLE = ['admin_approved', 'warehouse_approved'];

    /** Statuses in which the part can be issued from the warehouse. */
    private const ISSUABLE = ['customer_approved', 'warehouse_approved', 'assigned', 'ap_approved'];

    public function sendQuote(Part $part, float $unitPrice, float $taxPercent, bool $chargeable, ?string $note): Part
    {
        if ($part->status === 'pending') {
            throw ValidationException::withMessages(['quote' => 'Approve the request in the warehouse first, then send the quotation.']);
        }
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
        if ($part->status === 'pending') {
            throw ValidationException::withMessages(['decision' => 'Approve the request in the warehouse first.']);
        }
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
     * Hand the part out of the warehouse: check approvals and payment, verify the serial numbers
     * and set the units aside. The engineer's OTP and the warehouse's confirmation complete it.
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

        $personId = (int) ($part->engineer_id ?: $part->assigned_person_id);
        if (! $personId) {
            throw ValidationException::withMessages(['issue' => 'Assign an engineer first: the handover is confirmed with the engineer\'s OTP.']);
        }
        $product = Product::find($part->part_id) ?? throw ValidationException::withMessages(['issue' => 'The requested part no longer exists in the catalogue.']);
        $codes = Warehouse\Serials::parse(implode("\n", $serials));
        $warehouseId = $warehouseId ?: ProductSerial::where('product_id', $product->id)->where('status', 'active')->when($codes, fn ($q) => $q->code($codes[0]))->value('warehouse_id') ?: $product->warehouse_id ?: BranchStockService::defaultWarehouseId();
        // Stock moves only after the engineer confirmed the OTP and the warehouse confirmed the issue.
        $this->handovers->prepare($personId, $product, (int) $warehouseId, max(1, (int) $part->requested_quantity), $codes, ['created_by' => $staffId, 'remarks' => 'Spare part request #'.$part->id], $part);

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
