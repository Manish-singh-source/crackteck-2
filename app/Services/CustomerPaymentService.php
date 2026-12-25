<?php

namespace App\Services;

use App\Models\AccountPayment;
use App\Models\Amc;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\QuotationInvoice;
use App\Models\RemoteAmcPayment;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestPayment;
use App\Models\ServiceRequestQuotation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Payments that office staff receive from a customer and enter by hand. */
class CustomerPaymentService
{
    public const TYPES = ['service' => 'Service Request', 'order' => 'Order', 'amc' => 'AMC', 'invoice' => 'Sales Invoice'];

    // 'cod' is the value the payment tables use for cash
    public const METHODS = ['cod' => 'Cash', 'cheque' => 'Cheque', 'bank_transfer' => 'Bank Transfer', 'online' => 'Online / UPI'];

    /** Everything a payment can be entered against, with what is still due (null = no bill amount yet). */
    public function targets(): array
    {
        $targets = [];

        $servicePaid = ServiceRequestPayment::where('payment_status', 'completed')
            ->groupBy('service_request_id')->selectRaw('service_request_id, SUM(total_amount) total')->pluck('total', 'service_request_id');
        $quotations = ServiceRequestQuotation::orderBy('id')->get()->keyBy('request_id');
        foreach (ServiceRequest::with('customer')->whereNull('deleted_at')->latest()->get() as $case) {
            $quotation = $quotations->get($case->id);
            $due = $this->due($quotation?->grand_total, max((float) $quotation?->paid_amount, (float) ($servicePaid[$case->id] ?? 0)));
            $targets[] = $this->target('service', $case->id, $case->request_id, $case->customer, $due);
        }

        $orderPaid = OrderPayment::where('status', 'completed')
            ->groupBy('order_id')->selectRaw('order_id, SUM(amount) total')->pluck('total', 'order_id');
        foreach (Order::with('customer')->whereNotIn('status', ['cancelled', 'returned'])->latest()->get() as $order) {
            $targets[] = $this->target('order', $order->id, $order->order_number, $order->customer, $this->due($order->total_amount, $orderPaid[$order->id] ?? 0));
        }

        $amcPaid = RemoteAmcPayment::where('status', 'captured')
            ->groupBy('amc_id')->selectRaw('amc_id, SUM(amount) / 100.0 total')->pluck('total', 'amc_id');
        foreach (Amc::with('customer')->where('status', '!=', 'cancelled')->latest()->get() as $amc) {
            $due = $amc->payment_status === 'paid' ? 0.0 : $this->due($amc->payment_amount, $amcPaid[$amc->id] ?? 0);
            $targets[] = $this->target('amc', $amc->id, $amc->request_id, $amc->customer, $due);
        }

        // Sales invoices raised from accepted quotations (lead -> quotation -> invoice)
        foreach (QuotationInvoice::with('customer')->whereNotIn('status', ['draft', 'rejected', 'cancelled'])->latest()->get() as $invoice) {
            $targets[] = $this->target('invoice', $invoice->id, $invoice->invoice_number, $invoice->customer, $this->due($invoice->grand_total, $invoice->paid_amount));
        }

        // Fully paid bills are not offered again
        return array_values(array_filter($targets, fn ($t) => $t['due'] === null || $t['due'] > 0));
    }

    /** @param array{type:string,id:int,amount:float,method:string,reference:?string,paid_on:string} $data */
    public function record(array $data): \Illuminate\Database\Eloquent\Model
    {
        return DB::transaction(function () use ($data) {
            return match ($data['type']) {
                'service' => $this->recordService($data),
                'order' => $this->recordOrder($data),
                'amc' => $this->recordAmc($data),
                'invoice' => $this->recordInvoice($data),
            };
        });
    }

    private function recordService(array $data): ServiceRequestPayment
    {
        // Locking the bill stops two entries from both passing the balance check
        $case = ServiceRequest::whereNull('deleted_at')->lockForUpdate()->findOrFail($data['id']);
        $quotation = ServiceRequestQuotation::where('request_id', $case->id)->latest('id')->first();
        $paid = max((float) $quotation?->paid_amount, (float) ServiceRequestPayment::where('service_request_id', $case->id)->where('payment_status', 'completed')->sum('total_amount'));
        $this->assertWithinDue($data['amount'], $this->due($quotation?->grand_total, $paid));

        $payment = ServiceRequestPayment::create([
            'service_request_id' => $case->id,
            'transaction_id' => $this->transactionId(ServiceRequestPayment::class, $data['reference']),
            'total_amount' => $data['amount'],
            'payment_method' => $data['method'],
            'payment_gateway' => $data['gateway'] ?? null,
            'payment_status' => 'completed',
            'payment_date' => $data['paid_on'],
        ]);

        if ($quotation) {
            $total = round($paid + $data['amount'], 2);
            $quotation->update([
                'paid_amount' => $total,
                'payment_status' => $total >= (float) $quotation->grand_total ? 'paid' : 'partial',
                'payment_method' => $data['method'],
                'paid_at' => $data['paid_on'],
            ]);
        }

        return $payment;
    }

