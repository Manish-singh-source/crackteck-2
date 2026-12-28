<?php

namespace App\Http\Controllers\Accounts;

use App\Models\AccountAdjustment;
use App\Models\AccountRecord;
use App\Models\Invoice;
use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsEntry;
use App\Services\Accounts\AccountsLedger;
use App\Support\PanelPermission;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Sales & Invoices: orders, service bills, AMCs, quotation invoices and invoices made here. */
class InvoiceController extends AccountsController
{
    private const KINDS = ['Product' => 'Product', 'Service' => 'Service', 'AMC' => 'AMC'];

    public function index(Request $request)
    {
        $f = $this->filters($request, ['search', 'source', 'status']);
        $ledger = $this->ledger();
        $rows = $ledger->filter($ledger->invoices(), $f, ['number', 'customer', 'ref', 'phone']);
        $q = array_filter(['status' => null] + $f);
        $can = fn ($r) => PanelPermission::allowsRoute($r);

        return $this->listing($request, 'invoices', [
            'title' => 'Sales & Invoices', 'subtitle' => 'Every sale from the apps, website, AMC and CRM.', 'route' => 'accounts.invoices.index',
            'boxes' => [
                ['Total Invoices', $rows->sum('net_total'), route('accounts.invoices.index', $q), 'primary', $rows->count().' invoices'],
                ['Paid', $rows->where('status', 'paid')->sum('net_total'), route('accounts.invoices.index', $q + ['status' => 'paid']), 'success', $rows->where('status', 'paid')->count().' invoices'],
                ['Partially Paid', $rows->where('status', 'partial')->sum('net_total'), route('accounts.invoices.index', $q + ['status' => 'partial']), 'warning', 'Balance '.self::money($rows->where('status', 'partial')->sum('balance'))],
                ['Unpaid', $rows->where('status', 'unpaid')->sum('net_total'), route('accounts.invoices.index', $q + ['status' => 'unpaid']), 'danger', $rows->where('status', 'unpaid')->count().' invoices'],
            ],
            'filters' => $this->filterFields('Invoice no., customer or order ID', ['source' => $this->select('Source', AccountsLedger::SOURCES), 'status' => $this->select('Payment Status', AccountsLedger::INVOICE_STATUSES)]), 'f' => $f,
            'buttons' => [['Create Invoice', route('accounts.invoices.create'), 'accounts.invoices.create']],
            'columns' => [
                'Invoice Number' => fn ($r) => self::link($r['url'], $r['number']), 'Date' => fn ($r) => $r['date']->format('d M Y'), 'Customer' => fn ($r) => $r['customer'], 'Source' => fn ($r) => $r['source_label'],
                'Order / Service ID' => fn ($r) => $r['ref'] ?: '—', 'Salesperson / Engineer' => fn ($r) => $r['employee'] ?: '—', 'Branch' => fn ($r) => $r['branch'],
                'Total' => fn ($r) => self::money($r['total'] - $r['returned']), 'Paid' => fn ($r) => self::money($r['paid']), 'Balance' => fn ($r) => self::money($r['balance']), 'Status' => fn ($r) => $this->invoiceBadges($r),
            ],
            'actions' => fn ($r) => array_filter([
                ['View', $r['url']],
                $r['balance'] > 0 && $can('accounts.invoices.pay') ? ['Record Payment', $r['url'].'?open=pay'] : null,
                $r['status'] !== 'draft' && $can('accounts.invoices.download') ? ['Download', route('accounts.invoices.download', [$r['type'], $r['id']])] : null,
                $r['status'] === 'draft' && $can('accounts.invoices.edit') ? ['Edit Draft', route('accounts.invoices.edit', $r['id'])] : null,
            ]),
            'rows' => $this->page($request, $rows),
        ]);
    }

