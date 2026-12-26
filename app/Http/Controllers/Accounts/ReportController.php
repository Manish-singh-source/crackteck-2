<?php

namespace App\Http\Controllers\Accounts;

use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsLedger;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Spatie\SimpleExcel\SimpleExcelWriter;

/** Fifteen reports on one screen, all built from the same figures as the other Accounts screens. */
class ReportController extends AccountsController
{
    private const REPORTS = [
        'sales' => 'Sales Report', 'purchase' => 'Purchase Report', 'collection' => 'Customer Collection Report', 'vendor-payment' => 'Vendor Payment Report', 'expense' => 'Expense Report',
        'customer-outstanding' => 'Customer Outstanding Report', 'vendor-outstanding' => 'Vendor Outstanding Report', 'cash-bank' => 'Cash & Bank Report', 'branch' => 'Branch-wise Financial Report', 'source' => 'Source-wise Sales Report',
        'salesperson' => 'Salesperson Collection Report', 'engineer' => 'Engineer Collection Report', 'cod' => 'Delivery COD Report', 'gst' => 'GST Summary Report', 'scrap' => 'Scrap & Write-off Report',
    ];

    public function index(Request $request)
    {
        $report = $this->build($request);
        $ledger = $this->ledger();
        $f = $report['f'];
        $t = $ledger->totals($f['from'] ? Carbon::parse($f['from']) : null, $f['to'] ? Carbon::parse($f['to']) : null, $f['branch']);

        return view('crm.accounts.module.reports', $report + [
            'reports' => $this->available(), 'summary' => [['Total Sales', $t['sales']], ['Total Collections', $t['received']], ['Total Purchases', $t['purchases']], ['Total Expenses', $t['expenses']]],
            'branches' => AccountsAccess::isSuper() ? $this->branchOptions() : [], 'sources' => AccountsLedger::SOURCES, 'modes' => AccountsLedger::MODES, 'staff' => $this->staffOptions(),
            'statuses' => AccountsLedger::INVOICE_STATUSES + AccountsLedger::RECEIPT_STATUSES, 'needsBranch' => AccountsAccess::lockedBranch() === 0,
        ]);
    }

