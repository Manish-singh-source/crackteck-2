<?php

namespace App\Http\Controllers\Accounts;

use App\Support\PanelPermission;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Outstanding: what customers still owe and what is still payable to vendors, on one screen. */
class OutstandingController extends AccountsController
{
    private const STATUSES = ['overdue' => 'Overdue', 'due' => 'Due', 'partial' => 'Partially Paid', 'paid' => 'Paid'];

    public function index(Request $request)
    {
        $vendor = $request->input('section') === 'vendor';
        $f = $this->filters($request, ['search', 'state']);
        $state = $f['state'];
        $base = ['state' => null] + $f;
        $ledger = $this->ledger();
        $customers = $ledger->filter($ledger->invoices()->where('state', 'open'), $base, ['number', 'customer', 'ref', 'phone']);
        $vendors = $ledger->filter($ledger->bills()->where('approval', 'approved'), $base, ['number', 'vendor', 'po_number']);
        $pick = fn ($rows) => match ($state) {
            'overdue' => $rows->where('overdue', true), 'due' => $rows->filter(fn ($r) => $r['balance'] > 0 && ! $r['overdue']), 'partial' => $rows->where('status', 'partial'), 'paid' => $rows->where('status', 'paid'),
            default => $rows->filter(fn ($r) => $r['balance'] > 0),
        };
        $rows = $pick($vendor ? $vendors : $customers);
        $url = fn ($section) => route('accounts.outstanding.index', array_filter(['section' => $section] + $f));
        $can = fn ($r) => PanelPermission::allowsRoute($r);
        $statement = fn ($type, $id) => $can('accounts.outstanding.statement') ? ['Download Statement', route('accounts.outstanding.statement', array_filter([$type, $id, 'from' => $f['from'], 'to' => $f['to'], 'branch' => $f['branch']]))] : null;

        return $this->listing($request, 'outstanding', [
            'title' => 'Outstanding', 'subtitle' => 'Balances still to be received and paid.', 'route' => 'accounts.outstanding.index', 'hidden' => ['section' => $vendor ? 'vendor' : 'customer'],
            'boxes' => [
                ['Customer Outstanding', $customers->sum('balance'), $url('customer'), 'primary', 'Overdue '.self::money($customers->where('overdue', true)->sum('balance'))],
                ['Vendor Outstanding', $vendors->sum('balance'), $url('vendor'), 'danger', 'Overdue '.self::money($vendors->where('overdue', true)->sum('balance'))],
            ],
            'tabs' => [['Customer Outstanding', $url('customer'), ! $vendor], ['Vendor Outstanding', $url('vendor'), $vendor]],
            'filters' => $this->filterFields($vendor ? 'Vendor, bill no. or PO no.' : 'Customer, invoice or order ID', ['state' => $this->select('Status', self::STATUSES)]), 'f' => $f, 'buttons' => [],
            'columns' => $vendor ? [
                'Vendor' => fn ($r) => $r['vendor'], 'Bill No.' => fn ($r) => self::link($r['url'], $r['number']), 'PO No.' => fn ($r) => $r['po_number'], 'Purchase Date' => fn ($r) => $r['date']->format('d M Y'), 'Due Date' => fn ($r) => $r['due_date']->format('d M Y'), 'Bill Amount' => fn ($r) => self::money($r['total']),
                'Paid' => fn ($r) => self::money($r['paid']), 'Balance' => fn ($r) => self::money($r['balance']), 'Branch' => fn ($r) => $r['branch'], 'Status' => fn ($r) => $this->invoiceBadges($r),
            ] : [
                'Customer' => fn ($r) => $r['customer'], 'Invoice No.' => fn ($r) => self::link($r['url'], $r['number']), 'Source' => fn ($r) => $r['source_label'], 'Invoice Date' => fn ($r) => $r['date']->format('d M Y'), 'Due Date' => fn ($r) => $r['due_date']->format('d M Y'), 'Invoice Amount' => fn ($r) => self::money($r['net_total']),
                'Paid' => fn ($r) => self::money($r['paid']), 'Balance' => fn ($r) => self::money($r['balance']), 'Branch' => fn ($r) => $r['branch'], 'Status' => fn ($r) => $this->invoiceBadges($r),
            ],
            'actions' => $vendor ? fn ($r) => array_filter([
                $can('accounts.purchases.show') ? ['View Bill', $r['url']] : null, $r['balance'] > 0 && $can('accounts.purchases.pay') ? ['Make Payment', $r['url'].'?open=pay'] : null, $statement('vendor', $r['vendor_id']),
            ]) : fn ($r) => array_filter([
                $can('accounts.invoices.show') ? ['View Invoice', $r['url']] : null, $r['balance'] > 0 && $can('accounts.invoices.pay') ? ['Record Payment', $r['url'].'?open=pay'] : null, $r['customer_id'] ? $statement('customer', $r['customer_id']) : null,
            ]),
            'rows' => $this->page($request, $rows->sortBy(fn ($r) => $r['due_date']->timestamp)),
        ]);
    }