    public function show(string $type, int $id)
    {
        $ledger = $this->ledger();
        $r = $this->find($ledger->invoices(), "{$type}:{$id}");
        $can = fn (string $route) => PanelPermission::allowsRoute($route);
        $payments = $ledger->receipts()->where('invoice_key', $r['key']);
        $record = AccountRecord::for($type, $id);
        $data = $record->data ?? [];

        $modals = $r['balance'] > 0 && $can('accounts.invoices.pay') ? [$this->paymentModal(route('accounts.invoices.pay', [$type, $id]), 'Record Payment', ['Invoice' => $r['number'], 'Customer' => $r['customer'], 'Already paid' => self::money($r['paid']), 'Balance' => self::money($r['balance'])], $r['balance'], [
            'employee_id' => ['label' => 'Collected By', 'type' => 'select', 'options' => $this->staffOptions(), 'hint' => 'Cash collected by a delivery person, engineer or salesperson waits for cash handover.'],
        ])] : [];
        $cancel = in_array($type, ['manual', 'invoice'], true) && in_array($r['state'], ['open', 'draft'], true) && $r['paid'] <= 0 && $can('accounts.invoices.cancel');
        if ($cancel) {
            $modals[] = ['id' => 'cancel', 'title' => 'Cancel Invoice', 'action' => route('accounts.invoices.cancel', [$type, $id]), 'submit' => 'Cancel Invoice', 'danger' => true, 'text' => 'A cancelled invoice cannot be opened again. The units reserved for it are free again.', 'fields' => ['reason' => ['label' => 'Reason', 'type' => 'textarea', 'required' => true]]];
        }
        $refunds = $payments->where('origin', 'account_adjustments');
        $refundable = round($payments->sum('net') - $refunds->whereIn('status', ['refund_pending', 'refund_approved'])->sum('amount'), 2);
        if ($type !== 'order' && $r['state'] === 'open' && $refundable > 0 && $can('accounts.invoices.refund')) {
            $modals[] = ['id' => 'refund', 'title' => 'Request Refund', 'action' => route('accounts.invoices.refund', [$type, $id]), 'submit' => 'Submit for Approval', 'text' => 'The refund is counted only after it is approved and paid.', 'fields' => [
                'amount' => ['label' => 'Refund Amount (₹)', 'type' => 'number', 'max' => $refundable, 'required' => true, 'hint' => 'Up to '.self::money($refundable)],
                'reason' => ['label' => 'Reason', 'type' => 'textarea', 'required' => true],
            ]];
        }
        $waiting = $refunds->whereIn('status', ['refund_pending', 'refund_approved'])->sortBy('id')->first();
        $modals = array_merge($modals, $waiting ? $this->refundModals($waiting) : [], $this->branchModal($type, $id, $r['branch_id']));
        $more = $type === 'manual' && ! in_array($r['state'], ['draft', 'cancelled'], true) && $can('sales.show') ? [['Return / Email Invoice', route('sales.show', $id)]] : [];
        $invoice = $type === 'manual' ? Invoice::with('deliveries')->find($id) : null;
        $delivery = $invoice?->deliveries->sortByDesc('id')->first();
        if ($invoice?->fulfilment === 'reserved' && ! $invoice->deliveries->whereIn('status', ['assigned', 'dispatched'])->count() && $can('stock-deliveries.create')) {
            $more[] = ['Assign Delivery', route('stock-deliveries.create', ['invoice' => $id])];
        } elseif ($delivery && $can('stock-deliveries.show')) {
            $more[] = ['Delivery '.$delivery->delivery_number, route('stock-deliveries.show', $delivery->id)];
        }

        return view('crm.accounts.module.show', [
            'heading' => 'Invoice '.$r['number'], 'back' => $this->back('invoices'), 'status' => $this->invoiceBadges($r),
            'boxes' => [['Total Amount', $r['total'] - $r['returned']], ['Paid Amount', $r['paid']], ['Balance', $r['balance']], ['Payment Status', $r['status_label']]],
            'links' => array_values(array_filter([
                $r['state'] !== 'draft' && $can('accounts.invoices.download') ? ['Download', route('accounts.invoices.download', [$type, $id])] : null,
                $r['state'] === 'draft' && $can('accounts.invoices.edit') ? ['Edit Draft', route('accounts.invoices.edit', $id)] : null, ...$more,
            ])),
            'modals' => $modals,
            'sections' => [
                'Invoice Details' => ['Invoice Number' => $r['number'], 'Invoice Date' => $r['date']->format('d M Y'), 'Due Date' => $r['due_date']->format('d M Y'), 'Type' => $r['kind'].' ('.$r['type_label'].')', 'Source' => $r['source_label'], 'Order / Service ID' => self::link(self::safeUrl($r['ref_url'], $type), $r['ref']), 'Branch' => $r['branch'], 'Salesperson / Engineer' => $r['employee'] ?: '—', 'Goods' => $invoice?->fulfilment ? Invoice::FULFILMENT[$invoice->fulfilment][0].($delivery?->delivered_at ? ', '.$delivery->delivered_at->format('d M Y, h:i A') : '') : null, 'Returned / Refunded' => $r['returned'] > 0 ? self::money($r['returned']) : null],
                'Customer Details' => ['Customer' => $r['customer'], 'Phone' => $r['phone'], 'Billing Address' => $data['billing_address'] ?? null, 'GSTIN' => $data['gstin'] ?? null, 'Notes' => $r['notes'], 'Terms' => $data['terms'] ?? null, 'Cancel Reason' => $data['cancel_reason'] ?? null],
                'Record Details' => $this->recordFacts(AccountsEntry::SALE_TABLES[$type], $id, ['Record' => $r['type_label'].' #'.$id, 'Customer ID' => $r['customer_id'], 'Employee ID' => $r['employee_code']]),
            ],
            'items' => $this->items($type, $id), 'tax' => $r['tax'], 'files' => $data['attachments'] ?? [],
            'payments' => $payments, 'history' => AccountsEntry::history($type, $id)->push(['date' => $r['date'], 'text' => 'Created from '.$r['source_label'], 'by' => $r['employee'] ?: 'System']),
        ]);
    }

