<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Row 199 tax payable (output GST on sales), row 198 tax receivable (input GST credit on purchases),
 * row 234 tax report (month-wise, net payable, document list, CSV).
 */
class TaxReportController extends Controller
{
    public function index(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfMonth()->subMonths(2);
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $tab = in_array($request->input('tab'), ['summary', 'output', 'input', 'missing'], true) ? $request->input('tab') : 'summary';

        $output = $this->outputTax($from, $to);
        $input = $this->inputTax($from, $to);

        $months = collect();
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $key = $m->format('Y-m');
            $out = $output->filter(fn ($r) => $r['date']->format('Y-m') === $key);
            $in = $input->filter(fn ($r) => $r['date']->format('Y-m') === $key);
            $months->push([
                'month' => $m->format('M Y'),
                'sales_taxable' => round($out->sum('taxable'), 2),
                'output' => round($out->sum('tax'), 2),
                'purchase_taxable' => round($in->sum('taxable'), 2),
                'input' => round($in->sum('tax'), 2),
                'net' => round($out->sum('tax') - $in->sum('tax'), 2),
            ]);
        }

        $missing = DB::table('vendor_purchase_orders as b')->leftJoin('vendors as v', 'v.id', '=', 'b.vendor_id')->whereNull('b.deleted_at')
            ->whereNotIn('b.po_status', ['rejected', 'cancelled'])->whereNull('b.tax_amount')
            ->orderByDesc('b.purchase_date')->get(['b.id', 'b.invoice_number', 'b.po_number', 'b.purchase_date', 'b.po_amount', 'v.company_name', 'v.first_name']);

        if ($export = $request->input('export')) {
            return $this->csv($export, $months, $output, $input, $from, $to);
        }

        $totals = [
            'output' => round($output->sum('tax'), 2),
            'input' => round($input->sum('tax'), 2),
            'net' => round($output->sum('tax') - $input->sum('tax'), 2),
            'sales_taxable' => round($output->sum('taxable'), 2),
            'purchase_taxable' => round($input->sum('taxable'), 2),
        ];
        $bySource = $output->groupBy('source')->map(fn ($g) => ['taxable' => round($g->sum('taxable'), 2), 'tax' => round($g->sum('tax'), 2), 'count' => $g->count()]);

