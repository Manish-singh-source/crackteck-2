<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\PurchaseOrder;
use App\Models\StockReceipt;
use App\Models\VendorPurchaseOrder;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Services\BranchStockService;
use App\Services\Warehouse\GrnService;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Goods Receipt Notes. */
class GrnController extends Controller
{
    use Listing;

    public const STATUSES = ['draft' => ['Draft', 'warning'], 'submitted' => ['Submitted', 'success']];

    public function __construct(private GrnService $grn) {}

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $pending = $request->input('tab') === 'pending';
        $common = [
            'title' => 'Goods Receipt (GRN)', 'subtitle' => 'Accepted units are added to warehouse stock when the GRN is submitted. Damaged units go to Damaged Stock.', 'buttons' => [['Create GRN', route('grn.create'), 'grn.create']],
            'tabs' => [['Goods Receipts', route('grn.index'), ! $pending], ['Waiting for goods', route('grn.index', ['tab' => 'pending']), $pending]],
        ];
        if ($pending) {
            return $this->listing($request, $common + ['rows' => self::pending()] + $this->pendingColumns());
        }
        $like = self::like($request);
        $status = $request->input('status');

        return $this->listing($request, $common + [
            'export' => 'goods-receipts',
            'rows' => StockReceipt::with(['order', 'purchaseOrder', 'vendor', 'warehouse', 'items', 'receiver'])
                ->when(isset(self::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('vendor_id'), fn ($q, $v) => $q->where('vendor_id', $v))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))
                ->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('received_at', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('received_at', '<=', $d))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('receipt_number', 'like', $like)->orWhere('challan_number', 'like', $like)->orWhereHas('order', fn ($o) => $o->where('po_number', 'like', $like))->orWhereHas('purchaseOrder', fn ($o) => $o->where('invoice_number', 'like', $like))->orWhereHas('items.product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))))
                ->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'GRN, PO, invoice or product'], 'vendor_id' => ['Vendor', 'select', self::vendors()], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'status' => ['Status', 'select', ['draft' => 'Draft', 'submitted' => 'Submitted']], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => [
                'GRN Number' => fn ($r) => self::link(route('grn.show', $r->id), $r->receipt_number), 'PO / Invoice' => fn ($r) => $r->reference(), 'Vendor' => fn ($r) => $r->vendor?->displayName() ?? '—', 'Received Date' => fn ($r) => self::date($r->received_at), 'Warehouse' => fn ($r) => $r->warehouse?->name ?? '—',
                'Received' => fn ($r) => (int) $r->items->sum('received_quantity'), 'Accepted' => fn ($r) => (int) $r->items->sum('quantity'), 'Damaged' => fn ($r) => (int) $r->items->sum('damaged_quantity'), 'Status' => fn ($r) => self::badge(self::STATUSES, $r->status),
            ],
            'actions' => fn ($r) => [['View', route('grn.show', $r->id)], $r->status === 'draft' && PanelPermission::allowsRoute('grn.edit') ? ['Continue', route('grn.edit', $r->id)] : null, ['Print', route('grn.print', $r->id), true]],
        ]);
    }

    /** Purchases with goods still to come. */
    public static function pending(): Collection
    {
        $grn = app(GrnService::class);
        $row = function ($s, bool $po) use ($grn) {
            $lines = $grn->lines($s);

            return ['key' => $po ? ['po' => $s->id] : ['bill' => $s->id], 'number' => $po ? $s->po_number : $s->invoice_number, 'type' => $po ? 'Purchase order' : ($s->purchase_order_id ? 'Vendor invoice for '.$s->order?->po_number : 'Vendor invoice'), 'vendor' => $s->vendor?->displayName(),
                'date' => $po ? $s->po_date : $s->purchase_date, 'expected' => $po ? $s->expected_date : null, 'ordered' => $lines->sum('ordered'), 'pending' => $lines->sum('pending')];
        };
        // An order whose vendor invoice is entered is received against that invoice; the order row shows only what is not billed yet.
        $bills = VendorPurchaseOrder::with(['vendor', 'order'])->whereNull('deleted_at')->whereNotIn('po_status', ['rejected', 'cancelled'])->whereHas('items', fn ($q) => $q->whereNotNull('product_id'))->get()->filter(fn ($b) => ! $grn->blocker($b))->map(fn ($b) => $row($b, false) + ['order' => $b->purchase_order_id])->where('pending', '>', 0);
        $billed = $bills->whereNotNull('order')->groupBy('order')->map->sum('pending');

        return PurchaseOrder::with('vendor')->whereIn('status', ['submitted', 'partial'])->orderBy('expected_date')->get()->map(function ($o) use ($row, $billed) {
            $line = $row($o, true);
            $line['pending'] -= $billed[$o->id] ?? 0;

            return $line;
        })
            ->concat($bills)
            ->where('pending', '>', 0)->values();
    }

    private function pendingColumns(): array
    {
        return [
            'columns' => ['Reference' => fn ($r) => $r['number'], 'Type' => fn ($r) => $r['type'], 'Vendor' => fn ($r) => $r['vendor'], 'Date' => fn ($r) => self::date($r['date']), 'Expected' => fn ($r) => self::date($r['expected']), 'Ordered' => fn ($r) => $r['ordered'], 'Still to receive' => fn ($r) => $r['pending']],
            'actions' => fn ($r) => [PanelPermission::allowsRoute('grn.create') ? ['Receive goods', route('grn.create', $r['key'])] : null],
        ];
    }

    public function create(Request $request)
    {
        $source = $request->integer('po') ? PurchaseOrder::findOrFail($request->integer('po')) : ($request->integer('bill') ? VendorPurchaseOrder::findOrFail($request->integer('bill')) : null);
        if (! $source) {
            return $this->listing($request, ['title' => 'Create GRN', 'subtitle' => 'Choose the purchase the goods came for.', 'rows' => self::pending(), 'note' => 'A purchase is not listed? Add the vendor invoice or purchase order first.',
                'buttons' => [['Add Vendor Invoice', route('purchases.direct.create'), 'purchases.direct.create']]] + $this->pendingColumns());
        }
        if ($why = $this->grn->blocker($source)) {
            return redirect()->route('grn.index')->with('error', $why);
        }

        return $this->form($source, null);
    }

    public function edit(StockReceipt $receipt)
    {
        abort_if($receipt->status !== 'draft', 422, 'This GRN is submitted and can no longer be changed.');

        return $this->form($receipt->purchaseOrder ?? $receipt->order, $receipt->load('items'));
    }

    private function form(PurchaseOrder|VendorPurchaseOrder $source, ?StockReceipt $receipt)
    {
        $lines = $this->grn->lines($source);
        $saved = $receipt?->items->keyBy('product_id') ?? collect();
        $products = Product::when($lines->isNotEmpty(), fn ($q) => $q->whereIn('id', $lines->keys()), fn ($q) => $q->whereNull('deleted_at')->where('status', 'active'))->orderBy('product_name')->get();

        return view('warehouse.grn.form', [
            'source' => $source, 'receipt' => $receipt, 'isPo' => $source instanceof PurchaseOrder, 'lines' => $lines->where('pending', '>', 0), 'saved' => $saved, 'products' => $products->keyBy('id'),
            'warehouses' => self::warehouses(), 'defaultWarehouse' => $receipt?->warehouse_id ?? $source->warehouse_id ?? BranchStockService::defaultWarehouseId(),
            'racks' => WarehouseRack::active()->orderBy('rack_name')->get(), 'poNumber' => $source instanceof PurchaseOrder ? $source->po_number : ($source->order?->po_number ?? $source->po_number), 'me' => self::person(auth('staff_web')->user()), 'names' => Warehouse::pluck('name', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $source = $request->integer('po') ? PurchaseOrder::findOrFail($request->integer('po')) : VendorPurchaseOrder::findOrFail($request->integer('bill'));

        return $this->save($request, $source, null);
    }

    public function update(Request $request, StockReceipt $receipt)
    {
        return $this->save($request, $receipt->purchaseOrder ?? $receipt->order, $receipt);
    }

    private function save(Request $request, PurchaseOrder|VendorPurchaseOrder $source, ?StockReceipt $receipt)
    {
        $d = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id', 'received_date' => 'required|date|before_or_equal:today', 'challan_number' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:1000', 'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', 'save_as' => 'required|in:draft,submit',
            'items' => 'required|array|min:1|max:200', 'items.*.product_id' => 'nullable|integer|exists:products,id', 'items.*.received_quantity' => 'nullable|integer|min:0|max:10000', 'items.*.quantity' => 'nullable|integer|min:0|max:10000', 'items.*.damaged_quantity' => 'nullable|integer|min:0|max:10000',
            'items.*.unit_cost' => 'nullable|numeric|min:0|max:9999999', 'items.*.warehouse_rack_id' => 'nullable|exists:warehouse_racks,id', 'items.*.serials' => 'nullable|string|max:100000', 'items.*.damaged_serials' => 'nullable|string|max:20000', 'items.*.auto_serials' => 'nullable|boolean', 'items.*.damage_reason' => 'nullable|string|max:500',
        ], ['received_date.before_or_equal' => 'The received date cannot be in the future.']);
        $d['items'] = array_filter($d['items'], fn ($i) => ! empty($i['product_id']));
        $submit = $d['save_as'] === 'submit';

        return $this->step(function () use ($request, $d, $source, $receipt, $submit) {
            $d['attachment'] = $request->file('attachment')?->store('uploads/grn', 'public');

            return $this->grn->save($source, $d, $receipt, $submit);
        }, fn ($r) => $submit ? "{$r->receipt_number} submitted. Stock is updated." : "{$r->receipt_number} saved as draft. Stock is not changed yet.", fn ($r) => route('grn.show', $r->id));
    }

    public function destroy(StockReceipt $receipt)
    {
        $deleted = StockReceipt::whereKey($receipt->id)->where('status', 'draft')->delete();

        return redirect()->route('grn.index')->with($deleted ? 'success' : 'error', $deleted ? "Draft {$receipt->receipt_number} deleted." : 'A submitted GRN cannot be deleted.');
    }

    public function show(StockReceipt $receipt)
    {
        $receipt->load(['items.product', 'items.rack', 'order', 'purchaseOrder', 'vendor', 'warehouse', 'receiver']);
        $draft = $receipt->status === 'draft';
        $units = $this->units($receipt);

        return view('warehouse.module.show', [
            'heading' => $receipt->receipt_number, 'status' => self::badge(self::STATUSES, $receipt->status), 'back' => route('grn.index'), 'notice' => $draft ? 'This is a draft. Stock is not changed until it is submitted.' : null,
            'links' => [$draft && PanelPermission::allowsRoute('grn.edit') ? ['Continue / Submit', route('grn.edit', $receipt->id)] : null, $units->isNotEmpty() && PanelPermission::allowsRoute('barcode.labels') ? ['Print Barcode Labels', route('barcode.labels', ['receipt' => $receipt->id]), true] : null, ['Print GRN', route('grn.print', $receipt->id), true]],
            'facts' => ['Vendor Invoice' => $receipt->purchaseOrder ? self::link(route('purchases.direct.show', $receipt->vendor_purchase_order_id), $receipt->purchaseOrder->invoice_number) : null, 'PO Number' => $receipt->order ? self::link(route('purchases.orders.show', $receipt->purchase_order_id), $receipt->order->po_number) : null, 'Vendor' => $receipt->vendor?->displayName(), 'Challan Number' => $receipt->challan_number, 'Received Date' => self::date($receipt->received_at), 'Warehouse' => $receipt->warehouse?->name, 'Received by' => self::person($receipt->receiver), 'Remarks' => $receipt->notes],
            'files' => $receipt->attachment ? [['Delivery challan / invoice', asset('storage/'.$receipt->attachment)]] : [],
            'tables' => [['Products received', ['Product', 'Billed / Ordered', 'Received', 'Accepted', 'Damaged / Rejected', 'Short', 'Rack'], $receipt->items->map(fn ($i) => [
                "{$i->product?->product_name} ({$i->product?->sku})", $i->ordered_quantity ?? '—', $i->received_quantity, $i->quantity, $i->damaged_quantity ? $i->damaged_quantity.($i->damage_reason ? " ({$i->damage_reason})" : '') : 0, $i->short_quantity, $i->rack?->label() ?? '—',
            ])], ['Serial numbers', ['Product', 'SRB Serial', 'Manufacturer Serial', 'Condition', 'Rack'], $draft ? $receipt->items->flatMap(fn ($i) => collect($i->serials)->map(fn ($c) => [$i->product?->product_name, 'Given on submit', $c, 'Good', $i->rack?->label() ?? '—'])) : $units->map(fn ($s) => [$s->product?->product_name, self::link(route('serials.show', $s->id), $s->final_serial), $s->manual_serial ?? '—', self::badge(ProductSerial::STATUSES, $s->status), $s->rack?->label() ?? '—'])]],
            'forms' => $draft && PanelPermission::allowsRoute('grn.destroy') ? [['title' => 'Delete draft', 'action' => route('grn.destroy', $receipt->id), 'fields' => [], 'submit' => 'Delete draft', 'color' => 'outline-danger']] : [],
        ]);
    }

    /** Units created by this GRN. */
    private function units(StockReceipt $receipt): Collection
    {
        return ProductSerial::with(['product', 'rack'])->where('stock_receipt_id', $receipt->id)->orderBy('id')->get();
    }

    public function print(StockReceipt $receipt)
    {
        $receipt->load(['items.product', 'items.rack', 'order', 'purchaseOrder', 'vendor', 'warehouse', 'receiver']);

        $units = $this->units($receipt);

        return view('warehouse.module.print', [
            'title' => 'Goods Receipt Note', 'number' => $receipt->receipt_number.($receipt->status === 'draft' ? ' (DRAFT)' : ''), 'sign' => ['Received by', 'Checked by'],
            'facts' => ['PO / Invoice' => $receipt->reference(), 'Vendor' => $receipt->vendor?->displayName(), 'Challan Number' => $receipt->challan_number, 'Received Date' => self::date($receipt->received_at), 'Warehouse' => $receipt->warehouse?->name, 'Received by' => self::person($receipt->receiver), 'Remarks' => $receipt->notes],
            'heads' => ['#', 'Product', 'SKU', 'Ordered', 'Received', 'Accepted', 'Damaged', 'Short', 'Rack', 'SRB serial (manufacturer serial)'],
            'rows' => $receipt->items->values()->map(fn ($i, $n) => [$n + 1, $i->product?->product_name, $i->product?->sku, $i->ordered_quantity ?? '—', $i->received_quantity, $i->quantity, $i->damaged_quantity, $i->short_quantity, $i->rack?->label() ?? '—', $receipt->status === 'draft' ? implode(', ', $i->serials ?? []) : $units->where('product_id', $i->product_id)->map(fn ($s) => $s->final_serial.($s->manual_serial ? " ({$s->manual_serial})" : ''))->implode(', ')]),
        ]);
    }
}