    /** Link to the source record only when the person may open it. */
    private static function safeUrl(?string $url, string $type): ?string
    {
        $route = ['order' => 'order.view', 'service' => 'service-request.view-quick-service-request', 'amc' => 'amcs-request.view', 'invoice' => 'quotation.view', 'part' => 'spare-parts-requests.view'][$type] ?? null;

        return $route && PanelPermission::allowsRoute($route) ? $url : null;
    }

    /** Item rows of any invoice type. */
    public function items(string $type, int $id): Collection
    {
        $row = fn ($name, $desc, $qty, $price, $discount, $rate, $tax, $total, $unit = null, $serials = null) => compact('name', 'desc', 'qty', 'price', 'discount', 'rate', 'tax', 'total', 'unit') + ['serials' => self::serialNumbers($serials)];

        return match ($type) {
            'manual' => DB::table('invoice_items as i')->leftJoin('products as p', 'p.id', '=', 'i.product_id')->where('i.invoice_id', $id)->whereNull('i.deleted_at')->get(['i.*', 'p.product_name'])
                ->map(fn ($i) => $row($i->product_name ?: $i->item_description, $i->item_description, $i->quantity, $i->unit_price, $i->discount_amount, $i->tax_rate, $i->tax_amount, $i->line_total - $i->discount_amount + $i->tax_amount, $i->unit, $i->serial_ids)),
            'order' => DB::table('order_items')->where('order_id', $id)->whereNull('deleted_at')->get()
                ->map(fn ($i) => $row($i->product_name, $i->product_sku, $i->quantity, $i->unit_price, $i->discount_per_unit * $i->quantity, null, $i->tax_per_unit * $i->quantity, $i->line_total, null, $i->product_serial_ids ?: $i->product_serial_id)),
            'invoice' => DB::table('quotation_invoice_items')->where('quotation_invoice_id', $id)->get()
                ->map(fn ($i) => $row($i->name ?: 'Item', trim($i->brand.' '.$i->model_no), $i->quantity, $i->unit_price, $i->discount_per_unit * $i->quantity, $i->tax_rate, $i->tax_amount, $i->line_total)),
            'service' => $this->serviceItems($id, $row),
            'part' => DB::table('service_request_product_request_parts as p')->leftJoin('products as pr', 'pr.id', '=', 'p.part_id')->where('p.id', $id)->get(['p.*', 'pr.product_name'])
                ->map(fn ($p) => $row($p->product_name ?: 'Spare part', $p->quote_note, max(1, (int) $p->requested_quantity), $p->unit_price, 0, $p->tax_percent, $p->quoted_amount - $p->unit_price * max(1, (int) $p->requested_quantity), $p->quoted_amount)),
            'amc' => DB::table('amcs as a')->leftJoin('amc_plans as p', 'p.id', '=', 'a.amc_plan_id')->where('a.id', $id)->get(['a.payment_amount', 'p.plan_name'])
                ->map(fn ($a) => $row('AMC '.($a->plan_name ?: 'plan'), null, 1, $a->payment_amount, 0, null, null, $a->payment_amount)),
        };
    }

    /** Printed serial numbers for ids saved as JSON (or one id). */
    public static function serialNumbers(mixed $ids): string
    {
        $ids = array_filter((array) (is_string($ids) ? json_decode($ids, true) : $ids), 'is_numeric');

        return $ids ? DB::table('product_serials')->whereIn('id', $ids)->get(['auto_generated_serial', 'manual_serial'])->map(fn ($s) => $s->auto_generated_serial.($s->manual_serial ? " (Mfr. {$s->manual_serial})" : ''))->implode(', ') : '';
    }

