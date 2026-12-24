<?php

namespace App\Services;

use App\Models\Customer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Row 35 (and the credit rows 196/197): one customer's bills, payments and outstanding balance.
 *
 * Bills: service-case invoices, e-commerce orders, AMCs and sales (quotation) invoices.
 * Payments: every receipt recorded against those bills, from the app, the website or the panel.
 * A bill falls due on its own due date, else on bill date + the customer's approved credit days.
 */
class CustomerAccountService
{
    public function statement(Customer $customer): array
    {
        $creditDays = (int) ($customer->credit_days ?? 0);
        $bills = $this->bills($customer->id, $creditDays)->sortByDesc('date')->values();
        $payments = $this->payments($customer->id)->sortByDesc('date')->values();

        $outstanding = round($bills->sum('due'), 2);
        $overdue = $bills->filter(fn ($b) => $b['due'] > 0 && $b['due_date'] && $b['due_date']->lt(today()));
        $limit = $customer->credit_limit !== null ? (float) $customer->credit_limit : null;

        return [
            'bills' => $bills,
            'payments' => $payments,
            'summary' => [
                'billed' => round($bills->sum('total'), 2),
                'paid' => round($payments->sum('amount'), 2),
                'outstanding' => $outstanding,
                'overdue' => round($overdue->sum('due'), 2),
                'overdue_bills' => $overdue->count(),
                'oldest_overdue_days' => $overdue->isNotEmpty() ? (int) $overdue->min('due_date')->diffInDays(today()) : 0,
                'credit_days' => $customer->credit_days,
                'credit_limit' => $limit,
                'credit_available' => $limit !== null ? round($limit - $outstanding, 2) : null,
                'last_payment' => $payments->first(),
            ],
        ];
    }

    /** @return Collection<int, array> */
    public function bills(int $customerId, int $creditDays = 0): Collection
    {
        $due = fn ($date, $explicit) => $explicit ? Carbon::parse($explicit)->startOfDay() : ($date ? Carbon::parse($date)->startOfDay()->addDays($creditDays) : null);
        $row = fn ($type, $number, $date, $total, $paid, $explicitDue, $url) => [
            'type' => $type, 'number' => $number, 'date' => $date ? Carbon::parse($date) : null,
            'total' => round((float) $total, 2), 'paid' => round(min((float) $paid, (float) $total), 2),
            'due' => round(max(0, (float) $total - (float) $paid), 2), 'due_date' => $due($date, $explicitDue), 'url' => $url,
        ];

        $orders = DB::table('orders as o')->where('o.customer_id', $customerId)->whereNull('o.deleted_at')->whereNotIn('o.status', ['cancelled', 'returned'])
            ->get(['o.id', 'o.order_number', 'o.created_at', 'o.total_amount',
                DB::raw("(SELECT COALESCE(SUM(amount),0) FROM order_payments op WHERE op.order_id=o.id AND op.status='completed' AND op.deleted_at IS NULL) paid")])
            ->map(fn ($o) => $row('Order', $o->order_number, $o->created_at, $o->total_amount, $o->paid, null, route('order.view', $o->id)));

        $service = DB::table('service_request_quotations as q')->join('service_requests as sr', 'sr.id', '=', 'q.request_id')
            ->where('sr.customer_id', $customerId)->whereNull('q.deleted_at')->whereNull('sr.deleted_at')->where('q.grand_total', '>', 0)
            ->get(['sr.id', 'sr.request_id', 'q.invoice_number', 'q.invoice_date', 'q.created_at', 'q.due_date', 'q.grand_total',
                DB::raw("GREATEST(COALESCE(q.paid_amount,0), (SELECT COALESCE(SUM(total_amount),0) FROM service_request_payments p WHERE p.service_request_id=sr.id AND p.payment_status='completed' AND p.deleted_at IS NULL)) paid")])
            ->map(fn ($q) => $row('Service', ($q->invoice_number ?: 'Case').' · '.$q->request_id, $q->invoice_date ?? $q->created_at, $q->grand_total, $q->paid, $q->due_date,
                route('service-request.view-quick-service-request', $q->id)));

        $amcs = DB::table('amcs as a')->where('a.customer_id', $customerId)->whereNull('a.deleted_at')->where('a.status', '!=', 'cancelled')->where('a.payment_amount', '>', 0)
            ->get(['a.id', 'a.request_id', 'a.request_date', 'a.created_at', 'a.payment_amount', 'a.payment_status',
                DB::raw("(SELECT COALESCE(SUM(amount),0)/100 FROM remote_amc_payments p WHERE p.amc_id=a.id AND p.status='captured') paid"),
                DB::raw("(SELECT invoice_number FROM invoices i WHERE i.amc_id=a.id AND i.deleted_at IS NULL ORDER BY i.id DESC LIMIT 1) invoice_number"),
                DB::raw("(SELECT due_date FROM invoices i WHERE i.amc_id=a.id AND i.deleted_at IS NULL ORDER BY i.id DESC LIMIT 1) invoice_due")])
            ->map(fn ($a) => $row('AMC', ($a->invoice_number ? $a->invoice_number.' · ' : '').$a->request_id, $a->request_date ?? $a->created_at, $a->payment_amount,
                $a->payment_status === 'paid' ? $a->payment_amount : $a->paid, $a->invoice_due, route('amcs-request.view', $a->id)));

        $invoices = DB::table('quotation_invoices')->where('customer_id', $customerId)->whereNotIn('status', ['draft', 'rejected', 'cancelled'])
            ->get(['id', 'invoice_number', 'invoice_date', 'due_date', 'grand_total', 'paid_amount', 'quote_id'])
            ->map(fn ($i) => $row('Sales invoice', $i->invoice_number, $i->invoice_date, $i->grand_total, $i->paid_amount, $i->due_date,
                $i->quote_id ? route('quotation.view', $i->quote_id) : route('invoice.index')));

        $parts = DB::table('service_request_product_request_parts as rp')->join('service_requests as sr', 'sr.id', '=', 'rp.request_id')
            ->where('sr.customer_id', $customerId)->whereNull('rp.deleted_at')->whereNotNull('rp.customer_approved_at')->where('rp.quoted_amount', '>', 0)
            ->get(['rp.id', 'rp.quoted_amount', 'rp.paid_amount', 'rp.payment_status', 'rp.customer_approved_at', 'sr.request_id'])
            ->map(fn ($p) => $row('Spare part', 'Part #'.$p->id.' · '.$p->request_id, $p->customer_approved_at, $p->quoted_amount,
                $p->payment_status === 'paid' ? max((float) $p->paid_amount, (float) $p->quoted_amount) : (float) $p->paid_amount, null, route('spare-parts-requests.view', $p->id)));

        return $orders->concat($service)->concat($amcs)->concat($invoices)->concat($parts);
    }

