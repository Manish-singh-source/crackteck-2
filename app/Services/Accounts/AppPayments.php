<?php

namespace App\Services\Accounts;

use App\Models\AccountAppPayment;
use App\Models\AccountRecord;
use App\Models\Amc;
use App\Models\AmcPlan;
use App\Models\AmcProduct;
use App\Models\BillGatewayPayment;
use App\Models\QuotationInvoice;
use App\Models\RemoteAmcPayment;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestPayment;
use App\Models\ServiceRequestQuotation;
use App\Services\CustomerPaymentService;
use App\Services\StaffAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bill payments reported by the Customer App. The app only tells us that the customer paid, so the bill
 * stays unpaid until Accounts finds the money in the bank or gateway and confirms it.
 */
class AppPayments
{
    public function __construct(private CustomerPaymentService $payments) {}

    /** What the customer can still pay on their own live bill (null = no such bill). */
    public function payable(string $type, int $id, int $customerId): ?float
    {
        if ($type === 'amc') {
            $amc = Amc::whereKey($id)->where('customer_id', $customerId)->where('status', '!=', 'cancelled')->first();
            $paid = (float) RemoteAmcPayment::where('amc_id', $id)->where('status', 'captured')->sum('amount') / 100;

            return ! $amc ? null : ($amc->payment_status === 'paid' ? 0.0 : max(0, round((float) $amc->payment_amount - $paid, 2)));
        }
        $bill = $type === 'service'
            ? ServiceRequestQuotation::whereKey($id)->whereIn('request_id', ServiceRequest::where('customer_id', $customerId)->select('id'))->first()
            : QuotationInvoice::whereKey($id)->where('customer_id', $customerId)->whereNotIn('status', ['draft', 'rejected', 'cancelled'])->first();
        if (! $bill) {
            return null;
        }
        $waiting = (float) AccountAppPayment::where('record_type', $type)->where('record_id', $id)->where('status', 'pending')->sum('amount');

        return max(0, round((float) $bill->grand_total - $this->paid($type, $bill) - $waiting, 2));
    }

    /** Razorpay has the money, so nobody needs to confirm it by hand. Returns the app payment id. */
    public function settleGateway(BillGatewayPayment $payment): int
    {
        $entry = $this->report($payment->record_type, $payment->record_id, $payment->customer_id, $payment->amount / 100, $payment->gateway_payment_id, false);
        if ($entry->status === 'pending') {
            $this->confirm($entry->id, 'razorpay');
        }

        return $entry->id;
    }

    /** Saves the payment as pending. The same payment sent again returns the entry already saved. */
    public function report(string $type, int $id, int $customerId, float $amount, ?string $reference, bool $alert = true): AccountAppPayment
    {
        $amount = round($amount, 2);
        $entry = DB::transaction(function () use ($type, $id, $customerId, $amount, $reference) {
            $bill = $this->bill($type, $id);
            $sent = AccountAppPayment::where('record_type', $type)->where('record_id', $id);
            $same = $reference ? (clone $sent)->where('reference', $reference)->first() : (clone $sent)->where('status', 'pending')->where('amount', $amount)->first();
            if ($same) {
                return $same;
            }
            $due = round((float) $bill->grand_total - $this->paid($type, $bill) - (float) (clone $sent)->where('status', 'pending')->sum('amount'), 2);
            if ($amount > $due) {
                throw ValidationException::withMessages(['amount' => 'Amount is more than the balance due ('.number_format(max(0, $due), 2).').']);
            }

            return AccountAppPayment::create(['record_type' => $type, 'record_id' => $id, 'customer_id' => $customerId, 'amount' => $amount, 'reference' => $reference, 'status' => 'pending']);
        });

        if ($entry->wasRecentlyCreated && $alert) {
            AccountsEntry::log('app_payments', $entry->id, 'Payment of ₹'.number_format($amount, 2).' reported by the Customer App, waiting for confirmation');
            StaffAlert::send('App payment to confirm', 'A customer paid ₹'.number_format($amount, 2).' in the app. Check the bank or gateway, then confirm it.', 'payment', 'accounts.receipts.show', ['app_payments', $entry->id]);
        }

        return $entry;
    }