    private function serviceItems(int $id, callable $row): Collection
    {
        $bill = DB::table('service_request_quotations')->find($id);
        $tax = max(0, round($bill->grand_total - ($bill->subtotal - $bill->total_discount + $bill->delivery_charge + $bill->round_off), 2));

        return collect([['Service charges', $bill->service_charge_total], ['Parts and products', $bill->product_price_total], ['Other charges', $bill->subtotal - $bill->service_charge_total - $bill->product_price_total], ['Delivery charge', $bill->delivery_charge], ['Discount', -$bill->total_discount], ['GST', $tax], ['Round off', $bill->round_off]])
            ->filter(fn ($l) => round((float) $l[1], 2) != 0)->map(fn ($l) => $row($l[0], null, 1, $l[1], 0, null, null, $l[1]))->values();
    }

    // ------------------------------------------------------------ create / draft

    private function form(array $extra)
    {
        abort_if(AccountsAccess::lockedBranch() === 0, 403, 'Your account has no branch yet. Ask the Super Admin to set it in Accounts > Branch setup.');
        $customers = DB::table('customers as c')->leftJoin('customer_address_details as a', fn ($j) => $j->on('a.customer_id', '=', 'c.id')->where('a.is_primary', 'yes')->whereNull('a.deleted_at'))
            ->leftJoin('customer_company_details as g', fn ($j) => $j->on('g.customer_id', '=', 'c.id')->whereNull('g.deleted_at'))->whereNull('c.deleted_at')->orderBy('c.first_name');

        return view('crm.accounts.module.invoice-form', $extra + [
            'customers' => $customers->get(['c.id', 'c.first_name', 'c.last_name', 'c.phone', 'a.address1', 'a.address2', 'a.city', 'a.state', 'a.pincode', 'g.gst_no'])->unique('id'),
            'products' => DB::table('products')->whereNull('deleted_at')->where('status', 'active')->orderBy('product_name')->get(['id', 'product_name', 'selling_price', 'tax', 'stock_quantity', 'product_type', 'warehouse_id']), 'warehouses' => DB::table('warehouses')->where('status', 'active')->whereNull('deleted_at')->orderByRaw("default_warehouse = 'yes' DESC")->orderBy('name')->pluck('name', 'id'),
            'branches' => AccountsAccess::isSuper() ? $this->branchOptions() : [], 'defaultBranch' => AccountsAccess::defaultBranchId(), 'kinds' => self::KINDS, 'modes' => self::MODES, 'back' => $this->back('invoices'),
        ]);
    }

    /** Free units of a product in a warehouse, for the serial number box of the invoice form. */
    public function units(Request $request)
    {
        $d = $request->validate(['product_id' => 'required|integer', 'warehouse_id' => 'required|integer']);
        $free = max(0, \App\Services\Warehouse\StockFigures::available((int) $d['product_id'], (int) $d['warehouse_id']));

        return response()->json(['available' => $free, 'units' => \App\Services\Warehouse\Serials::free((int) $d['product_id'], (int) $d['warehouse_id'])]);
    }

    public function create()
    {
        return $this->form(['invoice' => null, 'record' => null]);
    }

    public function edit(int $id)
    {
        $r = $this->find($this->ledger()->invoices(), "manual:{$id}");
        abort_if($r['state'] !== 'draft', 422, 'Only a draft can be changed.');

        return $this->form(['invoice' => Invoice::with('items')->findOrFail($id), 'record' => AccountRecord::for('manual', $id)]);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id)
    {
        $this->find($this->ledger()->invoices(), "manual:{$id}");

        return $this->save($request, $id);
    }

