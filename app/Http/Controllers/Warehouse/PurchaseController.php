<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\AccountRecord;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockReceipt;
use App\Models\VendorPurchaseOrder;
use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsEntry;
use App\Services\Warehouse\DocNumber;
use App\Services\Warehouse\GrnService;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders and direct purchases. Neither changes stock: that happens in the GRN.
 * A direct purchase is a vendor bill, so it goes to Accounts for approval and payment.
 */
class PurchaseController extends Controller
{
    use Listing;

    public const BILL_STATUSES = ['draft' => ['Draft', 'secondary'], 'pending' => ['Bill awaiting approval', 'warning'], 'approved' => ['Bill approved', 'success'], 'rejected' => ['Bill rejected', 'danger'], 'cancelled' => ['Cancelled', 'secondary']];

    public function __construct(private GrnService $grn) {}

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $tab = in_array($request->input('tab'), ['direct', 'history'], true) ? $request->input('tab') : 'orders';
        $like = self::like($request);
        [$from, $to] = [RequestDate::get($request, 'from'), RequestDate::get($request, 'to')];
        $vendor = $request->integer('vendor_id') ?: null;
        $orders = PurchaseOrder::with(['vendor', 'items', 'receipts'])->when($vendor, fn ($q) => $q->where('vendor_id', $vendor))
            ->when($from, fn ($q) => $q->whereDate('po_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('po_date', '<=', $to))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('po_number', 'like', $like)->orWhereHas('items.product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))));
        $bills = VendorPurchaseOrder::with(['vendor', 'items', 'receipts', 'order'])->whereNull('deleted_at')->when($vendor, fn ($q) => $q->where('vendor_id', $vendor))
            ->when($from, fn ($q) => $q->whereDate('purchase_date', '>=', $from))->when($to, fn ($q) => $q->whereDate('purchase_date', '<=', $to))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('invoice_number', 'like', $like)->orWhere('po_number', 'like', $like)->orWhereHas('items.product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))));

        $filters = ['q' => ['Search', 'text', 'Number, product or SKU'], 'vendor_id' => ['Vendor', 'select', self::vendors()], 'from' => ['From', 'date'], 'to' => ['To', 'date']];
        $common = [
            'title' => 'Purchases', 'subtitle' => 'Purchases do not change stock. Stock goes up when the goods are received in a GRN.', 'export' => 'purchases-'.$tab,
            'buttons' => [['New Purchase Order', route('purchases.orders.create'), 'purchases.orders.create'], ['Add Vendor Invoice', route('purchases.direct.create'), 'purchases.direct.create']],
            'tabs' => [['Purchase Orders', route('purchases.index'), $tab === 'orders'], ['Vendor Invoices / Direct Purchases', route('purchases.index', ['tab' => 'direct']), $tab === 'direct'], ['Purchase History', route('purchases.index', ['tab' => 'history']), $tab === 'history']],
        ];
        $canReceive = PanelPermission::allowsRoute('grn.create');

        if ($tab === 'orders') {
            $status = $request->input('status');

            return $this->listing($request, $common + [
                'rows' => $orders->when(isset(PurchaseOrder::STATUSES[$status]), fn ($q) => $q->where('status', $status))->latest('id'),
                'filters' => $filters + ['status' => ['Status', 'select', array_map(fn ($s) => $s[0], PurchaseOrder::STATUSES)]],
                'columns' => [
                    'PO Number' => fn ($o) => self::link(route('purchases.orders.show', $o->id), $o->po_number), 'Vendor' => fn ($o) => $o->vendor?->displayName(), 'PO Date' => fn ($o) => self::date($o->po_date), 'Expected' => fn ($o) => self::date($o->expected_date),
                    'Ordered' => fn ($o) => (int) $o->items->sum('quantity'), 'Total' => fn ($o) => self::money($o->total_amount), 'Status' => fn ($o) => self::badge(PurchaseOrder::STATUSES, $o->status),
                ],
                'actions' => fn ($o) => [['View', route('purchases.orders.show', $o->id)], ['Print', route('purchases.orders.print', $o->id), true],
                    $canReceive && in_array($o->status, ['submitted', 'partial'], true) ? ['Receive', route('grn.create', ['po' => $o->id])] : null],
            ]);
        }
        if ($tab === 'direct') {
            $status = $request->input('status');
            $isDraft = fn ($q) => $q->select(DB::raw(1))->from('account_records')->whereColumn('record_id', 'vendor_purchase_orders.id')->where('record_type', 'bill')->where('state', 'draft');
            $bills->when(isset(self::BILL_STATUSES[$status]), fn ($q) => $status === 'draft' ? $q->whereExists($isDraft) : $q->where('po_status', $status)->when($status === 'pending', fn ($w) => $w->whereNotExists($isDraft)));

            return $this->listing($request, $common + [
                'rows' => $bills->latest('id'), 'filters' => $filters + ['status' => ['Status', 'select', array_map(fn ($s) => $s[0], self::BILL_STATUSES)]],
                'columns' => [
                    'Invoice Number' => fn ($b) => self::link(route('purchases.direct.show', $b->id), $b->invoice_number), 'Vendor' => fn ($b) => $b->vendor?->displayName(), 'Invoice Date' => fn ($b) => self::date($b->purchase_date), 'PO No.' => fn ($b) => $b->order?->po_number ?? ($b->po_number ?: '—'),
                    'Total' => fn ($b) => self::money($b->po_amount), 'Paid' => fn ($b) => self::money($b->po_amount_paid), 'Pending' => fn ($b) => self::money($b->po_amount_pending), 'Goods' => fn ($b) => $this->billGoods($b), 'Bill' => fn ($b) => self::badge(self::BILL_STATUSES, self::billState($b)),
                ],
                'actions' => fn ($b) => [['View', route('purchases.direct.show', $b->id)], ['Print', route('purchases.direct.print', $b->id), true]],
            ]);
        }

        // An invoice entered for a purchase order is the same purchase, so only the order is listed.
        $rows = $orders->where('status', '!=', 'draft')->get()->map(fn ($o) => ['date' => $o->po_date, 'kind' => 'Purchase order', 'number' => $o->po_number, 'url' => route('purchases.orders.show', $o->id), 'vendor' => $o->vendor?->displayName(), 'total' => $o->total_amount, 'grn' => $o->receipts, 'status' => self::badge(PurchaseOrder::STATUSES, $o->status)])
            ->concat($bills->get()->reject(fn ($b) => $b->purchase_order_id || self::billState($b) === 'draft')->map(fn ($b) => ['date' => \Illuminate\Support\Carbon::parse($b->purchase_date), 'kind' => 'Direct purchase', 'number' => $b->invoice_number, 'url' => route('purchases.direct.show', $b->id), 'vendor' => $b->vendor?->displayName(), 'total' => $b->po_amount, 'grn' => $b->receipts, 'status' => self::badge(self::BILL_STATUSES, $b->po_status)]))
            ->sortByDesc('date')->values();

        return $this->listing($request, $common + [
            'rows' => $rows, 'filters' => $filters,
            'columns' => ['Date' => fn ($r) => self::date($r['date']), 'Type' => fn ($r) => $r['kind'], 'Number' => fn ($r) => self::link($r['url'], $r['number']), 'Vendor' => fn ($r) => $r['vendor'], 'Total' => fn ($r) => self::money($r['total']),
                'GRN' => fn ($r) => $r['grn']->where('status', 'submitted')->pluck('receipt_number')->implode(', ') ?: '—', 'Status' => fn ($r) => $r['status']],
        ]);
    }

    private static function billState(VendorPurchaseOrder $b): string
    {
        return $b->po_status === 'pending' && AccountRecord::for('bill', $b->id)->state === 'draft' ? 'draft' : $b->po_status;
    }

    private static function address(?\App\Models\Vendor $v): ?string
    {
        return $v ? implode(', ', array_filter([$v->address1, $v->address2, $v->city, $v->state, $v->pincode])) ?: null : null;
    }

    private function billGoods(VendorPurchaseOrder $b)
    {
        $lines = $this->grn->lines($b);
        if ($lines->isEmpty()) {
            return $b->receipts->where('status', 'submitted')->isNotEmpty() ? 'Received' : '—';
        }

        return $lines->sum('accepted').' of '.$lines->sum('ordered').' received';
    }

    // ------------------------------------------------------------ purchase orders

    public function createOrder(Request $request)
    {
        return $this->form('order', null, $request);
    }

    public function editOrder(PurchaseOrder $order)
    {
        abort_if($order->status !== 'draft' && ! $this->untouched($order), 422, 'Goods are already received on this order; it can no longer be changed.');

        return $this->form('order', $order);
    }

    /** Submitted, but nothing received and no GRN draft: still safe to correct. */
    private function untouched(PurchaseOrder $order): bool
    {
        return $order->status === 'submitted' && ! $order->receipts()->exists();
    }

    public function storeOrder(Request $request)
    {
        return $this->saveOrder($request, null);
    }

    public function updateOrder(Request $request, PurchaseOrder $order)
    {
        return $this->saveOrder($request, $order);
    }

    private function lineRules(): array
    {
        return ['items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'required|integer|distinct|exists:products,id', 'items.*.quantity' => 'required|integer|min:1|max:100000', 'items.*.rate' => 'required|numeric|min:0|max:9999999', 'items.*.gst_rate' => 'nullable|numeric|min:0|max:100', 'items.*.discount' => 'nullable|numeric|min:0|max:99999999'];
    }

    private const LINE_MESSAGES = ['items.required' => 'Add at least one product.', 'items.*.product_id.required' => 'Choose a product on every row.', 'items.*.product_id.distinct' => 'Enter each product once.', 'items.*.quantity.min' => 'Quantity must be at least 1.'];

    private function saveOrder(Request $request, ?PurchaseOrder $order)
    {
        $d = $request->validate(['vendor_id' => 'required|exists:vendors,id', 'warehouse_id' => 'required|exists:warehouses,id', 'payment_terms' => 'nullable|string|max:255', 'po_date' => 'required|date', 'expected_date' => 'nullable|date|after_or_equal:po_date', 'remarks' => 'nullable|string|max:1000', 'save_as' => 'required|in:draft,submit'] + $this->lineRules(), self::LINE_MESSAGES);

        return $this->step(function () use ($d, $order) {
            return DB::transaction(function () use ($d, $order) {
                if ($order) {
                    $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
                    if ($order->status !== 'draft' && ! $this->untouched($order)) {
                        throw ValidationException::withMessages(['items' => 'This order can no longer be changed.']);
                    }
                }
                $sum = AccountsEntry::lines(array_map(fn ($i) => ['product_id' => $i['product_id'], 'description' => '', 'quantity' => $i['quantity'], 'unit_price' => $i['rate'], 'discount' => $i['discount'] ?? 0, 'tax_rate' => $i['gst_rate'] ?? 0], $d['items']));
                $submit = $d['save_as'] === 'submit' || $order?->status === 'submitted';
                $order ??= new PurchaseOrder(['po_number' => DocNumber::next('purchase_orders', 'po_number', 'PO'), 'created_by' => auth('staff_web')->id()]);
                $order->fill(['vendor_id' => $d['vendor_id'], 'warehouse_id' => $d['warehouse_id'], 'payment_terms' => $d['payment_terms'] ?? null, 'discount_amount' => $sum['discount'], 'po_date' => $d['po_date'], 'expected_date' => $d['expected_date'] ?? null, 'remarks' => $d['remarks'] ?? null,
                    'subtotal' => $sum['subtotal'], 'tax_amount' => $sum['tax'], 'total_amount' => $sum['total'], 'status' => $submit ? 'submitted' : 'draft', 'submitted_at' => $submit ? ($order->submitted_at ?? now()) : null])->save();
                $order->items()->delete();
                foreach ($sum['rows'] as $r) {
                    $order->items()->create(['product_id' => $r['product_id'], 'quantity' => $r['quantity'], 'rate' => $r['unit_price'], 'discount_amount' => $r['discount'], 'gst_rate' => $r['tax_rate'], 'tax_amount' => $r['tax'], 'line_total' => $r['total']]);
                }

                return $order;
            });
        }, fn ($o) => $o->status === 'draft' ? "{$o->po_number} saved as draft." : "{$o->po_number} submitted. Receive the goods with a GRN when they arrive.", fn ($o) => route('purchases.orders.show', $o->id));
    }

    public function showOrder(PurchaseOrder $order)
    {
        $order->load(['items.product', 'vendor', 'warehouse', 'creator', 'receipts', 'bills']);
        $lines = $this->grn->lines($order);
        $open = in_array($order->status, ['submitted', 'partial'], true);
        $may = fn ($r) => PanelPermission::allowsRoute($r);
        $forms = [];
        if ($order->status === 'draft' && $may('purchases.orders.submit')) {
            $forms[] = ['title' => 'Submit order', 'action' => route('purchases.orders.submit', $order->id), 'fields' => [], 'submit' => 'Submit', 'text' => 'After submitting, goods can be received against this order.'];
        }
        if (in_array($order->status, ['draft', 'submitted', 'partial'], true) && $may('purchases.orders.cancel')) {
            $forms[] = ['title' => $order->status === 'partial' ? 'Close short' : 'Cancel order', 'action' => route('purchases.orders.cancel', $order->id), 'fields' => ['reason' => ['label' => 'Reason', 'required' => true, 'maxlength' => 500]], 'submit' => $order->status === 'partial' ? 'Close order' : 'Cancel order', 'color' => 'outline-danger',
                'text' => $order->status === 'partial' ? 'The rest of the goods will not come. What was received stays in stock.' : null];
        }

        return view('warehouse.module.show', [
            'heading' => $order->po_number, 'status' => self::badge(PurchaseOrder::STATUSES, $order->status), 'back' => route('purchases.index'),
            'links' => [$open && $may('grn.create') ? ['Receive Goods (GRN)', route('grn.create', ['po' => $order->id])] : null, in_array($order->status, ['submitted', 'partial', 'received'], true) && $may('purchases.direct.create') ? ['Add Vendor Invoice', route('purchases.direct.create', ['po' => $order->id])] : null, ($order->status === 'draft' || $this->untouched($order)) && $may('purchases.orders.edit') ? ['Edit', route('purchases.orders.edit', $order->id)] : null, ['Print', route('purchases.orders.print', $order->id), true]],
            'facts' => ['Vendor' => $order->vendor?->displayName(), 'Vendor GSTIN' => $order->vendor?->gst_no, 'Vendor Address' => self::address($order->vendor), 'PO Date' => self::date($order->po_date), 'Expected Delivery' => self::date($order->expected_date), 'Receiving Warehouse' => $order->warehouse?->name, 'Payment Terms' => $order->payment_terms, 'Created by' => self::person($order->creator),
                'Subtotal' => self::money($order->subtotal), 'Discount' => (float) $order->discount_amount ? self::money($order->discount_amount) : null, 'GST' => self::money($order->tax_amount), 'Total Amount' => self::money($order->total_amount), 'Remarks' => $order->remarks, 'Reason' => $order->close_reason],
            'tables' => [
                ['Products', ['Product', 'SKU', 'Model', 'Ordered', 'Received', 'Pending', 'Rate', 'Discount', 'GST %', 'Total'], $order->items->map(fn ($i) => [$i->product?->product_name, $i->product?->sku, $i->product?->model_no ?: '—', $i->quantity, $lines[$i->product_id]['accepted'], $lines[$i->product_id]['pending'], self::money($i->rate), self::money($i->discount_amount), (float) $i->gst_rate, self::money($i->line_total)])],
                ['Vendor invoices', ['Invoice', 'Date', 'Total', 'Status'], $order->bills->whereNull('deleted_at')->map(fn ($b) => [self::link(route('purchases.direct.show', $b->id), $b->invoice_number), self::date($b->purchase_date), self::money($b->po_amount), self::badge(self::BILL_STATUSES, $b->po_status)])],
                ['Goods receipts', ['GRN', 'Date', 'Status'], $order->receipts->map(fn ($r) => [self::link(route('grn.show', $r->id), $r->receipt_number), self::date($r->received_at), ucfirst($r->status)])],
            ],
            'forms' => $forms,
        ]);
    }

    public function submitOrder(PurchaseOrder $order)
    {
        return $this->step(function () use ($order) {
            if (! PurchaseOrder::whereKey($order->id)->where('status', 'draft')->update(['status' => 'submitted', 'submitted_at' => now()])) {
                throw ValidationException::withMessages(['status' => 'Only a draft can be submitted.']);
            }
        }, "{$order->po_number} submitted.");
    }

    public function cancelOrder(Request $request, PurchaseOrder $order)
    {
        $d = $request->validate(['reason' => 'required|string|max:500']);

        return $this->step(fn () => DB::transaction(function () use ($order, $d) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, ['draft', 'submitted', 'partial'], true)) {
                throw ValidationException::withMessages(['reason' => 'This order is already '.strtolower(PurchaseOrder::STATUSES[$order->status][0]).'.']);
            }
            if ($order->receipts()->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['reason' => 'A GRN draft is open on this order. Submit or delete it first.']);
            }
            $order->update(['status' => $order->status === 'partial' ? 'closed' : 'cancelled', 'close_reason' => $d['reason']]);
        }), 'Order closed.');
    }

    public function printOrder(PurchaseOrder $order)
    {
        $order->load(['items.product', 'vendor', 'warehouse']);

        return view('warehouse.module.print', [
            'title' => 'Purchase Order', 'number' => $order->po_number,
            'facts' => ['Vendor' => $order->vendor?->displayName(), 'Vendor GSTIN' => $order->vendor?->gst_no, 'Vendor address' => self::address($order->vendor), 'Vendor phone' => $order->vendor?->phone, 'Payment terms' => $order->payment_terms, 'PO Date' => self::date($order->po_date), 'Expected Delivery' => self::date($order->expected_date), 'Status' => PurchaseOrder::STATUSES[$order->status][0], 'Deliver to' => $order->warehouse ? $order->warehouse->name.', '.$order->warehouse->address1.', '.$order->warehouse->city : null, 'Remarks' => $order->remarks],
            'heads' => ['#', 'Product', 'SKU', 'Model', 'HSN', 'Qty', 'Rate', 'Discount', 'GST %', 'GST', 'Total'],
            'rows' => $order->items->values()->map(fn ($i, $n) => [$n + 1, $i->product?->product_name, $i->product?->sku, $i->product?->model_no, $i->product?->hsn_code, $i->quantity.' '.$i->product?->unit, self::money($i->rate), self::money($i->discount_amount), (float) $i->gst_rate, self::money($i->tax_amount), self::money($i->line_total)]),
            'totals' => ['Subtotal' => self::money($order->subtotal), 'Discount' => self::money($order->discount_amount), 'GST' => self::money($order->tax_amount), 'Total' => self::money($order->total_amount)],
        ]);
    }

    // ------------------------------------------------------------ direct purchases

    public function createDirect(Request $request)
    {
        return $this->form('direct', null, $request);
    }

    public function editDirect(VendorPurchaseOrder $bill)
    {
        abort_unless($this->billEditable($bill), 422, 'This purchase can no longer be changed: goods are received, money is paid, or Accounts has decided on the bill.');

        return $this->form('direct', $bill);
    }

    private function billEditable(VendorPurchaseOrder $bill): bool
    {
        return $bill->po_status === 'pending' && (float) $bill->po_amount_paid <= 0 && $bill->items()->exists() && ! $bill->items()->whereNull('product_id')->exists() && ! $bill->receipts()->exists();
    }

    public function storeDirect(Request $request)
    {
        return $this->saveDirect($request, null);
    }

    public function updateDirect(Request $request, VendorPurchaseOrder $bill)
    {
        return $this->saveDirect($request, $bill);
    }

    private function saveDirect(Request $request, ?VendorPurchaseOrder $bill)
    {
        $d = $request->validate([
            'vendor_id' => 'required|exists:vendors,id', 'purchase_date' => 'required|date|before_or_equal:today', 'due_date' => 'nullable|date|after_or_equal:purchase_date', 'remarks' => 'nullable|string|max:1000', 'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'purchase_order_id' => ['nullable', 'integer', Rule::exists('purchase_orders', 'id')->where('vendor_id', $request->input('vendor_id'))->whereIn('status', ['submitted', 'partial', 'received', 'closed'])], 'warehouse_id' => 'required|exists:warehouses,id', 'save_as' => 'nullable|in:draft,submit',
            'advance' => 'nullable|numeric|min:0', 'mode' => 'nullable|required_with:advance|in:'.implode(',', array_keys(\App\Services\Accounts\AccountsLedger::MODES)), 'reference' => 'nullable|string|max:100',
            'invoice_number' => ['required', 'string', 'max:100', Rule::unique('vendor_purchase_orders', 'invoice_number')->where(fn ($q) => $q->where('vendor_id', $request->input('vendor_id'))->whereNotIn('po_status', ['rejected', 'cancelled'])->whereNull('deleted_at'))->ignore($bill?->id)],
        ] + $this->lineRules(), self::LINE_MESSAGES + ['invoice_number.unique' => 'This invoice is already entered for this vendor.', 'purchase_order_id.exists' => 'Choose a submitted purchase order of this vendor.']);
        $draft = ($d['save_as'] ?? '') === 'draft';
        $order = empty($d['purchase_order_id']) ? null : PurchaseOrder::with('items')->find($d['purchase_order_id']);
        if ($order && ! $draft) {
            $extra = array_diff(array_column($d['items'], 'product_id'), $order->items->pluck('product_id')->all());
            if ($extra) {
                return back()->withInput()->withErrors(['items' => Product::whereKey(reset($extra))->value('product_name')." is not on {$order->po_number}. Remove it, or save the invoice without a purchase order."]);
            }
        }

        return $this->step(fn () => DB::transaction(function () use ($request, $d, $bill, $order, $draft) {
            if ($bill) {
                $bill = VendorPurchaseOrder::whereKey($bill->id)->lockForUpdate()->firstOrFail();
                if (! $this->billEditable($bill)) {
                    throw ValidationException::withMessages(['items' => 'This purchase can no longer be changed.']);
                }
                AccountRecord::put('bill', $bill->id, ['state' => 'draft']); // reopened for this correction; saveBill submits it again
            }
            $names = Product::whereIn('id', array_column($d['items'], 'product_id'))->pluck('product_name', 'id');
            $saved = app(AccountsEntry::class)->saveBill([
                'vendor_id' => $d['vendor_id'], 'invoice_number' => $d['invoice_number'], 'purchase_order_id' => $order?->id, 'warehouse_id' => $d['warehouse_id'],
                // The number column is unique, so only the first invoice of an order carries it; the link is purchase_order_id.
                'po_number' => $order ? (VendorPurchaseOrder::where('po_number', $order->po_number)->whereKeyNot($bill?->id ?? 0)->exists() ? null : $order->po_number) : ($bill?->purchase_order_id ? null : $bill?->po_number),
                'advance' => $d['advance'] ?? null, 'mode' => $d['mode'] ?? null, 'reference' => $d['reference'] ?? null, 'purchase_date' => $d['purchase_date'], 'due_date' => $d['due_date'] ?? $d['purchase_date'],
                'gstin' => $bill?->vendor_gstin ?? \App\Models\Vendor::whereKey($d['vendor_id'])->value('gst_no'), 'file' => $request->file('attachment')?->store('uploads/vendor-purchase-bills', 'public'),
                'items' => array_map(fn ($i) => ['product_id' => $i['product_id'], 'description' => $names[$i['product_id']], 'quantity' => $i['quantity'], 'unit_price' => $i['rate'], 'discount' => $i['discount'] ?? 0, 'tax_rate' => $i['gst_rate'] ?? 0], $d['items']),
            ], $bill?->id, $bill ? AccountRecord::for('bill', $bill->id)->branch_id : (AccountsAccess::lockedBranch() ?: AccountsAccess::defaultBranchId()), $draft);
            $saved->update(['remarks' => $d['remarks'] ?? null]);

            return $saved;
        }), $draft ? 'Invoice saved as draft.' : 'Invoice saved. Receive the goods with a GRN; Accounts approves and pays the bill.', fn ($b) => route('purchases.direct.show', $b->id));
    }

    public function showDirect(VendorPurchaseOrder $bill)
    {
        $bill->load(['items.product', 'vendor', 'receipts.items', 'order.items', 'warehouse']);
        $record = AccountRecord::for('bill', $bill->id);
        $onOrder = $bill->order?->items->pluck('quantity', 'product_id');
        $lines = $this->grn->lines($bill);
        $why = $this->grn->blocker($bill);

        return view('warehouse.module.show', [
            'heading' => 'Vendor Invoice '.$bill->invoice_number, 'status' => self::badge(self::BILL_STATUSES, self::billState($bill)), 'back' => route('purchases.index', ['tab' => 'direct']), 'notice' => $why,
            'links' => [! $why && PanelPermission::allowsRoute('grn.create') ? ['Receive Goods (GRN)', route('grn.create', ['bill' => $bill->id])] : null,
                PanelPermission::allowsRoute('purchases.direct.edit') ? ($this->billEditable($bill) ? ['Edit', route('purchases.direct.edit', $bill->id)] : ($bill->items->isEmpty() ? ['Edit', route('vendor.edit', $bill->id)] : null)) : null, ['Print', route('purchases.direct.print', $bill->id), true]],
            'facts' => ['Vendor' => $bill->vendor?->displayName(), 'Invoice Number' => $bill->invoice_number, 'Invoice Date' => self::date($bill->purchase_date), 'PO Number' => $bill->order ? self::link(route('purchases.orders.show', $bill->order->id), $bill->order->po_number) : $bill->po_number, 'Receiving Warehouse' => $bill->warehouse?->name, 'Payment Due' => self::date($bill->po_amount_due_date), 'Taxable' => $bill->taxable_amount !== null ? self::money($bill->taxable_amount) : null, 'GST' => $bill->tax_amount !== null ? self::money($bill->tax_amount) : null,
                'Total Amount' => self::money($bill->po_amount), 'Paid' => self::money($bill->po_amount_paid), 'Pending' => self::money($bill->po_amount_pending), 'Paid when entered' => ! empty($record->data['advance']) && $bill->po_status === 'pending' ? self::money($record->data['advance']).' (counted when Accounts approves the bill)' : null, 'Remarks' => $bill->remarks],
            'files' => $bill->invoice_pdf ? [['Invoice', self::fileUrl($bill->invoice_pdf)]] : [],
            'tables' => [
                ['Products', ['Product', 'SKU', 'Ordered', 'Billed', 'Received', 'Pending', 'Rate', 'Discount', 'GST %', 'Total'], $bill->items->map(fn ($i) => [$i->product?->product_name ?? $i->description, $i->product?->sku ?? '—', $onOrder[$i->product_id] ?? '—', (float) $i->quantity, $lines[$i->product_id]['accepted'] ?? '—', $lines[$i->product_id]['pending'] ?? '—', self::money($i->unit_price), self::money($i->discount_amount), (float) $i->tax_rate, self::money($i->line_total)])],
                ['Goods receipts', ['GRN', 'Date', 'Accepted', 'Damaged', 'Status'], $bill->receipts->map(fn ($r) => [self::link(route('grn.show', $r->id), $r->receipt_number), self::date($r->received_at), $r->items->sum('quantity'), $r->items->sum('damaged_quantity'), ucfirst($r->status)])],
            ],
        ]);
    }

    public function printDirect(VendorPurchaseOrder $bill)
    {
        $bill->load(['items.product', 'vendor']);

        return view('warehouse.module.print', [
            'title' => 'Vendor Invoice', 'number' => $bill->invoice_number,
            'facts' => ['Vendor' => $bill->vendor?->displayName(), 'Vendor GSTIN' => $bill->vendor_gstin ?: $bill->vendor?->gst_no, 'Vendor phone' => $bill->vendor?->phone, 'Invoice Date' => self::date($bill->purchase_date), 'PO Number' => $bill->po_number, 'Remarks' => $bill->remarks],
            'heads' => ['#', 'Product', 'SKU', 'Qty', 'Rate', 'GST %', 'GST', 'Total'],
            'rows' => $bill->items->values()->map(fn ($i, $n) => [$n + 1, $i->product?->product_name ?? $i->description, $i->product?->sku, (float) $i->quantity, self::money($i->unit_price), (float) $i->tax_rate, self::money($i->tax_amount), self::money($i->line_total)]),
            'totals' => array_filter(['Taxable' => $bill->taxable_amount !== null ? self::money($bill->taxable_amount) : null, 'GST' => $bill->tax_amount !== null ? self::money($bill->tax_amount) : null, 'Total' => self::money($bill->po_amount)]),
        ]);
    }

    /** Older bills were saved in public/, newer ones on the public disk. */
    public static function fileUrl(string $path): string
    {
        return is_file(public_path($path)) ? asset($path) : asset('storage/'.$path);
    }

    private function form(string $kind, PurchaseOrder|VendorPurchaseOrder|null $record, ?Request $request = null)
    {
        $lines = $record ? $record->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => (int) $i->quantity, 'rate' => $i->rate ?? $i->unit_price, 'gst_rate' => (float) ($i->gst_rate ?? $i->tax_rate), 'discount' => (float) $i->discount_amount])->all() : [[]];
        $start = [];
        if ($product = $request?->integer('product_id') ? Product::whereNull('deleted_at')->find($request->integer('product_id')) : null) {
            // "Create Purchase Order" on the low stock list.
            $lines = [['product_id' => $product->id, 'quantity' => max(1, $request->integer('quantity')), 'rate' => (float) $product->cost_price, 'gst_rate' => (float) $product->tax]];
            $start = ['vendor_id' => $product->vendor_id, 'warehouse_id' => $request->integer('warehouse_id') ?: null];
        }
        // A vendor or product switched off after the order was made must stay selectable on it.
        $vendors = self::vendors() + ($record?->vendor ? [$record->vendor_id => $record->vendor->displayName()] : []);
        $orders = $kind === 'direct' ? PurchaseOrder::with(['items', 'bills.items'])->whereIn('status', ['submitted', 'partial', 'received'])->when($record?->purchase_order_id, fn ($q, $id) => $q->orWhere('id', $id))->latest('id')->limit(500)->get()->map(function ($o) use ($record) {
            $billed = $o->bills->whereNull('deleted_at')->whereNotIn('po_status', ['rejected', 'cancelled'])->where('id', '!=', $record?->id)->flatMap->items->groupBy('product_id')->map->sum('quantity');

            return ['id' => $o->id, 'number' => $o->po_number, 'vendor' => $o->vendor_id, 'warehouse' => $o->warehouse_id, 'items' => $o->items->map(function ($i) use ($billed) {
                $left = max(0, $i->quantity - (int) ($billed[$i->product_id] ?? 0));

                return ['product_id' => $i->product_id, 'ordered' => $i->quantity, 'quantity' => $left, 'rate' => (float) $i->rate, 'gst_rate' => (float) $i->gst_rate, 'discount' => round((float) $i->discount_amount * $left / max(1, $i->quantity), 2)];
            })->values()];
        })->values() : collect();
        $advance = $kind === 'direct' && $record ? AccountRecord::for('bill', $record->id)->data ?? [] : [];

        return view('warehouse.purchases.form', [
            'kind' => $kind, 'record' => $record, 'start' => $start, 'orders' => $orders, 'order' => $request?->integer('po') ?: null, 'advance' => $advance, 'vendors' => $vendors, 'warehouses' => self::warehouses(), 'lines' => array_values(old('items', $lines)),
            'vendorFacts' => \App\Models\Vendor::whereIn('id', array_keys($vendors))->get()->mapWithKeys(fn ($v) => [$v->id => ['gst' => $v->gst_no, 'address' => self::address($v)]]),
            'products' => Product::whereNull('deleted_at')->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', array_filter(array_column($lines, 'product_id'))))->orderBy('product_name')->get(['id', 'product_name', 'sku', 'model_no', 'cost_price', 'tax', 'unit'])
                ->map(fn ($p) => ['id' => $p->id, 'label' => "{$p->product_name} ({$p->sku})", 'sku' => $p->sku, 'model' => $p->model_no, 'rate' => (float) $p->cost_price, 'gst' => (float) $p->tax])->values(),
        ]);
    }
}