    /** Statement of one customer or vendor: bills, payments and running balance. */
    public function statement(Request $request, string $type, int $id)
    {
        $f = $this->filters($request, []);
        $ledger = $this->ledger();
        if ($type === 'customer') {
            $bills = $ledger->invoices()->where('customer_id', $id)->where('state', 'open')->when($f['branch'], fn ($c) => $c->where('branch_id', $f['branch']));
            $moves = $bills->map(fn ($r) => ['date' => $r['date'], 'text' => 'Invoice '.$r['number'], 'debit' => $r['net_total'], 'credit' => 0.0])->values()
                ->concat($ledger->receipts()->whereIn('invoice_key', $bills->keys()->all())->where('credit', '!=', 0)->map(fn ($r) => ['date' => $r['date'], 'text' => ($r['is_refund'] ? 'Refund ' : 'Payment ').$r['number'].' for '.$r['invoice_number'].' ('.$r['mode_label'].')', 'debit' => $r['is_refund'] ? $r['amount'] : 0.0, 'credit' => $r['is_refund'] ? 0.0 : $r['amount']])->values());
            $name = $bills->first()['customer'] ?? null;
        } else {
            $bills = $ledger->bills()->where('vendor_id', $id)->where('approval', 'approved')->when($f['branch'], fn ($c) => $c->where('branch_id', $f['branch']));
            $moves = $bills->map(fn ($r) => ['date' => $r['date'], 'text' => 'Bill '.$r['number'], 'debit' => $r['total'], 'credit' => 0.0])->values()
                ->concat($ledger->vendorPayments()->whereIn('bill_key', $bills->keys()->all())->map(fn ($p) => ['date' => $p['date'], 'text' => 'Payment for '.$p['bill_number'].' ('.$p['mode_label'].')'.($p['reference'] ? ' ref '.$p['reference'] : ''), 'debit' => 0.0, 'credit' => $p['amount']])->values());
            $name = $bills->first()['vendor'] ?? null;
        }
        abort_if($name === null, 404);

        $moves = $moves->sortBy(fn ($m) => $m['date']->timestamp)->values();
        $before = $f['from'] ? $moves->filter(fn ($m) => $m['date']->toDateString() < $f['from']) : collect();
        $opening = round($before->sum('debit') - $before->sum('credit'), 2);
        $moves = $moves->filter(fn ($m) => (! $f['from'] || $m['date']->toDateString() >= $f['from']) && (! $f['to'] || $m['date']->toDateString() <= $f['to']));

        return Pdf::loadView('crm.accounts.module.statement-pdf', compact('type', 'name', 'moves', 'opening', 'f'))->download('statement-'.\Illuminate\Support\Str::slug($name).'.pdf');
    }
}