    private function save(Request $request, ?int $id)
    {
        $d = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id', 'billing_address' => 'nullable|string|max:500', 'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/i'], 'branch_id' => 'nullable|integer|exists:branches,id',
            'invoice_date' => 'required|date|before_or_equal:today', 'due_date' => 'required|date|after_or_equal:invoice_date', 'kind' => 'required|in:Product,Service,AMC',
            'received' => 'nullable|numeric|min:0', 'mode' => 'nullable|in:'.implode(',', array_keys(self::MODES)), 'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000', 'terms' => 'nullable|string|max:2000', 'attachments' => 'nullable|array|max:5', 'attachments.*' => 'file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120', 'save_as' => 'required|in:draft,issue',
        ] + self::itemRules('integer'), ['gstin.regex' => 'GSTIN must be 15 characters, for example 27ABCDE1234F1Z5.'], self::itemNames());
        $total = AccountsEntry::lines($d['items'])['total'];
        if ((float) ($d['received'] ?? 0) > $total) {
            return back()->withInput()->withErrors(['received' => 'The amount received is more than the invoice total ('.self::money($total).').']);
        }
        if ($d['save_as'] === 'issue' && $total <= 0) {
            return back()->withInput()->withErrors(['items' => 'The invoice total must be more than zero.']);
        }
        $d['mode'] ??= 'cash';

        $invoice = $this->once($request, function () use ($request, $d, $id) {
            $d['files'] = array_map(fn ($file) => ['name' => $file->getClientOriginalName(), 'path' => $file->store('uploads/accounts', 'public')], $request->file('attachments', []));

            return $this->entry()->saveInvoice($d, $id, AccountsAccess::branchForNew($d['branch_id'] ?? null), $d['save_as'] === 'draft');
        });

        return redirect()->route('accounts.invoices.show', ['manual', $invoice->id])->with('success', $invoice->status === 'draft' ? 'Draft saved.' : "Invoice {$invoice->invoice_number} generated.");
    }

    public static function itemRules(string $quantity): array
    {
        return [
            'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'nullable|integer|exists:products,id', 'items.*.description' => 'required|string|max:255', 'items.*.quantity' => "required|{$quantity}|min:".($quantity === 'integer' ? 1 : 0.01).'|max:999999',
            'items.*.unit' => 'nullable|string|max:20', 'items.*.serials' => 'nullable|string|max:20000', 'items.*.warehouse_id' => 'nullable|integer|exists:warehouses,id', 'items.*.unit_price' => 'required|numeric|min:0|max:99999999', 'items.*.discount' => 'nullable|numeric|min:0', 'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
        ];
    }

    public static function itemNames(): array
    {
        return ['items.*.description' => 'item description', 'items.*.quantity' => 'quantity', 'items.*.unit_price' => 'price', 'items.*.discount' => 'discount', 'items.*.tax_rate' => 'GST %', 'kind' => 'invoice type'];
    }

    // ------------------------------------------------------------ actions

    public function pay(Request $request, string $type, int $id)
    {
        $r = $this->find($this->ledger()->invoices(), "{$type}:{$id}");
        $d = $request->validate($this->paymentRules() + ['employee_id' => 'nullable|integer|exists:staff,id']);
        $key = $this->once($request, fn () => $this->entry()->receive($r, $d));

        return redirect($r['url'])->with('success', str_starts_with($key, 'cash_received') ? 'Cash recorded. It waits for cash handover in Receipts & Collections.' : 'Payment recorded.');
    }

    public function cancel(Request $request, string $type, int $id)
    {
        $r = $this->find($this->ledger()->invoices(), "{$type}:{$id}");
        $d = $request->validate(['reason' => 'required|string|max:500']);
        $this->entry()->cancelInvoice($r, $d['reason']);

        return redirect($r['url'])->with('success', 'Invoice cancelled.');
    }

    public function refund(Request $request, string $type, int $id)
    {
        $r = $this->find($this->ledger()->invoices(), "{$type}:{$id}");
        $d = $request->validate(['amount' => 'required|numeric|min:0.01|max:9999999999', 'reason' => 'required|string|max:500']);
        $this->once($request, fn () => $this->entry()->requestRefund($r, round((float) $d['amount'], 2), $d['reason']));

        return redirect($r['url'])->with('success', 'Refund sent for approval.');
    }

    public function decideRefund(Request $request, int $refund)
    {
        $r = $this->find($this->ledger()->receipts(), "account_adjustments:{$refund}");
        [$approve, $reason] = $this->decision($request);
        $this->entry()->decideAdjustment(AccountAdjustment::findOrFail($refund), $approve, $reason);

        return redirect($r['invoice_url'])->with('success', $approve ? 'Refund approved. It can now be paid.' : 'Refund rejected.');
    }

    public function payRefund(Request $request, int $refund)
    {
        $r = $this->find($this->ledger()->receipts(), "account_adjustments:{$refund}");
        $d = $request->validate(['paid_on' => 'required|date|before_or_equal:today', 'mode' => 'required|in:'.implode(',', array_keys(self::MODES)), 'reference' => 'nullable|string|max:100']);
        $this->once($request, fn () => $this->entry()->payRefund(AccountAdjustment::findOrFail($refund), $d));

        return redirect($r['invoice_url'])->with('success', 'Refund paid.');
    }

    public function download(string $type, int $id)
    {
        $r = $this->find($this->ledger()->invoices(), "{$type}:{$id}");

        return Pdf::loadView('crm.accounts.module.invoice-pdf', ['r' => $r, 'items' => $this->items($type, $id), 'data' => AccountRecord::for($type, $id)->data ?? []])
            ->download('invoice-'.preg_replace('/[^A-Za-z0-9-]+/', '-', $r['number']).'.pdf');
    }
}
