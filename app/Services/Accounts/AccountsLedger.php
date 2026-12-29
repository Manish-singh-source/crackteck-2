<?php

namespace App\Services\Accounts;

use App\Services\PaymentLogService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every sale, receipt, purchase, expense and payment of the business in one shape, read live from the
 * tables where the apps, website and panel already save them. Nothing is copied, so a record made in an
 * app shows here at once and can never appear twice.
 *
 * Everything returned is already limited to the branch the logged-in person may see.
 */
class AccountsLedger
{
    public const SOURCES = [
        'customer_app' => 'Customer App', 'website' => 'Website', 'sales_app' => 'Sales Person App',
        'engineer_app' => 'Engineer App', 'delivery_app' => 'Delivery App', 'amc' => 'AMC', 'crm' => 'CRM',
    ];

    public const MODES = [
        'cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank Transfer',
        'cheque' => 'Cheque', 'netbanking' => 'Net Banking', 'online' => 'Online', 'unknown' => 'Not recorded',
    ];

    public const INVOICE_TYPES = [
        'order' => 'Order', 'service' => 'Service Bill', 'amc' => 'AMC', 'invoice' => 'Quotation Invoice',
        'manual' => 'CRM Invoice', 'part' => 'Spare Part',
    ];

    public const INVOICE_STATUSES = ['paid' => 'Paid', 'partial' => 'Partially Paid', 'unpaid' => 'Unpaid', 'draft' => 'Draft', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];

    public const RECEIPT_STATUSES = [
        'received' => 'Received', 'pending_confirmation' => 'Pending Confirmation', 'pending_handover' => 'Pending Handover',
        'disputed' => 'Disputed', 'confirmed' => 'Confirmed', 'failed' => 'Failed', 'refunded' => 'Refunded',
        'refund_pending' => 'Refund Pending Approval', 'refund_approved' => 'Refund Approved, Not Paid', 'refund_rejected' => 'Refund Rejected',
    ];