    /** @return Collection<int, array> */
    public function payments(int $customerId): Collection
    {
        $methods = CustomerPaymentService::METHODS;
        $label = fn ($m) => $methods[$m] ?? ($m ? ucwords(str_replace('_', ' ', $m)) : '—');

        $orders = DB::table('order_payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')->where('o.customer_id', $customerId)
            ->where('p.status', 'completed')->whereNull('p.deleted_at')
            ->get(['p.amount', 'p.payment_method', 'p.transaction_id', DB::raw('COALESCE(p.processed_at, p.created_at) d'), 'o.order_number'])
            ->map(fn ($p) => ['date' => Carbon::parse($p->d), 'against' => 'Order '.$p->order_number, 'amount' => (float) $p->amount, 'method' => $label($p->payment_method), 'reference' => $p->transaction_id]);

        $service = DB::table('service_request_payments as p')->join('service_requests as sr', 'sr.id', '=', 'p.service_request_id')
            ->where('sr.customer_id', $customerId)->where('p.payment_status', 'completed')->whereNull('p.deleted_at')
            ->get(['p.total_amount', 'p.payment_method', 'p.transaction_id', DB::raw('COALESCE(p.payment_date, p.created_at) d'), 'sr.request_id'])
            ->map(fn ($p) => ['date' => Carbon::parse($p->d), 'against' => 'Service '.$p->request_id, 'amount' => (float) $p->total_amount, 'method' => $label($p->payment_method), 'reference' => $p->transaction_id]);

        $amc = DB::table('remote_amc_payments as p')->leftJoin('amcs as a', 'a.id', '=', 'p.amc_id')->where('p.customer_id', $customerId)->where('p.status', 'captured')
            ->get(['p.amount', 'p.method', 'p.payment_reference', DB::raw('COALESCE(p.paid_at, p.created_at) d'), 'a.request_id'])
            ->map(fn ($p) => ['date' => Carbon::parse($p->d), 'against' => 'AMC '.$p->request_id, 'amount' => round($p->amount / 100, 2), 'method' => $label($p->method), 'reference' => $p->payment_reference]);

        $parts = DB::table('service_request_product_request_parts as rp')->join('service_requests as sr', 'sr.id', '=', 'rp.request_id')
            ->where('sr.customer_id', $customerId)->where('rp.payment_status', 'paid')->whereNull('rp.deleted_at')
            ->get(['rp.id', 'rp.paid_amount', 'rp.payment_mode', 'rp.payment_reference', 'rp.paid_at', 'sr.request_id'])
            ->map(fn ($p) => ['date' => Carbon::parse($p->paid_at), 'against' => 'Spare part #'.$p->id.' · '.$p->request_id, 'amount' => (float) $p->paid_amount, 'method' => $label($p->payment_mode), 'reference' => $p->payment_reference]);

        // Sales-invoice payments are recorded as lines in the invoice notes ("Payment 1,000.00 on 2026-12-22 via UPI (ref X)").
        $invoice = DB::table('quotation_invoices')->where('customer_id', $customerId)->where('paid_amount', '>', 0)->get(['invoice_number', 'notes', 'paid_amount', 'paid_at', 'payment_method'])
            ->flatMap(function ($i) use ($label) {
                preg_match_all('/Payment ([\d,]+\.\d{2}) on (\d{4}-\d{2}-\d{2}) via ([^\n(]+?)(?: \(ref ([^)]+)\))?$/m', (string) $i->notes, $m, PREG_SET_ORDER);
                $rows = collect($m)->map(fn ($x) => ['date' => Carbon::parse($x[2]), 'against' => 'Invoice '.$i->invoice_number, 'amount' => (float) str_replace(',', '', $x[1]), 'method' => trim($x[3]), 'reference' => $x[4] ?? null]);
                $rest = round((float) $i->paid_amount - $rows->sum('amount'), 2); // paid before payments were itemised

                return $rest > 0 ? $rows->push(['date' => Carbon::parse($i->paid_at ?? now()), 'against' => 'Invoice '.$i->invoice_number, 'amount' => $rest, 'method' => $label($i->payment_method), 'reference' => null]) : $rows;
            });

        return $orders->concat($service)->concat($amc)->concat($parts)->concat($invoice)->values();
    }
}
