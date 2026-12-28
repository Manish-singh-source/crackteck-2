<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Warehouse\Racks;
use App\Services\Warehouse\SerialHistory;
use App\Services\Warehouse\Serials;
use App\Services\Warehouse\StockAdjustmentService;
use App\Services\Warehouse\StockFigures;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Current stock per product and warehouse, its history, and manual adjustments. */
class StockController extends Controller
{
    use Listing;

    public const LEVELS = ['in' => ['In Stock', 'success'], 'low' => ['Low Stock', 'warning'], 'out' => ['Out of Stock', 'danger']];

    /** One row per product and warehouse that has, or had, stock. */
    public static function rows(?int $productId = null): Collection
    {
        $stocks = DB::table('warehouse_stocks')->when($productId, fn ($q) => $q->where('product_id', $productId))->get()->keyBy(fn ($s) => "{$s->product_id}:{$s->warehouse_id}");
        [$reserved, $damaged, $held] = [StockFigures::reserved($productId), StockFigures::damaged(), StockFigures::engineerHeld()];
        $products = Product::with(['parentCategorie', 'brand'])->whereNull('deleted_at')->when($productId, fn ($q) => $q->whereKey($productId))->get()->keyBy('id');
        $warehouses = Warehouse::with('branch')->get()->keyBy('id');

        $total = $stocks->groupBy('product_id')->map(fn ($g) => (int) $g->sum('quantity'));
        foreach ($reserved as $key => $n) {
            $total[(int) $key] = ($total[(int) $key] ?? 0) - $n;
        }

        return collect([$stocks->all(), $reserved, $damaged, $held])->flatMap(fn ($a) => array_keys($a))->unique()->map(function ($key) use ($stocks, $reserved, $damaged, $held, $products, $warehouses, $total) {
            [$pid, $wid] = array_map('intval', explode(':', $key));
            if (! $products->has($pid)) {
                return null;
            }
            $physical = (int) ($stocks[$key]->quantity ?? 0);
            $free = $physical - ($reserved[$key] ?? 0);
            $own = $stocks[$key]->min_stock ?? null;
            $minimum = (int) ($own ?? $products[$pid]->alertLevel());
            // Without a minimum of its own, a warehouse is low only when the product is low in the whole company.
            $short = $own !== null ? $free <= $minimum : ($total[$pid] ?? 0) <= $minimum;

            return ['own_minimum' => $own, 'minimum' => $minimum, 'status' => $free <= 0 ? 'out' : ($short ? 'low' : 'in'), 'product' => $products[$pid], 'warehouse' => $warehouses->get($wid), 'warehouse_id' => $wid, 'physical' => $physical, 'reserved' => $reserved[$key] ?? 0, 'available' => $free,
                'damaged' => $damaged[$key] ?? 0, 'held' => $held[$key] ?? 0, 'updated' => $stocks[$key]->updated_at ?? null];
        })->filter()->sortBy(fn ($r) => mb_strtolower($r['product']->product_name).'|'.($r['warehouse']?->name ?? ''))->values();
    }

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $q = mb_strtolower(trim((string) $request->input('q')));
        $level = $request->input('level');
        $rack = $request->integer('rack_id');
        $inRack = $rack ? self::racksOf(null)->filter(fn ($x) => (int) $x->rack_id === $rack)->map(fn ($x) => "{$x->product_id}:{$x->warehouse_id}")->flip() : null;
        $rows = self::rows()->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['product']->product_name.' '.$r['product']->sku), $q)))
            ->when($request->integer('warehouse_id'), fn ($c, $w) => $c->where('warehouse_id', $w))
            ->when($request->integer('branch_id'), fn ($c, $b) => $c->filter(fn ($r) => (int) $r['warehouse']?->branch_id === $b))
            ->when($request->integer('category_id'), fn ($c, $v) => $c->filter(fn ($r) => (int) $r['product']->parent_category_id === $v))
            ->when($inRack, fn ($c) => $c->filter(fn ($r) => $inRack->has("{$r['product']->id}:{$r['warehouse_id']}")))
            ->when($request->integer('brand_id'), fn ($c, $v) => $c->filter(fn ($r) => (int) $r['product']->brand_id === $v))
            ->when(isset(Product::TYPES[$request->input('product_type')]), fn ($c) => $c->filter(fn ($r) => $r['product']->product_type === $request->input('product_type')))
            ->when(in_array($level, ['low', 'out', 'in', 'available', 'reserved', 'damaged', 'held'], true), fn ($c) => $c->filter(fn ($r) => match ($level) {
                'low', 'out', 'in' => $r['status'] === $level, 'available' => $r['available'] > 0, 'reserved' => $r['reserved'] > 0, 'damaged' => $r['damaged'] > 0, 'held' => $r['held'] > 0,
            }))->values();
        $racks = self::racksOf(null)->groupBy(fn ($x) => "{$x->product_id}:{$x->warehouse_id}");
        $shown = $rows->pluck('product.id')->unique();
        $to = fn (array $q) => $request->fullUrlWithQuery($q + ['page' => null, 'export' => null]);

        return $this->listing($request, [
            'title' => 'Stock Management', 'subtitle' => 'Current stock of every product in every warehouse. Available = Total in warehouse − Reserved.', 'export' => 'stock', 'rows' => $rows,
            'buttons' => [['Stock Adjustment', route('stock-adjustments.create'), 'stock-adjustments.create'], ['Stock Count', route('stock-counts.index'), 'stock-counts.index'], ['Stock History', route('stock.history'), 'stock.history'], ['Adjustments', route('stock-adjustments.index'), 'stock-adjustments.index']],
            'cards' => [['Total Products', number_format($shown->count())], ['Total Stock Quantity', number_format($rows->sum('physical'))], ['Available', number_format($rows->sum('available')), 'success', $to(['level' => 'available'])], ['Reserved', number_format($rows->sum('reserved')), 'info', $to(['level' => 'reserved'])], ['Engineer-held', number_format($rows->sum('held')), 'primary', route('engineer-stock.index')],
                ['In transit', number_format(array_sum(array_intersect_key(StockFigures::inTransit(), $shown->flip()->all()))), 'primary', route('stock-transfers.index')], ['Damaged / Quarantine', number_format($rows->sum('damaged')), 'warning', $to(['level' => 'damaged'])], ['Scrap', number_format(array_sum(array_intersect_key(StockFigures::scrap(), $shown->flip()->all()))), 'danger', route('scrap-items.index')]],
            'filters' => ['q' => ['Product', 'text', 'Name or SKU'], 'category_id' => ['Category', 'select', self::categories()], 'brand_id' => ['Brand', 'select', self::brands()], 'product_type' => ['Type', 'select', Product::TYPES], 'branch_id' => ['Branch', 'select', \App\Models\Branch::orderBy('name')->pluck('name', 'id')], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'rack_id' => ['Rack / Bin', 'select', Racks::options()], 'level' => ['Stock Status', 'select', ['in' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock', 'available' => 'With available units', 'reserved' => 'With reserved units', 'damaged' => 'With damaged units', 'held' => 'Held by engineers']]],
            'columns' => [
                'Product Name' => fn ($r) => self::link(route('stock.show', $r['product']->id), $r['product']->product_name), 'SKU' => fn ($r) => $r['product']->sku, 'Category' => fn ($r) => $r['product']->parentCategorie?->name ?? '—',
                'Warehouse / Branch' => fn ($r) => $r['warehouse'] ? $r['warehouse']->name.($r['warehouse']->branch ? ' · '.$r['warehouse']->branch->name : '') : 'Not recorded', 'Rack / Bin' => fn ($r) => ($racks["{$r['product']->id}:{$r['warehouse_id']}"] ?? collect())->map(fn ($x) => $x->label.' ('.$x->units.')')->implode(', ') ?: '—', 'Physical Stock' => fn ($r) => $r['physical'], 'Available' => fn ($r) => $r['available'], 'Reserved' => fn ($r) => $r['reserved'],
                'Damaged' => fn ($r) => $r['damaged'], 'Engineer Stock' => fn ($r) => $r['held'], 'Status' => fn ($r) => self::badge(self::LEVELS, $r['status']), 'Last Updated' => fn ($r) => self::date($r['updated'], 'd M Y, h:i A'),
            ],
            'actions' => fn ($r) => [['View Stock', route('stock.show', $r['product']->id)], ['History', route('stock.history', array_filter(['product_id' => $r['product']->id, 'warehouse_id' => $r['warehouse_id']]))],
                $r['warehouse'] && PanelPermission::allowsRoute('stock-adjustments.create') ? ['Adjust', route('stock-adjustments.create', ['product_id' => $r['product']->id, 'warehouse_id' => $r['warehouse_id']])] : null],
        ]);
    }

    public function show(Product $product)
    {
        $rows = self::rows($product->id);
        $moves = StockMovement::with(['warehouse', 'staff'])->whereNotNull('warehouse_id')->where('product_id', $product->id)->latest('id')->limit(20)->get();

        $racks = self::racksOf($product->id);
        $units = $product->isSerialized() ? ProductSerial::with(['warehouse', 'rack', 'engineerStock.engineer', 'customerWarranty'])->where('product_id', $product->id)->whereNull('deleted_at')->whereIn('status', [...ProductSerial::ON_SHELF, 'with_engineer', 'in_transit', 'dispatched', 'returned', 'damaged'])->orderBy('id')->limit(300)->get() : collect();
        $forms = [];
        if (PanelPermission::allowsRoute('stock.place')) {
            $forms[] = ['title' => 'Move to rack', 'action' => route('stock.place', $product->id), 'submit' => 'Move', 'text' => $product->isSerialized() ? 'Scan the units to move. Left empty, all units of this warehouse without a rack are placed.' : 'All units of the product in this warehouse stand in one rack.', 'fields' => [
                'warehouse_id' => ['label' => 'Warehouse', 'type' => 'select', 'options' => self::warehouses(), 'value' => $product->warehouse_id, 'required' => true], 'warehouse_rack_id' => ['label' => 'Rack / Bin', 'type' => 'select', 'options' => Racks::options(), 'required' => true],
            ] + ($product->isSerialized() ? ['serials' => ['label' => 'Serial numbers', 'type' => 'serials', 'product' => $product->id]] : [])];
            $forms[] = ['title' => 'Minimum stock per warehouse', 'action' => route('stock.minimum', $product->id), 'submit' => 'Save', 'color' => 'outline-primary', 'text' => "Leave empty to use the level of the product ({$product->alertLevel()}).", 'fields' => collect(self::warehouses())->mapWithKeys(fn ($name, $id) => ["min[{$id}]" => ['label' => $name, 'type' => 'number', 'min' => 0, 'value' => $rows->firstWhere('warehouse_id', $id)['own_minimum'] ?? null]])->all()];
        }

        return view('warehouse.module.show', [
            'forms' => $forms, 'heading' => $product->product_name, 'back' => route('stock.index'),
            'links' => [PanelPermission::allowsRoute('stock-adjustments.create') ? ['Stock Adjustment', route('stock-adjustments.create', ['product_id' => $product->id])] : null, ['Full history', route('stock.history', ['product_id' => $product->id])], PanelPermission::allowsRoute('serials.index') && $product->isSerialized() ? ['Serial numbers', route('serials.index', ['product_id' => $product->id])] : null],
            'facts' => ['SKU' => $product->sku, 'Type' => Product::TYPES[$product->product_type], 'Unit' => $product->unit, 'Total Stock' => $product->stock_quantity, 'Reserved' => $rows->sum('reserved'), 'Available' => $rows->sum('available'), 'In transit' => StockFigures::inTransit()[$product->id] ?? 0, 'Damaged' => $rows->sum('damaged'), 'With engineers' => $rows->sum('held'), 'Low-stock level' => $product->alertLevel()],
            'tables' => [
                ['Stock by warehouse', ['Warehouse / Branch', 'Total', 'Reserved', 'Available', 'Damaged', 'Engineer-held', 'Minimum', 'Status'], $rows->map(fn ($r) => [$r['warehouse'] ? $r['warehouse']->name.($r['warehouse']->branch ? ' · '.$r['warehouse']->branch->name : '') : 'Not recorded', $r['physical'], $r['reserved'], $r['available'], $r['damaged'], $r['held'], $r['minimum'], self::badge(self::LEVELS, $r['status'])])],
                ['Stock by rack', ['Warehouse', 'Rack / Bin', 'Units'], $racks->map(fn ($x) => [$x->warehouse, $x->label, $x->units])],
                ...($product->isSerialized() ? [['Serial numbers in the company'.($units->count() === 300 ? ' (first 300)' : ''), ['SRB Serial', 'Manufacturer Serial', 'Now with', 'Rack / Bin', 'Status'], $units->map(fn ($s) => [PanelPermission::allowsRoute('track-product.show') ? self::link(route('track-product.show', $s->id), $s->final_serial) : $s->final_serial, $s->manual_serial ?? '—', SerialHistory::custodian($s), $s->rack?->label() ?? '—', self::badge(ProductSerial::STATUSES, $s->status)])]] : []),
                ['Latest movements', ['Date', 'Warehouse', 'Movement', 'Quantity', 'Before', 'After', 'By', 'Note'], $moves->map(fn ($m) => [$m->created_at->format('d M Y, h:i A'), $m->warehouse?->name, $m->typeLabel(), $m->quantity, $m->stock_before, $m->stock_after, self::person($m->staff), $m->notes])],
            ],
        ]);
    }

    public function place(Request $request, Product $product)
    {
        $d = $request->validate(['warehouse_id' => 'required|exists:warehouses,id', 'warehouse_rack_id' => 'required|exists:warehouse_racks,id', 'serials' => 'nullable|string|max:50000']);

        return $this->step(fn () => Racks::place($product, (int) $d['warehouse_id'], (int) $d['warehouse_rack_id'], Serials::parse($d['serials'] ?? null)), fn ($n) => "{$n} unit(s) moved to the rack.");
    }

    public function minimum(Request $request, Product $product)
    {
        $d = $request->validate(['min' => 'required|array', 'min.*' => 'nullable|integer|min:0|max:1000000']);
        foreach (array_intersect_key($d['min'], self::warehouses()) as $warehouse => $min) {
            $row = \App\Models\WarehouseStock::where(['product_id' => $product->id, 'warehouse_id' => $warehouse])->first();
            if ($row || $min !== null) {
                ($row ?? \App\Models\WarehouseStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouse, 'quantity' => 0]))->update(['min_stock' => $min]);
            }
        }

        return back()->with('success', 'Minimum stock saved.');
    }

    /** Units per rack. @return Collection<int,object{product_id:int,warehouse_id:int,rack_id:int,label:string,warehouse:string,units:int}> */
    public static function racksOf(?int $productId): Collection
    {
        $racks = \App\Models\WarehouseRack::with('warehouse')->get()->keyBy('id');

        return DB::table('product_serials')->whereNotNull('warehouse_rack_id')->whereNotNull('warehouse_id')->whereNull('deleted_at')->when($productId, fn ($q) => $q->where('product_id', $productId))->groupBy('product_id', 'warehouse_id', 'warehouse_rack_id')->get(['product_id', 'warehouse_id', 'warehouse_rack_id as rack_id', DB::raw('COUNT(*) units')])
            ->concat(DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->where('p.product_type', '!=', 'serialized')->whereNotNull('s.warehouse_rack_id')->where('s.quantity', '>', 0)->when($productId, fn ($q) => $q->where('s.product_id', $productId))->get(['s.product_id', 's.warehouse_id', 's.warehouse_rack_id as rack_id', 's.quantity as units']))
            ->filter(fn ($x) => $racks->has($x->rack_id))->each(function ($x) use ($racks) {
                $x->label = $racks[$x->rack_id]->label();
                $x->warehouse = $racks[$x->rack_id]->warehouse?->name ?? '—';
            })->values();
    }

    public function history(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $type = $request->input('type');

        return $this->listing($request, [
            'title' => 'Stock History', 'subtitle' => 'Every change of warehouse stock.', 'export' => 'stock-history', 'buttons' => [['Stock Management', route('stock.index'), 'stock.index']],
            // Rows without a warehouse repeat a movement that is already listed for its warehouse.
            'rows' => StockMovement::with(['product', 'warehouse', 'staff'])->whereNotNull('warehouse_id')->when($request->integer('product_id'), fn ($q, $v) => $q->where('product_id', $v))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))
                ->when(isset(StockMovement::TYPES[$type]), fn ($q) => $q->where('movement_type', $type))->when(RequestDate::get($request, 'from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when(RequestDate::get($request, 'to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))->latest('id'),
            'filters' => ['product_id' => ['Product', 'select', self::products()], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'type' => ['Movement', 'select', StockMovement::TYPES], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'columns' => ['Date' => fn ($m) => $m->created_at->format('d M Y, h:i A'), 'Product' => fn ($m) => $m->product?->product_name ?? '—', 'SKU' => fn ($m) => $m->product?->sku ?? '—', 'Warehouse' => fn ($m) => $m->warehouse?->name, 'Movement' => fn ($m) => $m->typeLabel(), 'From' => fn ($m) => $m->route()[0], 'To' => fn ($m) => $m->route()[1], 'Reference' => fn ($m) => $m->documentNumber(),
                'Quantity' => fn ($m) => ($m->stock_after > $m->stock_before ? '+' : ($m->stock_after < $m->stock_before ? '−' : '')).$m->quantity, 'Before' => fn ($m) => $m->stock_before, 'After' => fn ($m) => $m->stock_after, 'By' => fn ($m) => self::person($m->staff), 'Note' => fn ($m) => $m->notes],
        ]);
    }

    // ------------------------------------------------------------ adjustments

    public function adjustments(Request $request)
    {
        $status = $request->input('status');

        return $this->listing($request, [
            'title' => 'Stock Adjustments', 'subtitle' => 'Stock changes only after approval.', 'export' => 'stock-adjustments', 'buttons' => [['New Adjustment', route('stock-adjustments.create'), 'stock-adjustments.create']],
            'rows' => StockAdjustment::with(['product', 'warehouse', 'requester', 'decider'])->when(isset(StockAdjustment::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))->latest('id'),
            'filters' => ['status' => ['Status', 'select', array_map(fn ($s) => $s[0], StockAdjustment::STATUSES)], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)]],
            'columns' => ['Number' => fn ($a) => self::link(route('stock-adjustments.show', $a->id), $a->adjustment_number), 'Date' => fn ($a) => self::date($a->created_at), 'Product' => fn ($a) => $a->product?->product_name, 'Warehouse' => fn ($a) => $a->warehouse?->name, 'Change' => fn ($a) => ($a->type === 'increase' ? 'Increase' : 'Decrease').' '.$a->quantity,
                'Reason' => fn ($a) => $a->reason, 'Requested by' => fn ($a) => self::person($a->requester), 'Status' => fn ($a) => self::badge(StockAdjustment::STATUSES, $a->status)],
            'actions' => fn ($a) => [[$a->status === 'pending' ? 'Review' : 'View', route('stock-adjustments.show', $a->id)]],
        ]);
    }

    public function createAdjustment(Request $request)
    {
        return view('warehouse.module.form', [
            'title' => 'Stock Adjustment', 'subtitle' => 'For corrections only. Goods received, transfers, issues and returns update stock on their own.', 'back' => route('stock-adjustments.index'), 'action' => route('stock-adjustments.store'), 'submit' => 'Send for approval',
            'fields' => [
                'product_id' => ['label' => 'Product', 'type' => 'select', 'options' => self::products(), 'value' => $request->integer('product_id') ?: null, 'required' => true],
                'warehouse_id' => ['label' => 'Warehouse / Branch', 'type' => 'select', 'options' => self::warehouses(), 'value' => $request->integer('warehouse_id') ?: null, 'required' => true],
                'type' => ['label' => 'Adjustment Type', 'type' => 'select', 'options' => ['increase' => 'Increase', 'decrease' => 'Decrease'], 'required' => true, 'col' => 'col-md-3'],
                'quantity' => ['label' => 'Quantity', 'type' => 'number', 'min' => 1, 'required' => true, 'col' => 'col-md-3'],
                'reason' => ['label' => 'Reason', 'type' => 'select', 'options' => array_combine(StockAdjustment::REASONS, StockAdjustment::REASONS), 'required' => true],
                'serials' => ['label' => 'Serial numbers (serialized products)', 'type' => 'textarea', 'rows' => 3, 'max' => 50000, 'hint' => 'Decrease: the exact units to remove. Increase: the new serial numbers, or leave empty to generate them.'],
                'remarks' => ['label' => 'Remarks', 'type' => 'textarea', 'rows' => 3],
            ],
        ]);
    }

    public function storeAdjustment(Request $request, StockAdjustmentService $service)
    {
        $d = $request->validate(['product_id' => 'required|exists:products,id', 'warehouse_id' => 'required|exists:warehouses,id', 'type' => 'required|in:increase,decrease', 'quantity' => 'required|integer|min:1|max:10000', 'reason' => 'required|in:'.implode(',', StockAdjustment::REASONS), 'remarks' => 'nullable|string|max:1000|required_if:reason,Other', 'serials' => 'nullable|string|max:50000'],
            ['remarks.required_if' => 'Explain the reason in the remarks.']);
        $codes = Serials::parse($d['serials'] ?? null);
        unset($d['serials']);

        return $this->step(fn () => $service->request($d, $codes), fn ($a) => "{$a->adjustment_number} sent for approval. Stock is not changed yet.", fn ($a) => route('stock-adjustments.show', $a->id));
    }

    public function showAdjustment(StockAdjustment $adjustment)
    {
        $adjustment->load(['product', 'warehouse', 'requester', 'decider']);
        $note = fn (bool $required) => ['note' => ['label' => 'Note', 'required' => $required, 'maxlength' => 500]];
        $url = route('stock-adjustments.decide', $adjustment->id);

        return view('warehouse.module.show', [
            'heading' => $adjustment->adjustment_number, 'status' => self::badge(StockAdjustment::STATUSES, $adjustment->status), 'back' => route('stock-adjustments.index'),
            'facts' => ['Product' => "{$adjustment->product?->product_name} ({$adjustment->product?->sku})", 'Warehouse / Branch' => $adjustment->warehouse?->name, 'Adjustment' => ucfirst($adjustment->type).' by '.$adjustment->quantity, 'Available now' => StockFigures::available($adjustment->product_id, $adjustment->warehouse_id), 'Reason' => $adjustment->reason, 'Remarks' => $adjustment->remarks,
                'Serial numbers' => implode(', ', $adjustment->serials ?? []), 'Requested by' => self::person($adjustment->requester).', '.self::date($adjustment->created_at), 'Decided by' => $adjustment->decided_at ? self::person($adjustment->decider).', '.self::date($adjustment->decided_at) : null, 'Decision note' => $adjustment->decision_note],
            'forms' => $adjustment->status === 'pending' && PanelPermission::allowsRoute('stock-adjustments.decide') ? [
                ['title' => 'Approve', 'action' => $url, 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'approve']] + $note(false), 'submit' => 'Approve and update stock', 'color' => 'success'],
                ['title' => 'Reject', 'action' => $url, 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'reject']] + $note(true), 'submit' => 'Reject', 'color' => 'outline-danger'],
            ] : [],
        ]);
    }

    public function decideAdjustment(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service)
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:500|required_if:decision,reject'], ['note.required_if' => 'Give a reason for rejecting.']);

        return $this->step(fn () => $service->decide($adjustment, $d['decision'] === 'approve', $d['note'] ?? null), $d['decision'] === 'approve' ? 'Approved. Stock is updated.' : 'Rejected. Stock is not changed.');
    }
}