        return view('crm.reports.tax', compact('from', 'to', 'tab', 'output', 'input', 'months', 'totals', 'bySource', 'missing'));
    }

    /** GST charged to customers (payable to the government). */
    private function outputTax(Carbon $from, Carbon $to): Collection
    {
        $row = fn ($source, $number, $date, $party, $taxable, $tax, $total) => [
            'source' => $source, 'number' => $number, 'date' => Carbon::parse($date), 'party' => trim((string) $party) ?: '—',
            'taxable' => round((float) $taxable, 2), 'tax' => round((float) $tax, 2), 'total' => round((float) $total, 2),
        ];

        $orders = DB::table('orders as o')->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')->whereNull('o.deleted_at')
            ->whereNotIn('o.status', ['cancelled', 'returned'])->whereBetween('o.created_at', [$from, $to])->where('o.tax_amount', '>', 0)
            ->get(['o.order_number', 'o.created_at', 'o.subtotal', 'o.discount_amount', 'o.tax_amount', 'o.total_amount', 'c.first_name', 'c.last_name'])
            ->map(fn ($o) => $row('E-commerce orders', $o->order_number, $o->created_at, "{$o->first_name} {$o->last_name}", $o->subtotal - $o->discount_amount, $o->tax_amount, $o->total_amount));

        $service = DB::table('service_request_quotations as q')->join('service_requests as sr', 'sr.id', '=', 'q.request_id')->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
            // GST actually billed = grand total − net value. total_tax alone can be stale: the part/product
            // observers rewrite subtotal and grand_total without tax but leave total_tax untouched.
            ->whereNull('q.deleted_at')->whereRaw('q.grand_total - (q.subtotal - q.total_discount + q.delivery_charge + q.round_off) > 0.004')
            ->whereBetween(DB::raw('COALESCE(q.invoice_date, q.created_at)'), [$from, $to])
            ->get(['q.invoice_number', 'sr.request_id', DB::raw('COALESCE(q.invoice_date, q.created_at) d'), 'q.subtotal', 'q.total_discount', 'q.delivery_charge', 'q.round_off', 'q.grand_total', 'c.first_name', 'c.last_name'])
            ->map(fn ($q) => $row('Service invoices', $q->invoice_number ?: $q->request_id, $q->d, "{$q->first_name} {$q->last_name}", $q->subtotal - $q->total_discount + $q->delivery_charge, $q->grand_total - ($q->subtotal - $q->total_discount + $q->delivery_charge + $q->round_off), $q->grand_total));

        $sales = DB::table('quotation_invoices as i')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->whereNotIn('i.status', ['draft', 'rejected', 'cancelled'])->where('i.total_tax', '>', 0)->whereBetween('i.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->get(['i.invoice_number', 'i.invoice_date', 'i.subtotal', 'i.total_discount', 'i.total_tax', 'i.grand_total', 'c.first_name', 'c.last_name'])
            ->map(fn ($i) => $row('Sales invoices', $i->invoice_number, $i->invoice_date, "{$i->first_name} {$i->last_name}", $i->subtotal - $i->total_discount, $i->total_tax, $i->grand_total));

        $amc = DB::table('invoices as i')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')->whereNotNull('i.amc_id')->whereNull('i.deleted_at')
            ->where('i.status', '!=', 'cancelled')->where('i.tax_amount', '>', 0)->whereBetween('i.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->get(['i.invoice_number', 'i.invoice_date', 'i.subtotal', 'i.discount_amount', 'i.tax_amount', 'i.total_amount', 'c.first_name', 'c.last_name'])
            ->map(fn ($i) => $row('AMC invoices', $i->invoice_number, $i->invoice_date, "{$i->first_name} {$i->last_name}", $i->subtotal - $i->discount_amount, $i->tax_amount, $i->total_amount));

        // Spare parts quoted and paid on their own during a service case. They are kept off the
        // service invoice (ServiceBillService) so they are not charged twice, so their GST is counted here.
        // Same rows and date (paid_at) as the Revenue report's "Spare Parts (service cases)".
        $parts = DB::table('service_request_product_request_parts as p')->join('service_requests as sr', 'sr.id', '=', 'p.request_id')
            ->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
            ->whereNull('p.deleted_at')->where('p.paid_amount', '>', 0)->where('p.quoted_amount', '>', 0)->where('p.tax_percent', '>', 0)
            ->whereBetween('p.paid_at', [$from, $to])
            ->get(['p.id', 'sr.request_id', 'p.paid_at', 'p.unit_price', 'p.requested_quantity', 'p.quoted_amount', 'c.first_name', 'c.last_name'])
            ->map(function ($p) use ($row) {
                $taxable = round((float) $p->unit_price * max(1, (int) $p->requested_quantity), 2);

                return $row('Spare parts (service cases)', "{$p->request_id} / part #{$p->id}", $p->paid_at, "{$p->first_name} {$p->last_name}", $taxable, (float) $p->quoted_amount - $taxable, $p->quoted_amount);
            });

        return $orders->concat($service)->concat($sales)->concat($amc)->concat($parts)->sortBy('date')->values();
    }

    /** GST paid to vendors on purchases (input tax credit, receivable / set off). */
    private function inputTax(Carbon $from, Carbon $to): Collection
    {
        return DB::table('vendor_purchase_orders as b')->leftJoin('vendors as v', 'v.id', '=', 'b.vendor_id')->whereNull('b.deleted_at')
            ->whereNotIn('b.po_status', ['rejected', 'cancelled'])->where('b.tax_amount', '>', 0)
            ->whereBetween('b.purchase_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('b.purchase_date')
            ->get(['b.invoice_number', 'b.po_number', 'b.purchase_date', 'b.taxable_amount', 'b.tax_amount', 'b.po_amount', 'b.vendor_gstin', 'v.company_name', 'v.first_name', 'v.gst_no'])
            ->map(fn ($b) => [
                'source' => 'Vendor bills', 'number' => $b->invoice_number ?: $b->po_number, 'date' => Carbon::parse($b->purchase_date),
                'party' => $b->company_name ?: $b->first_name ?: '—', 'gstin' => $b->vendor_gstin ?: $b->gst_no,
                'taxable' => round((float) ($b->taxable_amount ?? ($b->po_amount - $b->tax_amount)), 2), 'tax' => round((float) $b->tax_amount, 2), 'total' => round((float) $b->po_amount, 2),
            ]);
    }

    private function csv(string $what, Collection $months, Collection $output, Collection $input, Carbon $from, Carbon $to)
    {
        [$head, $rows] = match ($what) {
            'output' => [['Date', 'Source', 'Document', 'Customer', 'Taxable', 'GST', 'CGST (intra-state)', 'SGST (intra-state)', 'Total'],
                $output->map(fn ($r) => [$r['date']->toDateString(), $r['source'], $r['number'], $r['party'], $r['taxable'], $r['tax'], round($r['tax'] / 2, 2), round($r['tax'] / 2, 2), $r['total']])],
            'input' => [['Date', 'Vendor', 'GSTIN', 'Bill', 'Taxable', 'GST (input credit)', 'Total'],
                $input->map(fn ($r) => [$r['date']->toDateString(), $r['party'], $r['gstin'], $r['number'], $r['taxable'], $r['tax'], $r['total']])],
            default => [['Month', 'Sales taxable', 'Output GST (payable)', 'Purchases taxable', 'Input GST (receivable)', 'Net GST payable'],
                $months->map(fn ($m) => [$m['month'], $m['sales_taxable'], $m['output'], $m['purchase_taxable'], $m['input'], $m['net']])],
        };

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head);
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, "tax-{$what}-{$from->format('Ymd')}-{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv']);
    }
}
