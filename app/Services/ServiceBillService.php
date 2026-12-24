<?php

namespace App\Services;

use App\Models\RepairEstimate;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\ServiceRequestQuotation;

/**
 * The one place that works out a service case's bill (service_request_quotations).
 *
 * It used to be copied into three model observers, which rebuilt the bill on every
 * case / device / part change and caused three problems:
 *  - in-house repair invoices (written from the approved repair estimates) were overwritten;
 *  - spare parts quoted and paid on their own were charged a second time on the case bill;
 *  - quantity was ignored and a stale total_tax was left behind.
 *
 * Rules now:
 *  - a bill with money received on it is never rewritten;
 *  - a case with an approved repair estimate is billed from its estimates (RepairEstimateService);
 *  - otherwise: service charges + parts used that are NOT billed separately
 *    (catalogue final price, GST included, × quantity); discount, delivery charge and
 *    round-off already on the bill are kept.
 */
class ServiceBillService
{
    /** Part statuses that put the part on the case bill. */
    public const BILLABLE_PART_STATUSES = ['used', 'delivered', 'customer_approved'];

    public function sync(int $serviceRequestId): ?ServiceRequestQuotation
    {
        $case = ServiceRequest::find($serviceRequestId);
        if (! $case) {
            return null;
        }

        $bill = ServiceRequestQuotation::where('request_id', $serviceRequestId)->first();
        if ($bill && $this->hasPayment($bill)) {
            return $bill;
        }

        // In-house repair: the estimates own the bill.
        if (RepairEstimate::where('service_request_id', $serviceRequestId)->where('status', 'approved')->exists()) {
            app(RepairEstimateService::class)->syncInvoice($serviceRequestId);

            return ServiceRequestQuotation::where('request_id', $serviceRequestId)->first();
        }

        $devices = ServiceRequestProduct::where('service_requests_id', $serviceRequestId)->get();
        $parts = ServiceRequestProductRequestPart::where('request_id', $serviceRequestId)
            ->whereIn('status', self::BILLABLE_PART_STATUSES)
            ->with('product')
            ->get()
            ->reject(fn ($p) => $p->isBilledSeparately());

        $serviceCharges = round((float) $devices->sum('service_charge'), 2);
        $partsTotal = round((float) $parts->sum(fn ($p) => (float) ($p->product->final_price ?? 0) * max(1, (int) $p->requested_quantity)), 2);
        $subtotal = $serviceCharges + $partsTotal;

        $delivery = (float) ($bill->delivery_charge ?? 0);
        $discount = (float) ($bill->total_discount ?? 0);
        $roundOff = (float) ($bill->round_off ?? 0);

        $values = [
            'request_part_count' => $devices->count(),
            'service_charge_total' => $serviceCharges,
            'part_count' => (int) $parts->sum(fn ($p) => max(1, (int) $p->requested_quantity)),
            'product_price_total' => $partsTotal,
            'subtotal' => $subtotal,
            // Service charges carry no separate GST and part prices are GST-inclusive.
            'total_tax' => 0,
            'grand_total' => round(max(0, $subtotal + $delivery - $discount + $roundOff), 2),
        ];

        if ($bill) {
            $bill->update($values);

            return $bill;
        }

        return ServiceRequestQuotation::create($values + [
            'request_id' => $serviceRequestId,
            'delivery_charge' => 0,
            'total_discount' => 0,
            'round_off' => 0,
            'currency' => 'INR',
            'paid_amount' => 0,
            'payment_status' => 'unpaid',
            'billing_address_id' => $case->customer_address_id,
            'shipping_address_id' => $case->customer_address_id,
            'invoice_number' => 'SRQ/'.date('Y').'/'.date('m').'/'.str_pad((string) $serviceRequestId, 6, '0', STR_PAD_LEFT),
        ]);
    }

    private function hasPayment(ServiceRequestQuotation $bill): bool
    {
        return (float) $bill->paid_amount > 0 || in_array($bill->payment_status, ['paid', 'partial'], true);
    }
}