    public function export(Request $request)
    {
        $format = $request->input('format') === 'pdf' ? 'pdf' : 'xlsx';
        $r = $this->build($request);
        $name = $r['key'].'-report-'.now()->format('Ymd-His').'.'.$format;
        if ($format === 'pdf') {
            return Pdf::loadView('crm.accounts.module.report-pdf', $r)->setPaper('a4', 'landscape')->download($name);
        }

        $path = tempnam(sys_get_temp_dir(), 'acc');
        $writer = SimpleExcelWriter::create($path, 'xlsx')->noHeaderRow();
        $writer->addRow([$r['title']]);
        foreach ($r['selected'] as $label => $value) {
            $writer->addRow([$label, $this->plain($value)]);
        }
        $writer->addRow(['']);
        $writer->addRow(array_keys($r['columns']));
        foreach ($r['rows'] as $row) {
            $writer->addRow(array_map(fn ($k) => is_string($row[$k]) ? $this->plain($row[$k]) : $row[$k], array_values($r['columns'])));
        }
        $writer->addRow(array_map(fn ($k, $i) => $i === 0 ? 'Total' : ($r['totals'][$k] ?? ''), array_values($r['columns']), array_keys(array_values($r['columns']))));
        $writer->close();

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** Names typed by customers must not become formulas in Excel. */
    private function plain(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }

    /** The branch comparison is only for people who can see every branch. */
    private function available(): array
    {
        return AccountsAccess::isSuper() ? self::REPORTS : array_diff_key(self::REPORTS, ['branch' => 1]);
    }

    /** @return array{key:string,title:string,columns:array,rows:Collection,totals:array,boxes:array,selected:array,f:array} */
    private function build(Request $request): array
    {
        $key = is_string($request->input('report')) && isset($this->available()[$request->input('report')]) ? $request->input('report') : 'sales';
        $f = $this->filters($request, ['source', 'employee_id', 'mode', 'status', 'account']);
        if (! $request->hasAny(['from', 'to'])) {
            $f['from'] = today()->startOfMonth()->toDateString();
            $f['to'] = today()->toDateString();
        }
        $f['account'] = in_array($f['account'], ['cash', 'bank'], true) ? $f['account'] : null;
        $ledger = $this->ledger();
        $use = fn (Collection $rows) => $ledger->filter($rows, array_diff_key($f, ['account' => 1]));
        $day = fn (Carbon $d) => $d->format('d M Y');

        $invoice = fn ($r) => ['date' => $day($r['date']), 'number' => $r['number'], 'party' => $r['customer'], 'source' => $r['source_label'], 'ref' => $r['ref'], 'employee' => $r['employee'], 'branch' => $r['branch'], 'due' => $day($r['due_date']), 'total' => $r['net_total'], 'paid' => $r['paid'], 'balance' => $r['balance'], 'status' => $r['status_label'].($r['overdue'] ? ', Overdue' : '')];
        $receipt = fn ($r) => ['date' => $day($r['date']), 'number' => $r['number'], 'party' => $r['customer'], 'invoice' => $r['invoice_number'], 'source' => $r['source_label'], 'employee' => $r['employee'], 'branch' => $r['branch'], 'mode' => $r['mode_label'], 'reference' => $r['reference'], 'collected' => $r['is_refund'] ? 0.0 : $r['amount'], 'net' => $r['net'], 'pending' => in_array($r['status'], ['pending_handover', 'disputed'], true) ? $r['amount'] : 0.0, 'status' => $r['is_refund'] ? 'Refund' : $r['status_label']];
        $bill = fn ($r) => ['date' => $day($r['date']), 'party' => $r['vendor'], 'number' => $r['number'], 'po' => $r['po_number'], 'grn' => $r['grn'], 'branch' => $r['branch'], 'due' => $day($r['due_date']), 'taxable' => round($r['total'] - $r['tax'], 2), 'tax' => $r['tax'], 'total' => $r['total'], 'paid' => $r['paid'], 'balance' => $r['balance'], 'status' => $r['status_label'].($r['overdue'] ? ', Overdue' : '')];
        $receiptColumns = ['Date' => 'date', 'Receipt No.' => 'number', 'Customer' => 'party', 'Invoice / Order' => 'invoice', 'Source App' => 'source', 'Collected By' => 'employee', 'Branch' => 'branch', 'Mode' => 'mode', 'Reference' => 'reference', 'Status' => 'status'];
        $byRole = fn (string $role) => $use($ledger->receipts())->where('employee_role', $role)->where('is_refund', false)->map($receipt);
        $gst = fn (array $r) => $r['total'] > 0 ? round($r['tax'] * $r['net_total'] / $r['total'], 2) : 0.0; // GST of the part that was not returned
        $live = fn (Collection $rows) => $f['status'] ? $rows : $rows->whereNotIn('state', ['draft', 'cancelled', 'refunded']);
        $staffColumns = $receiptColumns + ['Collected' => 'collected', 'Handed Over / Received' => 'net', 'Pending Handover' => 'pending'];

        [$columns, $rows, $sums] = match ($key) {
            'sales' => [['Invoice Date' => 'date', 'Invoice No.' => 'number', 'Customer' => 'party', 'Source' => 'source', 'Order / Service ID' => 'ref', 'Salesperson / Engineer' => 'employee', 'Branch' => 'branch', 'Status' => 'status', 'Total' => 'total', 'Paid' => 'paid', 'Balance' => 'balance'], $live($use($ledger->invoices()))->map($invoice), ['total', 'paid', 'balance']],
            'purchase' => [['Purchase Date' => 'date', 'Vendor' => 'party', 'Bill No.' => 'number', 'PO No.' => 'po', 'GRN No.' => 'grn', 'Branch' => 'branch', 'Status' => 'status', 'Taxable' => 'taxable', 'GST' => 'tax', 'Bill Amount' => 'total', 'Paid' => 'paid', 'Balance' => 'balance'], $use($ledger->bills())->where('approval', 'approved')->map($bill), ['taxable', 'tax', 'total', 'paid', 'balance']],
            'collection' => [$receiptColumns + ['Received' => 'net', 'Pending Handover' => 'pending'], $use($ledger->receipts())->map($receipt), ['net', 'pending']],
            'vendor-payment' => [['Date' => 'date', 'Payment No.' => 'number', 'Vendor' => 'party', 'Bill No.' => 'bill', 'Branch' => 'branch', 'Mode' => 'mode', 'Reference' => 'reference', 'Paid By' => 'employee', 'Amount' => 'total'], $use($ledger->vendorPayments())->map(fn ($p) => ['date' => $day($p['date']), 'number' => $p['number'], 'party' => $p['vendor'], 'bill' => $p['bill_number'], 'branch' => $p['branch'], 'mode' => $p['mode_label'], 'reference' => $p['reference'] ?? '', 'employee' => $p['employee'], 'total' => $p['amount']]), ['total']],
            'expense' => [['Date' => 'date', 'Expense ID' => 'number', 'Employee / Payee' => 'party', 'Type' => 'type', 'Category' => 'category', 'Source App' => 'source', 'Branch' => 'branch', 'Payment' => 'status', 'Mode' => 'mode', 'Amount' => 'total', 'Paid' => 'paid'], $use($ledger->expenses())->where('approval', 'approved')->map(fn ($e) => ['date' => $day($e['date']), 'number' => $e['number'], 'party' => $e['payee'], 'type' => $e['type_label'], 'category' => \App\Models\CompanyExpense::CATEGORIES[$e['category']] ?? $e['category'], 'source' => $e['source_label'], 'branch' => $e['branch'], 'status' => $e['payment_label'], 'mode' => $e['payment_status'] === 'paid' ? AccountsLedger::MODES[$e['mode']] : '', 'total' => $e['amount'], 'paid' => $e['payment_status'] === 'paid' ? $e['amount'] : 0.0]), ['total', 'paid']],
            'customer-outstanding' => [['Customer' => 'party', 'Invoice No.' => 'number', 'Source' => 'source', 'Invoice Date' => 'date', 'Due Date' => 'due', 'Branch' => 'branch', 'Status' => 'status', 'Total' => 'total', 'Paid' => 'paid', 'Balance' => 'balance'], $use($ledger->invoices())->filter(fn ($r) => $r['balance'] > 0)->map($invoice), ['total', 'paid', 'balance']],
            'vendor-outstanding' => [['Vendor' => 'party', 'Bill No.' => 'number', 'PO No.' => 'po', 'Purchase Date' => 'date', 'Due Date' => 'due', 'Branch' => 'branch', 'Status' => 'status', 'Bill Amount' => 'total', 'Paid' => 'paid', 'Balance' => 'balance'], $use($ledger->bills())->filter(fn ($r) => $r['balance'] > 0)->map($bill), ['total', 'paid', 'balance']],
            'cash-bank' => [['Date' => 'date', 'Transaction ID' => 'number', 'Party' => 'party', 'Type' => 'type', 'Source App' => 'source', 'Branch' => 'branch', 'Account' => 'account', 'Mode' => 'mode', 'Reference' => 'reference', 'Money In' => 'in', 'Money Out' => 'out'],
                $use($ledger->transactions())->filter(fn ($t) => $t['in'] > 0 || $t['out'] > 0)->when($f['account'], fn ($c) => $c->filter(fn ($t) => ($t['mode'] === 'cash') === ($f['account'] === 'cash')))
                    ->map(fn ($t) => ['date' => $day($t['date']), 'number' => $t['number'], 'party' => $t['party'], 'type' => $t['type'], 'source' => AccountsLedger::SOURCES[$t['source']], 'branch' => $t['branch'], 'account' => $t['mode'] === 'cash' ? 'Cash' : 'Bank', 'mode' => AccountsLedger::MODES[$t['mode']], 'reference' => $t['reference'] ?? '', 'in' => $t['in'], 'out' => $t['out']]), ['in', 'out']],
            'branch' => [['Branch' => 'branch', 'Sales' => 'sales', 'Collections' => 'received', 'Purchases' => 'purchases', 'Expenses' => 'expenses', 'Customer Outstanding' => 'customer_due', 'Vendor Outstanding' => 'vendor_due', 'Cash Balance' => 'cash', 'Bank Balance' => 'bank'],
                AccountsAccess::branches()->when($f['branch'], fn ($c) => $c->only([$f['branch']]))->map(fn ($name, $id) => ['branch' => $name] + $ledger->totals($f['from'] ? Carbon::parse($f['from']) : null, $f['to'] ? Carbon::parse($f['to']) : null, $id)), ['sales', 'received', 'purchases', 'expenses', 'customer_due', 'vendor_due', 'cash', 'bank']],
            'source' => [['Source' => 'source', 'Invoices' => 'count', 'Total Sales' => 'total', 'Paid' => 'paid', 'Balance' => 'balance'], $live($use($ledger->invoices()))->groupBy('source_label')->map(fn ($g, $s) => ['source' => $s, 'count' => $g->count(), 'total' => round($g->sum('net_total'), 2), 'paid' => round($g->sum('paid'), 2), 'balance' => round($g->sum('balance'), 2)]), ['count', 'total', 'paid', 'balance']],
            'salesperson' => [$staffColumns, $byRole('sales_person'), ['collected', 'net', 'pending']],
            'engineer' => [$staffColumns, $byRole('engineer'), ['collected', 'net', 'pending']],
            'cod' => [$staffColumns, $use($ledger->receipts())->where('origin', 'cash_received')->filter(fn ($r) => str_starts_with((string) $r['invoice_key'], 'order:') && $r['employee_role'] === 'delivery_man')->map($receipt), ['collected', 'net', 'pending']],
            'scrap' => [['Date' => 'date', 'Product' => 'product', 'Serial No.' => 'serial', 'Branch' => 'branch', 'Reason' => 'reason', 'Scrapped By' => 'employee', 'Quantity' => 'count', 'Cost Value' => 'value'], $use($ledger->scrap())->map(fn ($s) => ['date' => $day($s['date']), 'count' => $s['quantity']] + $s), ['count', 'value']],
            'gst' => [['Date' => 'date', 'Type' => 'type', 'Document' => 'number', 'Party' => 'party', 'Branch' => 'branch', 'Taxable' => 'taxable', 'GST on Sales' => 'output', 'GST on Purchases' => 'input'],
                $use($ledger->invoices())->filter(fn ($r) => $r['tax'] > 0 && ! in_array($r['state'], ['draft', 'cancelled', 'refunded'], true))->map(fn ($r) => ['at' => $r['date']->timestamp, 'date' => $day($r['date']), 'type' => 'Sale', 'number' => $r['number'], 'party' => $r['customer'], 'branch' => $r['branch'], 'taxable' => round($r['net_total'] - $gst($r), 2), 'output' => $gst($r), 'input' => 0.0])->values()
                    ->concat($use($ledger->bills())->where('approval', 'approved')->where('tax', '>', 0)->map(fn ($r) => ['at' => $r['date']->timestamp, 'date' => $day($r['date']), 'type' => 'Purchase', 'number' => $r['number'], 'party' => $r['vendor'], 'branch' => $r['branch'], 'taxable' => round($r['total'] - $r['tax'], 2), 'output' => 0.0, 'input' => $r['tax']])->values())->sortByDesc('at'), ['output', 'input']],
        };

        $rows = $rows->values();
        $totals = collect($sums)->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all();
        $labels = array_flip($columns);
        $boxes = collect($totals)->map(fn ($v, $k) => [$labels[$k], $v, $k === 'count'])->values()->all();
        if ($key === 'gst') {
            $boxes[] = ['Net GST Payable', round($totals['output'] - $totals['input'], 2), false];
        }
        if ($key === 'cash-bank') {
            $b = $ledger->balances($f['to'] ? Carbon::parse($f['to']) : null, $f['branch']);
            // Balance at the start of the period: opening + in - out = balance.
            $start = $f['from'] ? $ledger->balances(Carbon::parse($f['from'])->subDay(), $f['branch']) : ['cash' => $b['opening_cash'], 'bank' => $b['opening_bank']];
            $boxes[] = ['Opening Balance', round(($f['account'] !== 'bank' ? $start['cash'] : 0) + ($f['account'] !== 'cash' ? $start['bank'] : 0), 2), false];
            if ($f['account'] !== 'bank') {
                $boxes[] = ['Cash Balance', $b['cash'], false];
            }
            if ($f['account'] !== 'cash') {
                $boxes[] = ['Bank Balance', $b['bank'], false];
            }
        }
        $period = ($f['from'] ? $day(Carbon::parse($f['from'])) : 'Beginning').' to '.($f['to'] ? $day(Carbon::parse($f['to'])) : 'today');

        return ['key' => $key, 'title' => self::REPORTS[$key], 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'boxes' => $boxes, 'f' => $f, 'countKeys' => ['count'], 'selected' => array_filter([
            'Period' => $period, 'Branch' => AccountsAccess::isSuper() ? ($this->branchOptions()[$f['branch']] ?? 'All branches') : ($this->branchOptions()[AccountsAccess::lockedBranch()] ?? 'Not set'),
            'Source App' => AccountsLedger::SOURCES[$f['source']] ?? null, 'Employee' => $this->staffOptions()[$f['employee_id']] ?? null, 'Payment Mode' => AccountsLedger::MODES[$f['mode']] ?? null,
            'Status' => (AccountsLedger::INVOICE_STATUSES + AccountsLedger::RECEIPT_STATUSES)[$f['status']] ?? null, 'Account' => $f['account'] ? ucfirst($f['account']) : null,
        ])];
    }
}