    public const APPROVALS = ['draft' => 'Draft', 'pending' => 'Pending Approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    public const EXPENSE_TYPES = ['expense' => 'Branch Expense', 'reimbursement' => 'Staff Reimbursement', 'payout' => 'Staff Payout', 'commission' => 'Sales Commission'];

    /** Short code of the table a receipt lives in, used in its number: RCP-O-00012. */
    private const RECEIPT_CODES = [
        'payments' => 'G', 'order_payments' => 'O', 'service_request_payments' => 'S', 'remote_amc_payments' => 'A',
        'account_payments' => 'T', 'cash_received' => 'C', 'parts' => 'P', 'earlier' => 'E', 'return_orders' => 'R', 'sales_returns' => 'RS', 'orders' => 'RO', 'account_adjustments' => 'AR', 'app_payments' => 'W',
    ];

    private array $memo = [];

    private ?int $locked;

    public function __construct(private PaymentLogService $paymentLog)
    {
        $this->locked = AccountsAccess::lockedBranch();
    }

    // ------------------------------------------------------------ what the screens use

    /** @return Collection<string, array> keyed "type:id", newest first */
    public function invoices(): Collection
    {
        return $this->memo['invoices'] ??= $this->visible($this->allInvoices());
    }

    /** One invoice ("type:id") for work outside Accounts, such as a delivery: not limited to the branch of the person. */
    public function invoice(string $key): ?array
    {
        return $this->allInvoices()->get($key);
    }

    /** Money from customers (and refunds to them), newest first, keyed "origin:id". */
    public function receipts(): Collection
    {
        return $this->memo['receipts'] ??= $this->visible($this->allReceipts());
    }

    /** The same receipts for every branch: company totals such as revenue and profit. */
    public function companyReceipts(): Collection
    {
        return $this->allReceipts();
    }

    public function bills(): Collection
    {
        return $this->memo['bills'] ??= $this->visible($this->allBills());
    }

    public function expenses(): Collection
    {
        return $this->memo['expenses'] ??= $this->visible($this->allExpenses());
    }

    /** One customer's bills and payments for the Customer App, whatever the branch. */
    public function forCustomer(int $customer): array
    {
        $own = fn (Collection $rows) => $rows->where('customer_id', $customer)->sortByDesc(fn ($r) => $r['date']->timestamp);

        return ['invoices' => $own($this->allInvoices())->where('state', '!=', 'draft'), 'receipts' => $own($this->allReceipts())];
    }

    /** Scrapped stock at cost price. No money moves, so it is not part of the totals. */
    public function scrap(): Collection
    {
        $branches = DB::table('warehouses')->pluck('branch_id', 'id');
        $names = DB::table('branches')->pluck('name', 'id');
        $default = AccountsAccess::defaultBranchId();

        return $this->visible(DB::table('scrap_items as s')->leftJoin('products as p', 'p.id', '=', 's.product_id')->leftJoin('product_serials as n', 'n.id', '=', 's.product_serial_id')->whereNull('s.deleted_at')
            ->get(['s.*', 'p.product_name as product', 'p.cost_price', 'n.warehouse_id'])->map(function ($s) use ($branches, $names, $default) {
                $branch = $branches[$s->warehouse_id] ?? $default;

                return ['date' => Carbon::parse($s->scrapped_at ?? $s->created_at), 'product' => $s->product_name ?: ($s->product ?: '—'), 'serial' => $s->serial_number ?: '—', 'reason' => $s->reason_for_scrap ?: '—', 'quantity' => (int) $s->quantity_scrapped,
                    'value' => round((int) $s->quantity_scrapped * (float) $s->cost_price, 2), 'branch_id' => $branch ? (int) $branch : null, 'branch' => $names[$branch] ?? '—'] + $this->employee($s->scrapped_by);
            }));
    }

    /** Payments made to vendors. */
    public function vendorPayments(): Collection
    {
        return $this->memo['vendorPayments'] ??= $this->visible($this->allVendorPayments());
    }

    /** Every movement of money: customer receipts, refunds, vendor payments, expenses and payouts paid. */
    public function transactions(): Collection
    {
        return $this->memo['transactions'] ??= $this->receipts()->map(fn ($r) => [
            'date' => $r['date'], 'number' => $r['number'], 'party' => $r['customer'], 'type' => $r['is_refund'] ? 'Customer Refund' : 'Customer Receipt',
            'source' => $r['source'], 'amount' => $r['amount'], 'mode' => $r['mode'], 'status' => $r['status'], 'status_label' => $r['status_label'],
            'reference' => $r['reference'], 'employee_id' => $r['employee_id'], 'employee' => $r['employee'], 'branch_id' => $r['branch_id'], 'branch' => $r['branch'], 'in' => max(0, $r['net']), 'out' => max(0, -$r['net']), 'url' => $r['url'],
        ])->values()->concat($this->vendorPayments()->map(fn ($p) => [
            'date' => $p['date'], 'number' => $p['number'], 'party' => $p['vendor'], 'type' => 'Vendor Payment',
            'source' => 'crm', 'amount' => $p['amount'], 'mode' => $p['mode'], 'status' => 'paid', 'status_label' => 'Paid',
            'reference' => $p['reference'], 'employee_id' => $p['employee_id'], 'employee' => $p['employee'], 'branch_id' => $p['branch_id'], 'branch' => $p['branch'], 'in' => 0.0, 'out' => $p['amount'], 'url' => $p['url'],
        ])->values())->concat($this->expenses()->where('payment_status', 'paid')->map(fn ($e) => [
            'date' => $e['paid_on'], 'number' => $e['number'], 'party' => $e['payee'], 'type' => $e['type_label'],
            'source' => $e['source'], 'amount' => $e['amount'], 'mode' => $e['mode'], 'status' => 'paid', 'status_label' => 'Paid',
            'reference' => $e['reference'], 'employee_id' => $e['employee_id'], 'employee' => $e['employee'], 'branch_id' => $e['branch_id'], 'branch' => $e['branch'], 'in' => 0.0, 'out' => $e['amount'], 'url' => $e['url'],
        ])->values())->sortByDesc(fn ($t) => $t['date']->timestamp)->values();
    }

    /** Cash and bank balance at the end of a day: opening balance + money in - money out. */
    public function balances(?Carbon $until = null, ?int $branch = null): array
    {
        $branch = $this->locked ?? $branch;
        $opening = DB::table('account_opening_balances')->when($branch !== null, fn ($q) => $q->where('branch_id', $branch))->selectRaw('COALESCE(SUM(cash),0) cash, COALESCE(SUM(bank),0) bank')->first();
        $rows = $this->transactions()
            ->when($branch !== null, fn ($c) => $c->where('branch_id', $branch))
            ->when($until, fn ($c) => $c->filter(fn ($t) => $t['date']->lte($until->copy()->endOfDay())));
        [$cash, $bank] = $rows->partition(fn ($t) => $t['mode'] === 'cash');
        $move = fn ($c) => $c->sum('in') - $c->sum('out');

        return ['cash' => round($opening->cash + $move($cash), 2), 'bank' => round($opening->bank + $move($bank), 2), 'opening_cash' => (float) $opening->cash, 'opening_bank' => (float) $opening->bank];
    }

    /** Totals used by the dashboard boxes and the branch table. */
    public function totals(?Carbon $from, ?Carbon $to, ?int $branch = null): array
    {
        $f = ['from' => $from, 'to' => $to, 'branch' => $branch];
        $balances = $this->balances($to, $branch);

        return [
            'sales' => round($this->filter($this->invoices(), $f)->sum('net_total'), 2),
            'received' => round($this->filter($this->receipts(), $f)->sum('net'), 2),
            'purchases' => round($this->filter($this->bills(), $f)->where('approval', 'approved')->sum('total'), 2),
            'expenses' => round($this->filter($this->expenses(), $f)->where('approval', 'approved')->sum('amount'), 2),
            'customer_due' => round($this->filter($this->invoices(), $f)->sum('balance'), 2),
            'vendor_due' => round($this->filter($this->bills(), $f)->sum('balance'), 2),
            'cash' => $balances['cash'],
            'bank' => $balances['bank'],
        ];
    }

    /**
     * @param  array  $f  from, to, branch, search, and any other key compared with the row's own value
     */
    public function filter(Collection $rows, array $f, array $searchIn = []): Collection
    {
        $f = array_filter($f, fn ($v) => $v !== null && $v !== '');
        $from = isset($f['from']) ? Carbon::parse($f['from'])->startOfDay() : null;
        $to = isset($f['to']) ? Carbon::parse($f['to'])->endOfDay() : null;
        $search = mb_strtolower(trim((string) ($f['search'] ?? '')));
        $branch = isset($f['branch']) ? (int) $f['branch'] : null;
        unset($f['from'], $f['to'], $f['search'], $f['branch']);

        return $rows->filter(function ($r) use ($from, $to, $search, $branch, $f, $searchIn) {
            if (($from && $r['date']->lt($from)) || ($to && $r['date']->gt($to)) || ($branch !== null && $r['branch_id'] !== $branch)) {
                return false;
            }
            foreach ($f as $key => $value) {
                if (array_key_exists($key, $r) && (string) $r[$key] !== (string) $value) {
                    return false;
                }
            }

            return $search === '' || str_contains(mb_strtolower(implode(' | ', array_map(fn ($k) => (string) ($r[$k] ?? ''), $searchIn))), $search);
        });
    }

    public static function mode(?string $mode, ?string $gateway = null): string
    {
        foreach ([$gateway, $mode] as $m) {
            $m = strtolower(trim((string) $m));
            if (in_array($m, ['upi', 'card', 'netbanking', 'cheque', 'bank_transfer', 'cash'], true)) {
                return $m;
            }
        }
        $m = strtolower(trim((string) $mode));

        return match (true) {
            $m === '' => $gateway ? 'online' : 'unknown',
            $m === 'cod' => 'cash',
            in_array($m, ['bank', 'neft', 'rtgs', 'imps'], true) => 'bank_transfer',
            default => 'online',
        };
    }

    // ------------------------------------------------------------ lookups

    private function visible(Collection $rows): Collection
    {
        return $rows->when($this->locked !== null, fn ($c) => $c->where('branch_id', '===', $this->locked))->sortByDesc(fn ($r) => $r['date']->timestamp);
    }

    private function staff(): Collection
    {
        return $this->memo['staff'] ??= DB::table('staff')->get(['id', 'first_name', 'last_name', 'staff_code', 'staff_role', 'branch_id'])->keyBy('id');
    }

    private function employee(?int $id): array
    {
        $s = $id ? $this->staff()->get($id) : null;

        return ['employee_id' => $s?->id, 'employee' => $s ? trim("{$s->first_name} {$s->last_name}") : '', 'employee_role' => $s?->staff_role, 'employee_code' => $s?->staff_code];
    }

    private function record(string $type, int|string $id): ?object
    {
        $this->memo['records'] ??= DB::table('account_records')->get()->keyBy(fn ($r) => $r->record_type.':'.$r->record_id);

        return $this->memo['records']->get($type.':'.$id);
    }

    /** Branch set on the record, else its parent's, else the employee's, else the main branch. */
    private function branchOf(string $type, int|string $id, ?int $employee = null, ?int $parent = null): array
    {
        $this->memo['branchNames'] ??= DB::table('branches')->pluck('name', 'id');
        $this->memo['default'] ??= AccountsAccess::defaultBranchId();
        $own = $this->record($type, $id)?->branch_id;
        $staff = $employee ? $this->staff()->get($employee)?->branch_id : null;
        $branch = $own ?? $parent ?? $staff ?? $this->memo['default'];

        return ['branch_id' => $branch ? (int) $branch : null, 'branch' => $this->memo['branchNames'][$branch] ?? '—', 'branch_fixed' => (bool) $own, 'branch_from_employee' => ! $own && ! $parent && $staff ? $employee : null];
    }

    private function name(?object $row): string
    {
        return trim(($row->first_name ?? '').' '.($row->last_name ?? '')) ?: '—';
    }

    // ------------------------------------------------------------ customer invoices

    private function saleRow(string $type, object $r, array $v): array
    {
        $status = $v['state'] ?? 'open'; // open, draft, cancelled, refunded
        $employee = $this->employee($v['employee_id'] ?? null);
        $dead = in_array($status, ['draft', 'cancelled', 'refunded'], true);

        return [
            'key' => "{$type}:{$r->id}", 'type' => $type, 'type_label' => self::INVOICE_TYPES[$type], 'id' => (int) $r->id,
            'number' => $v['number'], 'date' => Carbon::parse($v['date']), 'due_date' => $v['due_date'] ? Carbon::parse($v['due_date'])->startOfDay() : Carbon::parse($v['date'])->startOfDay()->addDays((int) ($r->credit_days ?? 0)),
            'customer_id' => $r->customer_id ? (int) $r->customer_id : null, 'customer' => $this->name($r), 'phone' => $r->phone ?? '',
            'source' => $v['source'], 'source_label' => self::SOURCES[$v['source']], 'ref' => $v['ref'] ?? '', 'ref_url' => $v['ref_url'] ?? null,
            'kind' => $v['kind'], 'total' => round((float) $v['total'], 2), 'returned' => round((float) ($v['returned'] ?? 0), 2),
            'tax' => round((float) ($v['tax'] ?? 0), 2), 'state' => $status, 'stored_paid' => $v['stored_paid'] ?? null, 'stored_date' => $v['stored_date'] ?? null, 'stored_mode' => $v['stored_mode'] ?? null,
            'net_total' => $dead ? 0.0 : round((float) $v['total'] - (float) ($v['returned'] ?? 0), 2),
            'notes' => $v['notes'] ?? null, 'url' => route('accounts.invoices.show', [$type, $r->id]),
        ] + $employee + $this->branchOf($type, $r->id, $employee['employee_id']);
    }

    /** Refund and purchase-return requests. */
    private function adjustments(): Collection
    {
        return $this->memo['adjustments'] ??= DB::table('account_adjustments')->orderBy('id')->get();
    }

    /** Invoices before payments are applied. */
    private function sales(): Collection
    {
        if (isset($this->memo['sales'])) {
            return $this->memo['sales'];
        }
        $customer = ['c.first_name', 'c.last_name', 'c.phone', 'c.credit_days'];
        $state = fn (string $s) => match ($s) {
            'cancelled', 'rejected' => 'cancelled', 'returned' => 'refunded', 'draft' => 'draft', default => 'open'
        };

        $orderInvoices = DB::table('invoices')->whereNotNull('order_id')->whereNull('deleted_at')->orderBy('id')->get(['order_id', 'invoice_number', 'due_date'])->keyBy('order_id');
        $orderRefunds = DB::table('return_orders')->where('refund_status', 'completed')->whereNull('deleted_at')->groupBy('order_number')->selectRaw('order_number, SUM(refund_amount) total')->pluck('total', 'order_number');
        $orders = DB::table('orders as o')->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')->whereNull('o.deleted_at')
            ->get(['o.id', 'o.customer_id', 'o.order_number', 'o.created_at', 'o.total_amount', 'o.tax_amount', 'o.status', 'o.source_platform', 'o.assigned_person_id', ...$customer])
            ->map(fn ($o) => $this->saleRow('order', $o, [
                'number' => $orderInvoices->get($o->id)?->invoice_number ?? $o->order_number, 'date' => $o->created_at, 'due_date' => $orderInvoices->get($o->id)?->due_date,
                'source' => ['mobile_app' => 'customer_app', 'website' => 'website'][$o->source_platform] ?? 'crm', 'ref' => $o->order_number, 'ref_url' => route('order.view', $o->id),
                'employee_id' => $o->assigned_person_id, 'kind' => 'Product', 'total' => $o->total_amount, 'tax' => $o->tax_amount, 'state' => $state($o->status),
                'returned' => $o->status === 'returned' ? 0 : min((float) $o->total_amount, (float) ($orderRefunds[$o->order_number] ?? 0)),
            ]));

        $engineers = DB::table('assigned_engineers')->whereNull('deleted_at')->where('status', 'active')->orderBy('id')->pluck('engineer_id', 'service_request_id');
        $service = DB::table('service_request_quotations as q')->join('service_requests as sr', 'sr.id', '=', 'q.request_id')->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
            ->whereNull('q.deleted_at')->whereNull('sr.deleted_at')->where('q.grand_total', '>', 0)
            ->get(['q.id', 'q.request_id as case_id', 'sr.request_id', 'sr.customer_id', 'sr.status', 'sr.request_source', 'q.invoice_number', DB::raw('COALESCE(q.invoice_date, q.created_at) as d'), 'q.due_date', 'q.grand_total', 'q.paid_amount', 'q.paid_at', 'q.payment_method',
                DB::raw('q.grand_total - (q.subtotal - q.total_discount + q.delivery_charge + q.round_off) as tax'), ...$customer])
            ->map(fn ($q) => $this->saleRow('service', $q, [
                'number' => $q->invoice_number ?: $q->request_id, 'date' => $q->d, 'due_date' => $q->due_date,
                'source' => isset($engineers[$q->case_id]) ? 'engineer_app' : ($q->request_source === 'customer' ? 'customer_app' : 'crm'), 'ref' => $q->request_id, 'ref_url' => route('service-request.view-quick-service-request', $q->id),
                'employee_id' => $engineers[$q->case_id] ?? null, 'kind' => 'Service', 'total' => $q->grand_total, 'tax' => max(0, (float) $q->tax), 'state' => $q->status === 'cancelled' && (float) $q->paid_amount <= 0 ? 'cancelled' : 'open',
                'stored_paid' => $q->paid_amount, 'stored_date' => $q->paid_at, 'stored_mode' => $q->payment_method,
            ]) + ['case_id' => (int) $q->case_id]);

        $parts = DB::table('service_request_product_request_parts as p')->join('service_requests as sr', 'sr.id', '=', 'p.request_id')->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
            ->whereNull('p.deleted_at')->whereNotNull('p.customer_approved_at')->where('p.quoted_amount', '>', 0)
            ->get(['p.id', 'p.request_id as case_id', 'sr.request_id', 'sr.customer_id', 'p.customer_approved_at', 'p.quoted_amount', 'p.unit_price', 'p.requested_quantity', 'p.tax_percent', 'p.paid_amount', 'p.status', 'p.engineer_id', 'p.cancelled_at', ...$customer])
            ->map(fn ($p) => $this->saleRow('part', $p, [
                'number' => 'PART-'.str_pad($p->id, 5, '0', STR_PAD_LEFT), 'date' => $p->customer_approved_at, 'due_date' => null, 'source' => 'engineer_app', 'ref' => $p->request_id, 'ref_url' => route('spare-parts-requests.view', $p->id),
                'employee_id' => $p->engineer_id, 'kind' => 'Service', 'total' => $p->quoted_amount, 'tax' => (float) $p->tax_percent > 0 ? max(0, (float) $p->quoted_amount - (float) $p->unit_price * max(1, (int) $p->requested_quantity)) : 0,
                'state' => ($p->cancelled_at || str_contains($p->status, 'rejected')) && (float) $p->paid_amount <= 0 ? 'cancelled' : 'open',
            ]));

        $amcInvoiceRows = DB::table('invoices')->whereNotNull('amc_id')->whereNull('deleted_at')->where('status', '!=', 'cancelled')->orderBy('id')->get(['amc_id', 'invoice_number', 'due_date', 'tax_amount']);
        $amcInvoices = $amcInvoiceRows->keyBy('amc_id');
        $amcTax = $amcInvoiceRows->groupBy('amc_id')->map->sum('tax_amount'); // a contract can have a further invoice for additions
        $amcs = DB::table('amcs as a')->leftJoin('customers as c', 'c.id', '=', 'a.customer_id')->whereNull('a.deleted_at')->where('a.payment_amount', '>', 0)
            ->get(['a.id', 'a.customer_id', 'a.request_id', 'a.status', 'a.payment_status', 'a.payment_amount', 'a.paid_at', DB::raw('COALESCE(a.request_date, a.created_at) as d'), ...$customer])
            ->map(fn ($a) => $this->saleRow('amc', $a, [
                'number' => $amcInvoices->get($a->id)?->invoice_number ?? $a->request_id, 'date' => $a->d, 'due_date' => $amcInvoices->get($a->id)?->due_date, 'source' => 'amc', 'ref' => $a->request_id, 'ref_url' => route('amcs-request.view', $a->id),
                'kind' => 'AMC', 'total' => $a->payment_amount, 'tax' => $amcTax->get($a->id, 0), 'state' => $state($a->status),
                'stored_paid' => $a->payment_status === 'paid' ? $a->payment_amount : 0, 'stored_date' => $a->paid_at,
            ]));

        $quotation = DB::table('quotation_invoices as i')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')->leftJoin('quotations as q', 'q.id', '=', 'i.quote_id')
            ->get(['i.id', 'i.customer_id', 'i.invoice_number', 'i.invoice_date', 'i.due_date', 'i.quote_id', 'q.quote_number', 'i.staff_id', 'i.grand_total', 'i.total_tax', 'i.status', 'i.paid_amount', 'i.paid_at', 'i.payment_method', 'i.notes', 'i.amc_plan_id', ...$customer])
            ->map(fn ($i) => $this->saleRow('invoice', $i, [
                'number' => $i->invoice_number, 'date' => $i->invoice_date, 'due_date' => $i->due_date, 'source' => 'sales_app', 'ref' => $i->quote_number, 'ref_url' => $i->quote_number ? route('quotation.view', $i->quote_id) : null,
                'employee_id' => $i->staff_id, 'kind' => $i->amc_plan_id ? 'AMC' : 'Product', 'total' => $i->grand_total, 'tax' => $i->total_tax, 'state' => $state($i->status), 'notes' => $i->notes,
                'stored_paid' => $i->paid_amount, 'stored_date' => $i->paid_at, 'stored_mode' => $i->payment_method,
            ]));

        $manual = DB::table('invoices as i')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')->where('i.invoice_type', 'manual')->whereNull('i.deleted_at')
            ->get(['i.id', 'i.customer_id', 'i.invoice_number', 'i.invoice_date', 'i.due_date', 'i.total_amount', 'i.tax_amount', 'i.paid_amount', 'i.returned_amount', 'i.status', 'i.paid_at', 'i.notes', ...$customer])
            ->map(function ($i) use ($state) {
                $record = $this->record('manual', $i->id);

                return $this->saleRow('manual', $i, [
                    'number' => $i->invoice_number, 'date' => $i->invoice_date, 'due_date' => $i->due_date, 'source' => 'crm', 'employee_id' => $record?->employee_id, 'kind' => $record?->category ?: 'Product',
                    'total' => $i->total_amount, 'tax' => $i->tax_amount, 'returned' => $i->returned_amount, 'state' => $state($i->status), 'notes' => $i->notes, 'stored_paid' => $i->paid_amount, 'stored_date' => $i->paid_at,
                ]);
            });

        // Money given back after approval makes the sale smaller.
        $refunded = $this->adjustments()->where('kind', 'refund')->where('status', 'paid')->groupBy(fn ($a) => "{$a->record_type}:{$a->record_id}")->map(fn ($g) => (float) $g->sum('amount'));

        return $this->memo['sales'] = collect([$orders, $service, $parts, $amcs, $quotation, $manual])->flatten(1)->map(function ($s) use ($refunded) {
            if (isset($refunded[$s['key']]) && $s['state'] === 'open') {
                $s['returned'] = round($s['returned'] + $refunded[$s['key']], 2);
                $s['net_total'] = round($s['net_total'] - $refunded[$s['key']], 2);
            }

            return $s;
        })->keyBy('key');
    }

    private function allInvoices(): Collection
    {
        $paid = $this->allReceipts()->groupBy('invoice_key')->map(fn ($g) => $g->sum('credit'));

        return $this->sales()->map(function ($r) use ($paid) {
            $r['paid'] = round((float) ($paid[$r['key']] ?? 0), 2);
            $r['balance'] = $r['state'] === 'open' ? max(0, round($r['net_total'] - $r['paid'], 2)) : 0.0;
            $r['status'] = $r['state'] !== 'open' ? $r['state'] : ($r['net_total'] <= 0 && $r['returned'] > 0 ? 'refunded' : ($r['balance'] <= 0 ? 'paid' : ($r['paid'] > 0 ? 'partial' : 'unpaid')));
            $r['status_label'] = self::INVOICE_STATUSES[$r['status']];
            $r['overdue'] = $r['balance'] > 0 && $r['due_date']->lt(today());

            return $r;
        });
    }

    // ------------------------------------------------------------ customer receipts

    /**
     * 'net'    = money the company holds (what "received" and the balances add up)
     * 'credit' = what the customer has paid off the invoice (also cash still with staff)
     */
    private function receiptRow(string $origin, int|string $id, ?array $sale, array $v): array
    {
        $record = $this->record($origin, $id);
        $employee = $this->employee($record?->employee_id ?? $v['employee_id'] ?? null);
        $refund = $v['is_refund'] ?? false;
        $amount = round((float) $v['amount'], 2);
        $status = $v['status'];
        $held = in_array($status, ['received', 'confirmed'], true) ? $amount : (float) ($v['kept'] ?? 0); // kept: the rest of a partly refunded payment
        $out = $refund && $status === 'refunded' ? $amount : 0.0;

        return [
            'key' => "{$origin}:{$id}", 'origin' => $origin, 'id' => $id, 'number' => ($refund ? 'REF-' : 'RCP-').self::RECEIPT_CODES[$origin].'-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT),
            'date' => Carbon::parse($v['date']), 'invoice_key' => $sale['key'] ?? null, 'invoice_number' => $sale['number'] ?? '—', 'invoice_url' => $sale['url'] ?? null, 'ref' => $sale['ref'] ?? '',
            'customer_id' => $sale['customer_id'] ?? $v['customer_id'] ?? null, 'customer' => $sale['customer'] ?? $v['customer'] ?? '—', 'phone' => $sale['phone'] ?? '',
            'source' => $v['source'] ?? $sale['source'] ?? 'crm', 'source_label' => self::SOURCES[$v['source'] ?? $sale['source'] ?? 'crm'],
            'amount' => $amount, 'mode' => $v['mode'], 'mode_label' => self::MODES[$v['mode']], 'reference' => $v['reference'] ?? '',
            'status' => $status, 'status_label' => self::RECEIPT_STATUSES[$status], 'is_refund' => $refund, 'remarks' => $v['remarks'] ?? (json_decode($record->data ?? '{}', true)['remarks'] ?? null),
            'net' => $refund ? -$out : $held,
            'credit' => $refund ? -$out : (in_array($status, ['pending_handover', 'disputed'], true) ? $amount : $held),
            'url' => route('accounts.receipts.show', [$origin, $id]),
        ] + $employee + $this->branchOf($origin, $id, $employee['employee_id'], $sale['branch_id'] ?? null);
    }

    private function allReceipts(): Collection
    {
        if (isset($this->memo['allReceipts'])) {
            return $this->memo['allReceipts'];
        }
        $sales = $this->sales();
        $caseBills = $sales->where('type', 'service')->keyBy('case_id');
        $saleOf = fn (string $source, $id) => $source === 'service' ? $caseBills->get($id) : $sales->get("{$source}:{$id}");
        $rows = collect();

        // 1. Cash collected by staff: waits for handover, then confirmed.
        $covered = []; // cash already listed here, to be left out of the payment rows below
        $cash = DB::table('cash_received as r')->leftJoin('customers as c', 'c.id', '=', 'r.customer_id')->leftJoin('service_requests as sr', 'sr.id', '=', 'r.service_request_id')
            ->whereNull('r.deleted_at')->get(['r.*', 'c.first_name', 'c.last_name', 'sr.request_id as case_number']);
        foreach ($cash as $c) {
            [$source, $parent] = $c->order_id ? ['order', $c->order_id] : ($c->service_request_id ? ['service', $c->service_request_id] : ['invoice', $c->quotation_invoice_id]);
            $confirmed = $c->status === 'received';
            $role = $this->staff()->get($c->staff_id)?->staff_role;
            $rows->push($this->receiptRow('cash_received', (int) $c->id, $saleOf($source, $parent), [
                'date' => $c->created_at, 'amount' => $c->amount, 'mode' => 'cash', 'employee_id' => $c->staff_id, 'customer_id' => $c->customer_id, 'customer' => $this->name($c), 'reference' => $c->case_number ?? '',
                'source' => ['delivery_man' => 'delivery_app', 'engineer' => 'engineer_app', 'sales_person' => 'sales_app'][$role] ?? 'crm',
                'status' => $confirmed ? 'confirmed' : ($this->record('cash_received', $c->id)?->state === 'disputed' ? 'disputed' : 'pending_handover'),
            ]));
            // The service app marks the payment completed at collection; orders and invoices only at handover.
            if ($source === 'service' || ($confirmed && $source === 'order')) {
                $covered["{$source}:{$parent}"] = ($covered["{$source}:{$parent}"] ?? 0) + (float) $c->amount;
            }
        }
        $notCovered = function (string $key, float $amount) use (&$covered): float {
            $use = min($amount, $covered[$key] ?? 0);
            $covered[$key] = ($covered[$key] ?? 0) - $use;

            return round($amount - $use, 2);
        };

        // 2. Order, service and AMC payments (app, website, gateway and panel). Gateway repeats are already merged.
        $gatewayRefunded = [];
        foreach ($this->paymentLog->query()->orderBy('payment_date')->orderBy('id')->get() as $p) {
            $mode = self::mode($p->method, $p->gateway);
            $amount = (float) $p->amount;
            if ($p->status === 'pending' && $mode === 'cash') {
                continue; // cash on delivery that nobody has collected yet
            }
            $office = str_starts_with((string) $p->reference, 'MAN-') || $this->record($p->origin, $p->id)?->source === 'crm';
            if ($p->status === 'completed' && $mode === 'cash' && ! $office && ($amount = $notCovered("{$p->source}:{$p->parent_id}", $amount)) <= 0) {
                continue;
            }
            if ($p->status === 'refunded' && $p->source === 'order') {
                $gatewayRefunded[$p->parent_id] = true;
            }
            $kept = $p->status === 'refunded' && $p->origin === 'payments' ? $this->keptAfterRefund((int) $p->id, $amount) : 0.0;
            $sale = $saleOf($p->source, $p->parent_id);
            $rows->push($this->receiptRow($p->origin, (int) $p->id, $sale, [
                'date' => $p->payment_date, 'amount' => $amount, 'mode' => $mode, 'reference' => $p->transaction_id ?: $p->reference, 'customer' => $this->name($p),
                'source' => $office ? 'crm' : $this->record($p->origin, $p->id)?->source, 'status' => ['completed' => 'received', 'pending' => 'pending_confirmation', 'failed' => 'failed', 'refunded' => 'refunded'][$p->status],
                'kept' => $kept, 'remarks' => $kept > 0 ? 'Refunded ₹'.number_format($amount - $kept, 2).' of ₹'.number_format($amount, 2).'.' : null,
            ]));
        }

        // 3. Payments entered in Accounts against CRM and quotation invoices.
        $entered = [];
        foreach (DB::table('account_payments')->where('direction', 'in')->orderBy('id')->get() as $p) {
            $key = "{$p->record_type}:{$p->record_id}";
            $entered[$key][] = (float) $p->amount;
            $mode = self::mode($p->mode);
            if (! str_starts_with((string) $p->reference, 'CASH-')) { // that cash is listed above as the collection
                $rows->push($this->receiptRow('account_payments', (int) $p->id, $sales->get($key), ['date' => $p->paid_on, 'amount' => $p->amount, 'mode' => $mode, 'reference' => $p->reference, 'employee_id' => $p->employee_id, 'source' => $this->record('account_payments', $p->id)?->source ?? 'crm', 'status' => 'received', 'remarks' => $p->remarks]));
            }
        }

        // 4. Spare parts paid on their own during a service case.
        foreach (DB::table('service_request_product_request_parts')->whereNull('deleted_at')->where('paid_amount', '>', 0)->get(['id', 'request_id', 'paid_amount', 'paid_at', 'updated_at', 'payment_mode', 'payment_reference', 'engineer_id']) as $p) {
            $rows->push($this->receiptRow('parts', (int) $p->id, $sales->get("part:{$p->id}"), ['date' => $p->paid_at ?? $p->updated_at, 'amount' => $p->paid_amount, 'mode' => self::mode($p->payment_mode), 'reference' => $p->payment_reference, 'employee_id' => $p->engineer_id, 'source' => 'engineer_app', 'status' => 'received']));
        }

        // 5. Bills marked paid before payments were itemised: the part that has no payment row of its own.
        $listed = $rows->where('is_refund', false)->groupBy('invoice_key')->map(fn ($g) => $g->sum('net'));
        foreach ($sales->filter(fn ($s) => (float) $s['stored_paid'] > 0) as $s) {
            $rest = round((float) $s['stored_paid'] - (float) ($listed[$s['key']] ?? 0), 2);
            if ($rest <= 0) {
                continue;
            }
            $lines = $s['type'] === 'invoice' ? $this->noteLines($s, count($entered[$s['key']] ?? [])) : [];
            if (round(array_sum(array_column($lines, 'amount')), 2) > $rest) {
                $lines = [];
            }
            $left = round($rest - array_sum(array_column($lines, 'amount')), 2);
            if ($left > 0) {
                $lines[] = ['date' => $s['stored_date'] ?? $s['date'], 'amount' => $left, 'mode' => self::mode($s['stored_mode']), 'reference' => ''];
            }
            $code = array_search($s['type'], array_keys(self::INVOICE_TYPES)) + 1;
            foreach ($lines as $n => $line) {
                $rows->push($this->receiptRow('earlier', "{$code}-{$s['id']}-".($n + 1), $s, $line + ['source' => 'crm', 'status' => 'received', 'remarks' => 'Entered before payments were itemised.']));
            }
        }

        // 6. Refunds paid back to customers.
        $orderByNumber = $sales->where('type', 'order')->keyBy('ref');
        $returned = [];
        foreach (DB::table('return_orders')->whereNull('deleted_at')->where('refund_status', 'completed')->where('refund_amount', '>', 0)->get() as $r) {
            $sale = $orderByNumber->get($r->order_number);
            $returned[$sale['id'] ?? 0] = true;
            if ($sale && isset($gatewayRefunded[$sale['id']])) {
                continue; // the payment itself is already marked refunded
            }
            $rows->push($this->receiptRow('return_orders', (int) $r->id, $sale, ['date' => $r->return_completed_at ?? $r->updated_at, 'amount' => $r->refund_amount, 'mode' => $r->payment_method_snapshot === 'online' ? 'online' : 'bank_transfer', 'reference' => $r->refund_reference ?: $r->return_order_number, 'status' => 'refunded', 'is_refund' => true, 'remarks' => $r->refund_notes]));
        }
        $received = $rows->where('is_refund', false)->groupBy('invoice_key')->map(fn ($g) => $g->sum('net'));
        foreach (DB::table('orders')->whereNull('deleted_at')->where('refund_status', 'completed')->where('refund_amount', '>', 0)->get(['id', 'refund_amount', 'cancelled_at', 'updated_at', 'order_number']) as $o) {
            $amount = min((float) $o->refund_amount, (float) ($received["order:{$o->id}"] ?? 0));
            if (! isset($returned[$o->id]) && ! isset($gatewayRefunded[$o->id]) && $amount > 0) {
                $rows->push($this->receiptRow('orders', (int) $o->id, $sales->get("order:{$o->id}"), ['date' => $o->cancelled_at ?? $o->updated_at, 'amount' => $amount, 'mode' => 'bank_transfer', 'reference' => $o->order_number, 'status' => 'refunded', 'is_refund' => true]));
            }
        }
        foreach (DB::table('sales_returns')->where('refund_method', 'refund')->where('refund_amount', '>', 0)->orderBy('id')->get() as $r) {
            $key = "manual:{$r->invoice_id}";
            $amount = min((float) $r->refund_amount, (float) ($received[$key] ?? 0));
            if ($amount > 0) {
                $received[$key] = $received[$key] - $amount;
                $rows->push($this->receiptRow('sales_returns', (int) $r->id, $sales->get($key), ['date' => $r->return_date, 'amount' => $amount, 'mode' => 'unknown', 'reference' => $r->return_number, 'status' => 'refunded', 'is_refund' => true, 'remarks' => $r->reason]));
            }
        }

        foreach ($this->adjustments()->where('kind', 'refund') as $a) {
            $rows->push($this->receiptRow('account_adjustments', (int) $a->id, $sales->get("{$a->record_type}:{$a->record_id}"), ['date' => $a->paid_on ?? $a->created_at, 'amount' => $a->amount, 'mode' => self::mode($a->mode), 'reference' => $a->reference, 'employee_id' => $a->requested_by, 'source' => 'crm',
                'status' => $a->status === 'paid' ? 'refunded' : 'refund_'.$a->status, 'is_refund' => true, 'remarks' => $a->reason]));
        }

        // 7. Paid in the Customer App, not confirmed. Confirmed ones are in the lists above.
        foreach (DB::table('account_app_payments')->where('status', '!=', 'confirmed')->get() as $p) {
            $rows->push($this->receiptRow('app_payments', (int) $p->id, $sales->get("{$p->record_type}:{$p->record_id}"), ['date' => $p->created_at, 'amount' => $p->amount, 'mode' => 'online', 'reference' => $p->reference, 'source' => 'customer_app',
                'status' => $p->status === 'pending' ? 'pending_confirmation' : 'failed', 'remarks' => $p->reject_reason]));
        }

        return $this->memo['allReceipts'] = $rows->keyBy('key');
    }

    /** Part of a gateway payment that stays with the company after a partial refund. */
    private function keptAfterRefund(int $paymentId, float $amount): float
    {
        $payload = json_decode((string) DB::table('payments')->where('id', $paymentId)->value('gateway_payload'), true) ?: [];
        $paise = data_get($payload, 'payload.payment.entity.amount_refunded') ?: data_get($payload, 'payload.refund.entity.amount') ?: data_get($payload, 'refund.amount');

        return is_numeric($paise) && $paise > 0 ? max(0, round($amount - $paise / 100, 2)) : 0.0;
    }

    /** Payments of a quotation invoice kept as text: "Payment 1,000.00 on 2026-12-22 via UPI (ref X)". */
    private function noteLines(array $sale, int $newer): array
    {
        preg_match_all('/Payment ([\d,]+\.\d{2}) on (\d{4}-\d{2}-\d{2}) via ([^\n(]+?)(?: \(ref ([^)\n]+)\))?\s*$/m', (string) $sale['notes'], $m, PREG_SET_ORDER);

        return array_map(fn ($x) => [
            'date' => $x[2], 'amount' => (float) str_replace(',', '', $x[1]), 'reference' => $x[4] ?? '',
            'mode' => match (strtolower(trim($x[3]))) {
                'cash' => 'cash', 'cheque' => 'cheque', 'bank transfer' => 'bank_transfer', 'upi' => 'upi', default => 'online'
            },
        ], $newer ? array_slice($m, 0, -$newer) : $m);
    }

    // ------------------------------------------------------------ vendors

    private function allBills(): Collection
    {
        if (isset($this->memo['allBills'])) {
            return $this->memo['allBills'];
        }
        $returns = $this->adjustments()->where('kind', 'purchase_return')->groupBy('record_id');
        // GRNs made on the bill itself, and those made on the purchase order the bill is for.
        $grns = DB::table('stock_receipts as r')->leftJoin('purchase_orders as o', 'o.id', '=', 'r.purchase_order_id')
            ->leftJoin('vendor_purchase_orders as x', fn ($j) => $j->on('x.po_number', '=', 'o.po_number')->on('x.vendor_id', '=', 'o.vendor_id'))
            ->where('r.status', 'submitted')->orderBy('r.id')->get([DB::raw('COALESCE(r.vendor_purchase_order_id, x.id) as vendor_purchase_order_id'), 'r.receipt_number'])->groupBy('vendor_purchase_order_id');

        return $this->memo['allBills'] = DB::table('vendor_purchase_orders as b')->leftJoin('vendors as v', 'v.id', '=', 'b.vendor_id')->whereNull('b.deleted_at')
            ->get(['b.*', 'v.company_name', 'v.first_name', 'v.last_name', 'v.gst_no', 'v.phone'])->map(function ($b) use ($grns, $returns) {
                $record = $this->record('bill', $b->id);
                $approval = $record?->state === 'draft' && $b->po_status === 'pending' ? 'draft' : $b->po_status;
                $gross = round((float) $b->po_amount, 2);
                $returned = round((float) $returns->get($b->id, collect())->where('status', 'approved')->sum('amount'), 2);
                $total = round($gross - $returned, 2);
                $paid = round((float) $b->po_amount_paid, 2);
                $balance = $approval === 'approved' ? max(0, round($total - $paid, 2)) : 0.0;
                $payment = $paid <= 0 ? 'unpaid' : ($paid >= $total ? 'paid' : 'partial');
                $data = json_decode($record->data ?? '{}', true);

                return [
                    'key' => "bill:{$b->id}", 'id' => (int) $b->id, 'number' => $b->invoice_number, 'po_number' => $b->po_number ?: '—',
                    'grn' => $grns->get($b->id)?->pluck('receipt_number')->implode(', ') ?: ($data['grn'] ?? '—'), 'has_grn' => $grns->has($b->id),
                    'date' => Carbon::parse($b->purchase_date), 'due_date' => Carbon::parse($b->po_amount_due_date)->startOfDay(),
                    'vendor_id' => (int) $b->vendor_id, 'vendor' => $b->company_name ?: $this->name($b), 'gstin' => $b->vendor_gstin ?: $b->gst_no, 'phone' => $b->phone,
                    'gross' => $gross, 'returned' => $returned, 'return_pending' => $returns->get($b->id, collect())->contains('status', 'pending'),
                    'total' => $total, 'paid' => $paid, 'balance' => $balance, 'tax' => $gross > 0 ? round((float) $b->tax_amount * $total / $gross, 2) : 0.0, 'attachment' => $b->invoice_pdf,
                    'approval' => $approval, 'approval_label' => self::APPROVALS[$approval], 'payment' => $payment, 'status' => $payment,
                    'status_label' => ['unpaid' => 'Unpaid', 'partial' => 'Partially Paid', 'paid' => 'Paid'][$payment], 'overdue' => $balance > 0 && Carbon::parse($b->po_amount_due_date)->startOfDay()->lt(today()),
                    'source' => 'crm', 'source_label' => 'CRM', 'data' => $data, 'url' => route('accounts.purchases.show', $b->id),
                ] + $this->employee($record?->employee_id) + $this->branchOf('bill', $b->id, $record?->employee_id);
            })->keyBy('key');
    }

    private function allVendorPayments(): Collection
    {
        $entered = DB::table('account_payments')->where('direction', 'out')->where('record_type', 'bill')->orderBy('id')->get()->groupBy('record_id');

        return $this->allBills()->filter(fn ($b) => $b['paid'] > 0)->flatMap(function ($b) use ($entered) {
            $row = fn ($number, $date, $amount, $mode, $ref, $remarks, $by) => [
                'number' => $number, 'date' => Carbon::parse($date), 'amount' => round((float) $amount, 2), 'mode' => $mode, 'mode_label' => self::MODES[$mode], 'reference' => $ref, 'remarks' => $remarks,
                'vendor_id' => $b['vendor_id'], 'vendor' => $b['vendor'], 'bill_key' => $b['key'], 'bill_number' => $b['number'], 'po_number' => $b['po_number'], 'branch_id' => $b['branch_id'], 'branch' => $b['branch'], 'source' => 'crm', 'url' => $b['url'],
            ] + $this->employee($by);
            $rows = $entered->get($b['id'], collect())->map(fn ($p) => $row($p->txn_number, $p->paid_on, $p->amount, self::mode($p->mode), $p->reference, $p->remarks, $p->created_by));
            $rest = round($b['paid'] - $rows->sum('amount'), 2);

            return $rest > 0 ? $rows->push($row('VPY-E-'.str_pad($b['id'], 5, '0', STR_PAD_LEFT), $b['date'], $rest, 'unknown', '', 'Entered on the bill before payments were itemised.', null)) : $rows;
        })->values();
    }

    // ------------------------------------------------------------ expenses and staff payouts

    private function allExpenses(): Collection
    {
        $paidRows = DB::table('account_payments')->where('direction', 'out')->whereIn('record_type', ['expense', 'reimbursement'])->get()->keyBy(fn ($p) => $p->record_type.':'.$p->record_id);
        $row = function (string $type, int $id, array $v) use ($paidRows) {
            $payment = $paidRows->get("{$type}:{$id}");
            $record = $this->record($type, $id);
            $employee = $this->employee($v['employee_id'] ?? null);
            $data = json_decode($record->data ?? '{}', true);

            return [
                'key' => "{$type}:{$id}", 'type' => $type, 'type_label' => self::EXPENSE_TYPES[$type], 'id' => $id, 'number' => $v['number'], 'date' => Carbon::parse($v['date']),
                'payee' => $v['payee'] ?: ($employee['employee'] ?: '—'), 'category' => $record?->category ?: $v['category'], 'source' => $record?->source ?: $v['source'],
                'source_label' => self::SOURCES[$record?->source ?: $v['source']], 'amount' => round((float) $v['amount'], 2), 'reason' => $v['reason'],
                'approval' => $v['approval'], 'approval_label' => self::APPROVALS[$v['approval']], 'payment_status' => $v['paid'] ? 'paid' : 'unpaid', 'payment_label' => $v['paid'] ? 'Paid' : 'Unpaid',
                'mode' => $payment ? self::mode($payment->mode) : self::mode($v['mode'] ?? null), 'reference' => $payment->reference ?? $v['reference'] ?? '',
                'paid_on' => Carbon::parse($payment->paid_on ?? $v['paid_on'] ?? $v['date']), 'attachment' => $v['attachment'] ?? null, 'payout_details' => $v['payout_details'] ?? null,
                'remarks' => $payment->remarks ?? $data['remarks'] ?? null, 'data' => $data, 'url' => route('accounts.expenses.show', [$type, $id]),
            ] + $employee + $this->branchOf($type, $id, $employee['employee_id']);
        };
        $role = fn ($staff) => ['delivery_man' => 'delivery_app', 'engineer' => 'engineer_app', 'sales_person' => 'sales_app'][$this->staff()->get($staff)?->staff_role] ?? 'crm';
        $pad = fn ($id) => str_pad((string) $id, 5, '0', STR_PAD_LEFT);

        $company = DB::table('company_expenses')->whereNull('deleted_at')->get()->map(fn ($e) => $row('expense', (int) $e->id, [
            'number' => 'EXP-'.$pad($e->id), 'date' => $e->expense_date, 'payee' => $e->payee, 'category' => $e->category, 'source' => 'crm', 'amount' => $e->amount, 'reason' => $e->notes,
            'approval' => $e->approval_status, 'paid' => $e->payment_status === 'paid', 'mode' => $e->payment_mode, 'reference' => $e->reference, 'attachment' => $e->attachment, 'employee_id' => $e->created_by,
        ]));
        $claims = DB::table('staff_wallet')->get()->map(fn ($e) => $row('reimbursement', (int) $e->id, [
            'number' => 'REI-'.$pad($e->id), 'date' => $e->created_at, 'payee' => null, 'category' => 'Reimbursement', 'source' => $role($e->staff_id), 'amount' => $e->amount, 'reason' => $e->reason,
            'approval' => ['pending' => 'pending', 'admin_rejected' => 'rejected'][$e->status] ?? 'approved', 'paid' => $e->status === 'paid', 'paid_on' => $e->updated_at, 'attachment' => $e->receipt, 'employee_id' => $e->staff_id,
        ]));
        $payouts = DB::table('withdrawal_requests')->get()->map(fn ($e) => $row('payout', (int) $e->id, [
            'number' => $e->withdrawal_no, 'date' => $e->requested_at, 'payee' => null, 'category' => 'Staff Payout', 'source' => $role($e->staff_id), 'amount' => $e->amount, 'reason' => $e->reason,
            'approval' => ['pending' => 'pending', 'rejected' => 'rejected'][$e->status] ?? 'approved', 'paid' => $e->status === 'paid', 'paid_on' => $e->paid_at, 'mode' => $e->payout_method, 'reference' => $e->payment_reference,
            'employee_id' => $e->staff_id, 'payout_details' => $e->payout_details,
        ]));
        $commission = DB::table('sales_commission_payouts')->get()->map(fn ($e) => $row('commission', (int) $e->id, [
            'number' => $e->payout_number, 'date' => $e->paid_at ?? $e->created_at, 'payee' => null, 'category' => 'Commission', 'source' => 'crm', 'amount' => $e->amount, 'reason' => $e->notes,
            'approval' => 'approved', 'paid' => true, 'paid_on' => $e->paid_at, 'mode' => $e->payment_mode, 'reference' => $e->payment_reference, 'employee_id' => $e->staff_id,
        ]));

        return collect([$company, $claims, $payouts, $commission])->flatten(1)->keyBy('key');
    }
}
