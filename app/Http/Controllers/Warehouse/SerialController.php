<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\DamagedStock;
use App\Models\EngineerStockLog;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockTransferItem;
use App\Services\BranchStockService;
use App\Services\Warehouse\Serials;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Every serialized unit: where it is, where it came from, its warranty. */
class SerialController extends Controller
{
    use Listing;

    /** Where the unit is now. */
    private static function location(ProductSerial $s): string
    {
        return match ($s->status) {
            'with_engineer' => self::person($s->engineerStock?->engineer).' (engineer)', 'in_transit' => 'In transit', default => $s->warehouse && in_array($s->status, ['active', 'damaged'], true) ? $s->warehouse->name.($s->warehouse->branch ? ' · '.$s->warehouse->branch->name : '') : '—',
        };
    }

    /** The customer's warranty once the unit is sold, else the vendor's. @return array{0:mixed,1:mixed} */
    private static function warranty(ProductSerial $s): array
    {
        return $s->customerWarranty ? [$s->customerWarranty->start_date, $s->customerWarranty->end_date] : [$s->warranty_start_date, $s->warranty_end_date];
    }

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $like = self::like($request);
        $status = $request->input('status');
        $excess = $this->mismatches();

        return $this->listing($request, [
            'title' => 'Serial Number & Warranty', 'subtitle' => 'Track each serialized unit and its warranty.', 'export' => 'serial-numbers',
            'buttons' => [['Add Serial Number', route('serials.create'), 'serials.create'], ['Warranty Master', route('warranty-master.index'), 'warranty-master.index'], ['Warranty Claims', route('warranty-master.claims'), 'warranty-master.claims'], ['Barcode Scan', route('barcode.scan'), 'barcode.scan']],
            'rows' => ProductSerial::with(['product', 'vendor', 'warehouse.branch', 'engineerStock.engineer', 'customerWarranty'])->whereNull('deleted_at')
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('auto_generated_serial', 'like', $like)->orWhere('manual_serial', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))))
                ->when(isset(ProductSerial::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('product_id'), fn ($q, $v) => $q->where('product_id', $v))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))->when($request->integer('vendor_id'), fn ($q, $v) => $q->where('vendor_id', $v))->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'Serial, product or SKU'], 'product_id' => ['Product', 'select', self::products()], 'status' => ['Status', 'select', array_map(fn ($s) => $s[0], ProductSerial::STATUSES)], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'vendor_id' => ['Vendor', 'select', self::vendors()]],
            'columns' => ['Product Name' => fn ($s) => $s->product?->product_name, 'SKU' => fn ($s) => $s->product?->sku, 'Serial Number' => fn ($s) => self::link(route('serials.show', $s->id), $s->final_serial), 'Purchase Date' => fn ($s) => self::date($s->purchase_date), 'Vendor' => fn ($s) => $s->vendor?->displayName() ?? '—', 'Warehouse / Branch' => fn ($s) => self::location($s),
                'Current Status' => fn ($s) => self::badge(ProductSerial::STATUSES, $s->status), 'Warranty Start Date' => fn ($s) => self::date(self::warranty($s)[0]), 'Warranty End Date' => fn ($s) => self::date(self::warranty($s)[1])],
            'actions' => fn ($s) => [['View', route('serials.show', $s->id)]],
            'note' => $excess ? 'Serial numbers in stock do not match the stock quantity: '.implode('; ', $excess).'. Open a unit that is no longer in the warehouse and use "Not in the warehouse", or add the missing serial numbers.' : null,
        ]);
    }

    /** @return string[] products whose in-stock serials differ from the warehouse quantity */
    private function mismatches(): array
    {
        $serials = DB::table('product_serials')->where('status', 'active')->whereNull('deleted_at')->whereNotNull('warehouse_id')->groupBy('product_id', 'warehouse_id')->selectRaw("CONCAT(product_id, ':', warehouse_id) k, COUNT(*) n")->pluck('n', 'k');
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
        return ProductSerial::where('product_id', $productId)->where('warehouse_id', $warehouseId)->where('status', 'active')->whereNull('deleted_at')->count();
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
        $serial->load(['product.brand', 'vendor', 'warehouse.branch', 'engineerStock.engineer', 'customerWarranty', 'receipt']);
        $cw = $serial->customerWarranty;
        $events = collect();
        if ($serial->receipt) {
            $events->push([$serial->receipt->received_at, 'Received', $serial->receipt->receipt_number]);
        }
        foreach (EngineerStockLog::with(['stock.engineer', 'serviceRequest'])->whereJsonContains('serial_ids', $serial->id)->get() as $l) {
            $events->push([$l->created_at, EngineerStockController::TYPES[$l->type].($l->type === 'issue' ? ' to ' : ' by ').self::person($l->stock?->engineer), $l->stock?->issue_number.($l->serviceRequest ? ', service request '.$l->serviceRequest->request_id : '')]);
        }
        foreach (StockTransferItem::with('transfer')->whereJsonContains('serial_ids', $serial->id)->get() as $i) {
            $events->push([$i->transfer->dispatched_at, 'Transferred: '.$i->transfer->fromName().' → '.$i->transfer->toName(), $i->transfer->transfer_number]);
        }
        foreach (DamagedStock::where('product_serial_id', $serial->id)->get() as $m) {
            $events->push([$m->created_at, 'Damaged: '.$m->reason, $m->damage_number.', '.DamagedStock::STATUSES[$m->status][0]]);
        }
        if ($cw) {
            $events->push([$cw->created_at, 'Sold with warranty', $cw->warranty_number.($cw->customer_name ? ', '.$cw->customer_name : '')]);
        }
        $extra = $serial->status === 'active' && $serial->warehouse_id && self::inStock($serial->product_id, $serial->warehouse_id) > BranchStockService::quantity($serial->product_id, $serial->warehouse_id);
        $forms = PanelPermission::allowsRoute('serials.update') ? [['title' => 'Purchase and vendor warranty', 'action' => route('serials.update', $serial->id), 'submit' => 'Save', 'fields' => [
            'vendor_id' => ['label' => 'Vendor', 'type' => 'select', 'options' => self::vendors(), 'value' => $serial->vendor_id], 'purchase_date' => ['label' => 'Purchase Date', 'type' => 'date', 'value' => $serial->purchase_date], 'warranty_start_date' => ['label' => 'Warranty Start Date', 'type' => 'date', 'value' => $serial->warranty_start_date], 'warranty_end_date' => ['label' => 'Warranty End Date', 'type' => 'date', 'value' => $serial->warranty_end_date],
        ]]] : [];
        if ($extra && PanelPermission::allowsRoute('serials.remove')) {
            $forms[] = ['title' => 'Not in the warehouse', 'action' => route('serials.remove', $serial->id), 'submit' => 'Mark as sold', 'color' => 'outline-danger', 'fields' => [], 'text' => 'This warehouse has more serial numbers than units. If this unit was sold without its serial number, take it off the in-stock list. The stock quantity does not change.'];
        }

        return view('warehouse.module.show', [
            'heading' => $serial->final_serial, 'status' => self::badge(ProductSerial::STATUSES, $serial->status), 'back' => route('serials.index'),
            'links' => [PanelPermission::allowsRoute('product-list.view') ? ['Product Details', route('product-list.view', $serial->product_id)] : null, $cw && PanelPermission::allowsRoute('warranty-master.show') ? ['Warranty Details', route('warranty-master.show', $cw->id)] : null],
            'facts' => ['Product Name' => $serial->product?->product_name, 'SKU' => $serial->product?->sku, 'Brand' => $serial->product?->brand?->name, 'Current location' => self::location($serial), 'Vendor' => $serial->vendor?->displayName(), 'Purchase Date' => $serial->purchase_date ? self::date($serial->purchase_date) : null, 'Vendor warranty' => $serial->warranty_end_date ? self::date($serial->warranty_start_date).' to '.self::date($serial->warranty_end_date) : null,
                'Customer warranty' => $cw ? self::date($cw->start_date).' to '.self::date($cw->end_date) : null, 'Generated code' => $serial->manual_serial ? $serial->auto_generated_serial : null],
            'tables' => [['History', ['Date', 'Event', 'Reference'], $events->sortBy(fn ($e) => $e[0])->map(fn ($e) => [self::date($e[0], 'd M Y, h:i A'), $e[1], $e[2]])]], 'forms' => $forms,
        ]);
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
