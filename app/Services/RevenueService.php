<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Money actually received from customers, from every place it is recorded. */
class RevenueService
{
    public const SOURCES = [
        'order' => 'Orders',
        'service' => 'Service Requests',
        'amc' => 'AMC Payments',
        'sales_invoice' => 'Manual Sales Invoices',
        'quotation_invoice' => 'Quotation Invoices',
        'cash' => 'Cash (no payment record)',
    ];

    public function __construct(private PaymentLogService $paymentLog) {}

    public function receipts(Carbon $from, Carbon $to): Collection
    {
        $payments = $this->paymentLog->query()->where('status', 'completed')
            ->whereBetween('payment_date', [$from, $to])
            ->get(['source', 'method', 'amount', 'payment_date as received_at']);

        $salesInvoices = DB::table('invoices')->whereNull('deleted_at')
            ->where('invoice_type', 'manual')->where('status', '!=', 'cancelled')->where('paid_amount', '>', 0)
            ->whereBetween(DB::raw('COALESCE(paid_at, invoice_date)'), [$from, $to])
            ->selectRaw("'sales_invoice' as source, NULL as method, paid_amount as amount, COALESCE(paid_at, invoice_date) as received_at")
            ->get();

        $quotationInvoices = DB::table('quotation_invoices')->where('paid_amount', '>', 0)
            ->whereBetween(DB::raw('COALESCE(paid_at, invoice_date)'), [$from, $to])
            ->selectRaw("'quotation_invoice' as source, payment_method as method, paid_amount as amount, COALESCE(paid_at, invoice_date) as received_at")
            ->get();

        // Cash that accounts confirmed but that has no completed payment row, so it is not counted above
        $cash = DB::table('cash_received as cr')->whereNull('cr.deleted_at')->where('cr.status', 'received')
            ->whereBetween('cr.created_at', [$from, $to])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_payments as op')
                ->whereColumn('op.order_id', 'cr.order_id')->where('op.status', 'completed')->whereNull('op.deleted_at'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('service_request_payments as sp')
                ->whereColumn('sp.service_request_id', 'cr.service_request_id')->where('sp.payment_status', 'completed')->whereNull('sp.deleted_at'))
            ->selectRaw("'cash' as source, 'cod' as method, cr.amount, cr.created_at as received_at")
            ->get();

        return $payments->concat($salesInvoices)->concat($quotationInvoices)->concat($cash)->values();
    }
}