    private function recordOrder(array $data): OrderPayment
    {
        $order = Order::whereNotIn('status', ['cancelled', 'returned'])->lockForUpdate()->findOrFail($data['id']);
        $paid = (float) OrderPayment::where('order_id', $order->id)->where('status', 'completed')->sum('amount');
        $this->assertWithinDue($data['amount'], $this->due($order->total_amount, $paid));

        $payment = OrderPayment::create([
            'order_id' => $order->id,
            'payment_id' => 'MAN-'.Str::ulid(),
            'transaction_id' => $this->transactionId(OrderPayment::class, $data['reference']),
            'payment_method' => $data['method'],
            'payment_gateway' => $data['gateway'] ?? null,
            'amount' => $data['amount'],
            'currency' => 'INR',
            'status' => 'completed',
            'processed_at' => $data['paid_on'],
        ]);

        $settled = round($paid + $data['amount'], 2) >= (float) $order->total_amount;
        Order::whereKey($order->id)->update(['payment_status' => $settled ? 'completed' : 'partial']);

        // Once the order is paid in full, the "pending" placeholder created at checkout (e.g. COD)
        // is no longer owed: retire it (soft delete, kept for audit) so the log doesn't show it as still due.
        if ($settled) {
            OrderPayment::where('order_id', $order->id)->whereIn('status', ['pending', 'processing'])
                ->get()->each(function (OrderPayment $placeholder) {
                    $placeholder->update(['notes' => trim($placeholder->notes.' Superseded by recorded payment.')]);
                    $placeholder->delete();
                });
        }

        return $payment;
    }

    private function recordInvoice(array $data): AccountPayment
    {
        $invoice = QuotationInvoice::whereNotIn('status', ['draft', 'rejected', 'cancelled'])->lockForUpdate()->findOrFail($data['id']);
        $this->assertWithinDue($data['amount'], $this->due($invoice->grand_total, $invoice->paid_amount));

        $paid = round((float) $invoice->paid_amount + $data['amount'], 2);
        $invoice->update([
            'paid_amount' => $paid,
            'payment_status' => $paid >= (float) $invoice->grand_total ? 'paid' : 'partial',
            'payment_method' => $data['method'],
            'paid_at' => $data['paid_on'],
            'notes' => trim($invoice->notes."\nPayment ".number_format($data['amount'], 2).' on '.$data['paid_on'].' via '.(self::METHODS[$data['method']] ?? $data['method']).($data['reference'] ? ' (ref '.$data['reference'].')' : '')),
        ]);

        // Payment history shown in Accounts (this table only keeps the running total).
        return AccountPayment::create([
            'direction' => 'in', 'record_type' => 'invoice', 'record_id' => $invoice->id, 'amount' => $data['amount'],
            'mode' => $data['gateway'] ?? $data['method'], 'reference' => $data['reference'], 'paid_on' => $data['paid_on'],
            'employee_id' => $data['employee_id'] ?? null, 'remarks' => $data['remarks'] ?? null,
        ]);
    }

    private function recordAmc(array $data): RemoteAmcPayment
    {
        $amc = Amc::where('status', '!=', 'cancelled')->lockForUpdate()->findOrFail($data['id']);
        $paid = (float) RemoteAmcPayment::where('amc_id', $amc->id)->where('status', 'captured')->sum('amount') / 100;
        $due = $amc->payment_status === 'paid' ? 0.0 : $this->due($amc->payment_amount, $paid);
        $this->assertWithinDue($data['amount'], $due);

        $payment = RemoteAmcPayment::create([
            'amc_id' => $amc->id,
            'customer_id' => $amc->customer_id,
            'amc_plan_id' => $amc->amc_plan_id,
            'payment_reference' => $this->transactionId(RemoteAmcPayment::class, $data['reference'], 'payment_reference'),
            'amount' => (int) round($data['amount'] * 100), // stored in paise
            'currency' => 'INR',
            'status' => 'captured',
            'method' => $data['gateway'] ?? $data['method'],
            'paid_at' => $data['paid_on'],
        ]);

        if ($due === null || round($data['amount'], 2) >= $due) {
            Amc::whereKey($amc->id)->update(['payment_status' => 'paid', 'paid_at' => $data['paid_on']]);
        }

        return $payment;
    }

    private function target(string $type, int $id, ?string $number, $customer, ?float $due): array
    {
        return [
            'value' => "{$type}:{$id}",
            'label' => self::TYPES[$type].' '.$number.' - '.trim($customer?->first_name.' '.$customer?->last_name),
            'due' => $due,
            // used by the outstanding / debtors report
            'type' => $type,
            'type_label' => self::TYPES[$type],
            'id' => $id,
            'number' => $number,
            'customer_id' => $customer?->id,
            'customer' => trim($customer?->first_name.' '.$customer?->last_name) ?: 'Unknown',
        ];
    }

    private function due($total, $paid): ?float
    {
        return (float) $total > 0 ? max(0, round((float) $total - (float) $paid, 2)) : null;
    }

    private function assertWithinDue(float $amount, ?float $due): void
    {
        if ($due !== null && round($amount, 2) > $due) {
            throw ValidationException::withMessages(['amount' => 'Amount is more than the balance due ('.number_format($due, 2).').']);
        }
    }

    /** The customer's reference (cheque / UTR no.) must not be entered twice. */
    private function transactionId(string $model, ?string $reference, string $column = 'transaction_id'): string
    {
        if (! $reference) {
            return 'MAN-'.Str::ulid();
        }
        if ($model::where($column, $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => 'A payment with this reference number is already recorded.']);
        }

        return $reference;
    }
}