    public function confirm(int $id, string $gateway = 'phonepe'): void
    {
        DB::transaction(function () use ($id, $gateway) {
            $entry = $this->pending($id);
            $bill = $this->bill($entry->record_type, $entry->record_id);
            $service = $entry->record_type === 'service';
            $payment = $this->payments->record([
                'type' => $entry->record_type, 'id' => $service ? $bill->request_id : $bill->id, 'amount' => (float) $entry->amount, 'method' => 'online', 'gateway' => $service ? $gateway : null,
                'reference' => $entry->reference ?: 'APP-'.$entry->id, 'paid_on' => $entry->created_at->toDateString(), 'remarks' => $gateway === 'razorpay' ? 'Paid in the Customer App (Razorpay)' : 'Paid in the Customer App',
            ]);
            AccountRecord::put($service ? 'service_request_payments' : 'account_payments', $payment->id, ['source' => 'customer_app']);
            $entry->update(['status' => 'confirmed', 'decided_by' => auth('staff_web')->id()]);
            AccountsEntry::log($entry->record_type, $entry->record_id, 'App payment of ₹'.number_format((float) $entry->amount, 2).' confirmed');

            if (! $service && $bill->refresh()->payment_status === 'paid') {
                $this->invoicePaid($bill);
            }
        });
    }

    public function reject(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $entry = $this->pending($id);
            $entry->update(['status' => 'rejected', 'reject_reason' => $reason, 'decided_by' => auth('staff_web')->id()]);
            AccountsEntry::log($entry->record_type, $entry->record_id, 'App payment of ₹'.number_format((float) $entry->amount, 2).' rejected: '.$reason);
        });
    }

    private function pending(int $id): AccountAppPayment
    {
        $entry = AccountAppPayment::lockForUpdate()->findOrFail($id);
        if ($entry->status !== 'pending') {
            throw ValidationException::withMessages(['decision' => "This payment is already {$entry->status}."]);
        }

        return $entry;
    }

    private function bill(string $type, int $id): ServiceRequestQuotation|QuotationInvoice
    {
        return ($type === 'service' ? ServiceRequestQuotation::query() : QuotationInvoice::query())->lockForUpdate()->findOrFail($id);
    }

    private function paid(string $type, ServiceRequestQuotation|QuotationInvoice $bill): float
    {
        return $type === 'invoice' ? (float) $bill->paid_amount
            : max((float) $bill->paid_amount, (float) ServiceRequestPayment::where('service_request_id', $bill->request_id)->where('payment_status', 'completed')->sum('total_amount'));
    }

    /** The lead is won and, for an AMC invoice, the AMC with its visits starts. */
    private function invoicePaid(QuotationInvoice $invoice): void
    {
        $invoice->loadMissing('quoteDetails.leadDetails', 'items');
        $invoice->quoteDetails?->leadDetails?->update(['status' => 'won']);
        $plan = $invoice->amc_plan_id ? AmcPlan::find($invoice->amc_plan_id) : null;
        if (! $plan) {
            return;
        }

        $amc = Amc::create([
            'request_id' => uniqid(), 'service_type' => 'amc', 'customer_id' => $invoice->customer_id, 'customer_address_id' => $invoice->quoteDetails?->leadDetails?->customer_address_id,
            'amc_plan_id' => $plan->id, 'request_date' => now(), 'request_source' => 'lead_won', 'status' => 'active',
        ]);
        $visits = max(1, (int) $plan->total_visits);
        $visit = now()->addDays(5);
        foreach (range(1, $visits) as $number) {
            $visit = $visit->copy()->addMonths((int) ($plan->duration / $visits));
            $amc->amcScheduleMeetings()->create(['amc_id' => $amc->id, 'scheduled_at' => $visit, 'visits_count' => $number, 'status' => 'scheduled']);
        }
        foreach ($invoice->items as $item) {
            AmcProduct::create([
                'amc_id' => $amc->id, 'name' => $item->name ?? 'N/A', 'type' => $item->type ?? 'N/A', 'model_no' => $item->model_no ?? 'N/A', 'sku' => $item->sku, 'hsn' => $item->hsn,
                'purchase_date' => $item->purchase_date ?? 'N/A', 'brand' => $item->brand ?? 'N/A', 'description' => $item->description ?? 'N/A',
            ]);
        }
    }
}
