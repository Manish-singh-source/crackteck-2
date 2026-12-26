<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Services\BranchStockService;
use App\Services\Warehouse\InvoiceStock;
use App\Services\Warehouse\SerialHistory;
use App\Services\Warehouse\Serials;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Every serialized unit: where it is, where it came from, its warranty. */
class SerialController extends Controller
{
    use Listing;

    /** The customer's warranty once the unit is sold, else the vendor's. @return array{0:mixed,1:mixed} */
    private static function warranty(ProductSerial $s): array
    {
        return $s->customerWarranty ? [$s->customerWarranty->start_date, $s->customerWarranty->end_date] : [$s->warranty_start_date, $s->warranty_end_date];
    }

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $excess = $this->mismatches();
        $invoice = self::like($request, 'invoice');
        $soldOn = $invoice ? \App\Models\InvoiceItem::whereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', $invoice)->where('status', '!=', 'cancelled'))->pluck('serial_ids')
            ->concat(\App\Models\OrderItem::whereHas('order', fn ($q) => $q->where('order_number', 'like', $invoice))->get()->map(fn ($i) => json_encode($i->serialIds())))->flatMap(fn ($j) => json_decode($j ?? '[]', true) ?: [])->all() : [];

        return $this->listing($request, [
            'title' => 'Serial Number & Barcode', 'subtitle' => 'One record for every serialized unit, from receipt to its last status.', 'export' => 'serial-numbers',
            'buttons' => [['Print Labels', route('barcode.labels', $request->only(['srb', 'manufacturer', 'q', 'grn', 'product_id', 'warehouse_id', 'status'])), 'barcode.labels'], ['Add Serial Number', route('serials.create'), 'serials.create'], ['Track Product', route('track-product.index'), 'track-product.index'], ['Barcode Scan', route('barcode.scan'), 'barcode.scan']],
            'rows' => self::search($request)->with(['product', 'vendor', 'warehouse.branch', 'rack', 'receipt', 'engineerStock.engineer', 'customerWarranty'])
                ->when($invoice, fn ($q) => $q->whereIn('id', $soldOn ?: [0]))->latest('id'),
            'filters' => ['srb' => ['SRB Serial', 'text', 'SRB-000001'], 'manufacturer' => ['Manufacturer Serial', 'text', ''], 'q' => ['Product / SKU', 'text', ''], 'grn' => ['GRN Number', 'text', ''], 'invoice' => ['Invoice / Order Number', 'text', ''], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'status' => ['Status', 'select', array_map(fn ($s) => $s[0], ProductSerial::STATUSES)]],
            'columns' => ['SRB Serial' => fn ($s) => self::link(route('serials.show', $s->id), $s->final_serial), 'Manufacturer Serial' => fn ($s) => $s->manual_serial ?? '—', 'Product' => fn ($s) => $s->product?->product_name, 'SKU' => fn ($s) => $s->product?->sku, 'GRN' => fn ($s) => $s->receipt?->receipt_number ?? '—', 'Warehouse / Holder' => fn ($s) => SerialHistory::custodian($s), 'Rack / Bin' => fn ($s) => $s->rack?->label() ?? '—',
                'Status' => fn ($s) => self::badge(ProductSerial::STATUSES, $s->status), 'Purchase Date' => fn ($s) => self::date($s->purchase_date), 'Vendor' => fn ($s) => $s->vendor?->displayName() ?? '—', 'Warranty Start' => fn ($s) => self::date(self::warranty($s)[0]), 'Warranty End' => fn ($s) => self::date(self::warranty($s)[1])],
            'actions' => fn ($s) => [['Track', route('serials.show', $s->id)], PanelPermission::allowsRoute('barcode.labels') ? ['Barcode', route('barcode.labels', ['serial' => $s->id]), true] : null],
            'note' => $excess ? 'Serial numbers in stock do not match the stock quantity: '.implode('; ', $excess).'. Open a unit that is no longer in the warehouse and use "Not in the warehouse", or add the missing serial numbers.' : null,
        ]);
    }

    /** Units matching the search boxes of the register. The label sheet uses the same search. */
    public static function search(Request $request)
    {
        $status = $request->input('status');
        [$srb, $maker, $product, $grn] = array_map(fn ($k) => self::like($request, $k), ['srb', 'manufacturer', 'q', 'grn']);

        return ProductSerial::query()->whereNull('deleted_at')
            ->when($srb, fn ($q) => $q->where('auto_generated_serial', 'like', $srb))->when($maker, fn ($q) => $q->where('manual_serial', 'like', $maker))
            ->when($product, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('product_name', 'like', $product)->orWhere('sku', 'like', $product)))
            ->when($grn, fn ($q) => $q->whereHas('receipt', fn ($r) => $r->where('receipt_number', 'like', $grn)))
            ->when(isset(ProductSerial::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('product_id'), fn ($q, $v) => $q->where('product_id', $v))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))->when($request->integer('vendor_id'), fn ($q, $v) => $q->where('vendor_id', $v));
    }

    /** "Validate serials" buttons. */
    public function check(Request $request)
    {
        $d = $request->validate(['codes' => 'required|string|max:100000', 'mode' => 'required|in:new,stock', 'product_id' => 'nullable|integer', 'warehouse_id' => 'nullable|integer']);
        $codes = Serials::parse($d['codes']);
        abort_if(count($codes) > 2000, 422, 'Check at most 2000 numbers at a time.');

        return response()->json(['results' => Serials::check(empty($d['product_id']) ? null : Product::find($d['product_id']), $codes, $d['mode'], (int) ($d['warehouse_id'] ?? 0) ?: null)]);
    }

    /** Free units for the "choose from stock" lists. */
    public function units(Request $request)
    {
        $d = $request->validate(['product_id' => 'required|integer', 'warehouse_id' => 'required|integer']);

        return response()->json(['units' => Serials::free((int) $d['product_id'], (int) $d['warehouse_id'])]);
    }

    /** @return string[] products whose in-stock serials differ from the warehouse quantity */
    private function mismatches(): array
    {
        $serials = DB::table('product_serials')->whereIn('status', ProductSerial::ON_SHELF)->whereNull('deleted_at')->whereNotNull('warehouse_id')->groupBy('product_id', 'warehouse_id')->selectRaw("CONCAT(product_id, ':', warehouse_id) k, COUNT(*) n")->pluck('n', 'k');
        $stock = DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->where('p.product_type', 'serialized')->selectRaw("CONCAT(s.product_id, ':', s.warehouse_id) k, s.quantity n")->pluck('n', 'k');
        $products = Product::pluck('product_name', 'id');
        $warehouses = self::warehouses(false);

        return $serials->keys()->concat($stock->keys())->unique()->filter(fn ($k) => (int) ($serials[$k] ?? 0) !== (int) ($stock[$k] ?? 0))->map(function ($k) use ($serials, $stock, $products, $warehouses) {
            [$p, $w] = explode(':', $k);

            return ($products[$p] ?? "#{$p}").' in '.($warehouses[$w] ?? "#{$w}").' ('.(int) ($serials[$k] ?? 0).' serials, '.(int) ($stock[$k] ?? 0).' in stock)';
        })->values()->all();
    }

    private static function inStock(int $productId, int $warehouseId): int
    {
        return ProductSerial::where('product_id', $productId)->where('warehouse_id', $warehouseId)->whereIn('status', ProductSerial::ON_SHELF)->whereNull('deleted_at')->count();
    }

    public function create()
    {
        return view('warehouse.module.form', [
            'title' => 'Add Serial Number', 'subtitle' => 'For units already in stock without a serial number. New goods get theirs in the GRN. This does not change stock.', 'back' => route('serials.index'), 'action' => route('serials.store'), 'submit' => 'Add',
            'fields' => [
                'product_id' => ['label' => 'Product', 'type' => 'select', 'required' => true, 'options' => Product::whereNull('deleted_at')->where('product_type', 'serialized')->orderBy('product_name')->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->product_name} ({$p->sku})"])->all()],
                'warehouse_id' => ['label' => 'Warehouse', 'type' => 'select', 'required' => true, 'options' => self::warehouses(), 'value' => BranchStockService::defaultWarehouseId()],
                'serials' => ['label' => 'Serial numbers', 'type' => 'textarea', 'rows' => 4, 'max' => 20000, 'required' => true, 'hint' => 'One per line.'], 'vendor_id' => ['label' => 'Vendor', 'type' => 'select', 'options' => self::vendors()],
                'purchase_date' => ['label' => 'Purchase Date', 'type' => 'date', 'max' => now()->toDateString(), 'col' => 'col-md-4'], 'warranty_start_date' => ['label' => 'Warranty Start Date', 'type' => 'date', 'col' => 'col-md-4'], 'warranty_end_date' => ['label' => 'Warranty End Date', 'type' => 'date', 'col' => 'col-md-4'],
            ],
        ]);
    }

    private const WARRANTY_RULES = ['vendor_id' => 'nullable|exists:vendors,id', 'purchase_date' => 'nullable|date|before_or_equal:today', 'warranty_start_date' => 'nullable|date|required_with:warranty_end_date', 'warranty_end_date' => 'nullable|date|after_or_equal:warranty_start_date|required_with:warranty_start_date'];

    public function store(Request $request)
    {
        $d = $request->validate(['product_id' => 'required|exists:products,id', 'warehouse_id' => 'required|exists:warehouses,id', 'serials' => 'required|string|max:20000'] + self::WARRANTY_RULES);
        $codes = Serials::parse($d['serials']);

        return $this->step(fn () => DB::transaction(function () use ($d, $codes) {
            $product = Product::whereKey($d['product_id'])->lockForUpdate()->firstOrFail();
            if (! $product->isSerialized()) {
                Serials::fail('This product is not serialized.');
            }
            $room = BranchStockService::quantity($product->id, (int) $d['warehouse_id']) - self::inStock($product->id, (int) $d['warehouse_id']);
            if (count($codes) > $room) {
                Serials::fail('Only '.max(0, $room).' unit(s) of this product in this warehouse have no serial number. Receive new goods with a GRN.');
            }
            Serials::assertNew($codes);
            foreach ($codes as $code) {
                Serials::create($product, $code, (int) $d['warehouse_id'], array_filter(array_intersect_key($d, self::WARRANTY_RULES)));
            }
        }), count($codes).' serial number(s) added.', fn () => route('serials.index', ['product_id' => $d['product_id']]));
    }

    public function show(ProductSerial $serial)
    {
        $cw = $serial->customerWarranty;
        $extra = $serial->status === 'active' && $serial->warehouse_id && self::inStock($serial->product_id, $serial->warehouse_id) > BranchStockService::quantity($serial->product_id, $serial->warehouse_id);
        $forms = PanelPermission::allowsRoute('serials.update') ? [['title' => 'Purchase and vendor warranty', 'action' => route('serials.update', $serial->id), 'submit' => 'Save', 'fields' => [
            'vendor_id' => ['label' => 'Vendor', 'type' => 'select', 'options' => self::vendors(), 'value' => $serial->vendor_id], 'purchase_date' => ['label' => 'Purchase Date', 'type' => 'date', 'value' => $serial->purchase_date], 'warranty_start_date' => ['label' => 'Warranty Start Date', 'type' => 'date', 'value' => $serial->warranty_start_date], 'warranty_end_date' => ['label' => 'Warranty End Date', 'type' => 'date', 'value' => $serial->warranty_end_date],
        ]]] : [];
        if ($extra && PanelPermission::allowsRoute('serials.remove')) {
            $forms[] = ['title' => 'Not in the warehouse', 'action' => route('serials.remove', $serial->id), 'submit' => 'Mark as sold', 'color' => 'outline-danger', 'fields' => [], 'text' => 'This warehouse has more serial numbers than units. If this unit was sold without its serial number, take it off the in-stock list. The stock quantity does not change.'];
        }

        return view('warehouse.module.show', self::page($serial, route('serials.index')) + ['forms' => $forms]);
    }

    /** The full record of one unit. Also shown by Track Product. */
    public static function page(ProductSerial $serial, string $back): array
    {
        $serial->load(['product.brand', 'vendor', 'warehouse.branch', 'rack', 'engineerStock.engineer', 'customerWarranty.claims', 'receipt.purchaseOrder', 'receipt.order', 'receipt.warehouse', 'receipt.receiver']);
        [$cw, $grn, $sale] = [$serial->customerWarranty, $serial->receipt, InvoiceStock::saleOf($serial)];
        $may = fn (string $r) => PanelPermission::allowsRoute($r);
        $sold = $sale['invoice'] ? ($may('accounts.invoices.show') ? self::link(route('accounts.invoices.show', ['manual', $sale['invoice']->id]), $sale['invoice']->invoice_number) : $sale['invoice']->invoice_number) : $sale['order']?->order_number;

        return [
            'heading' => $serial->final_serial, 'status' => self::badge(ProductSerial::STATUSES, $serial->status), 'back' => $back,
            'links' => [$may('barcode.labels') ? ['Print Barcode', route('barcode.labels', ['serial' => $serial->id]), true] : null, $may('track-product.show') && ! request()->routeIs('track-product.show') ? ['View in Track Product', route('track-product.show', $serial->id)] : null, $may('product-list.view') ? ['Product Details', route('product-list.view', $serial->product_id)] : null, $cw && $may('warranty-master.show') ? ['Warranty Details', route('warranty-master.show', $cw->id)] : null],
            'sections' => [
                'Product Information' => ['Product Name' => $serial->product?->product_name, 'Brand / Model' => implode(' / ', array_filter([$serial->product?->brand?->name, $serial->product?->model_no])), 'SKU' => $serial->product?->sku, 'SRB Serial Number' => $serial->auto_generated_serial, 'Manufacturer Serial Number' => $serial->manual_serial ?? 'None',
                    'Barcode' => new \Illuminate\Support\HtmlString(\Milon\Barcode\Facades\DNS1DFacade::getBarcodeSVG($serial->final_serial, 'C128', 1.3, 36, 'black', false)), 'QR Code' => new \Illuminate\Support\HtmlString(\Milon\Barcode\Facades\DNS2DFacade::getBarcodeSVG($serial->final_serial, 'QRCODE', 3, 3))],
                'Purchase & Receiving' => ['Vendor' => $serial->vendor?->displayName() ?? $grn?->vendor?->displayName(), 'Vendor Invoice' => $grn?->purchaseOrder ? ($may('purchases.direct.show') ? self::link(route('purchases.direct.show', $grn->vendor_purchase_order_id), $grn->purchaseOrder->invoice_number) : $grn->purchaseOrder->invoice_number) : null, 'PO Number' => $grn?->order?->po_number, 'Purchase Date' => $serial->purchase_date ? self::date($serial->purchase_date) : null,
                    'GRN Number' => $grn ? ($may('grn.show') ? self::link(route('grn.show', $grn->id), $grn->receipt_number) : $grn->receipt_number) : 'Added without GRN', 'Received Warehouse' => $grn?->warehouse?->name, 'Initial Rack / Bin' => SerialHistory::firstRack($serial), 'Vendor Warranty' => $serial->warranty_end_date ? self::date($serial->warranty_start_date).' to '.self::date($serial->warranty_end_date) : null],
                'Current Status' => ['Status' => self::badge(ProductSerial::STATUSES, $serial->status), 'Current Owner / Custodian' => SerialHistory::custodian($serial), 'Current Rack / Bin' => $serial->rack?->label(), 'Sales Invoice / Order' => $sold, 'Customer Warranty' => $cw ? $cw->warranty_number.', '.self::date($cw->start_date).' to '.self::date($cw->end_date) : null, 'Repairs' => $cw?->repair_count ?: null],
            ],
            'tables' => [['Movement Timeline', ['Date', 'Event', 'Details', 'By'], SerialHistory::of($serial)->map(fn ($e) => [$e['at']->format($e['at']->format('H:i') === '00:00' ? 'd M Y' : 'd M Y, h:i A'), $e['event'], $e['details'], $e['by']])]],
        ];
    }

    public function update(Request $request, ProductSerial $serial)
    {
        $serial->update($request->validate(self::WARRANTY_RULES));

        return back()->with('success', 'Saved.');
    }

    public function remove(ProductSerial $serial)
    {
        return $this->step(fn () => DB::transaction(function () use ($serial) {
            Product::whereKey($serial->product_id)->lockForUpdate()->first();
            $serial->refresh();
            if ($serial->status !== 'active' || self::inStock($serial->product_id, (int) $serial->warehouse_id) <= BranchStockService::quantity($serial->product_id, (int) $serial->warehouse_id)) {
                throw ValidationException::withMessages(['serials' => 'Serial numbers and stock match here. Use a stock adjustment to remove a unit.']);
            }
            $serial->update(['status' => 'sold']);
        }), 'Marked as sold.');
    }
}
