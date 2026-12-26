<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\ParentCategory;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Warehouse;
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

    /** One row per product and warehouse that has, or had, stock. */
    public static function rows(?int $productId = null): Collection
    {
        $stocks = DB::table('warehouse_stocks')->when($productId, fn ($q) => $q->where('product_id', $productId))->get()->keyBy(fn ($s) => "{$s->product_id}:{$s->warehouse_id}");
        [$reserved, $damaged, $held] = [StockFigures::reserved($productId), StockFigures::damaged(), StockFigures::engineerHeld()];
        $products = Product::with(['parentCategorie', 'brand'])->whereNull('deleted_at')->when($productId, fn ($q) => $q->whereKey($productId))->get()->keyBy('id');
        $warehouses = Warehouse::with('branch')->get()->keyBy('id');

        return collect([$stocks->all(), $reserved, $damaged, $held])->flatMap(fn ($a) => array_keys($a))->unique()->map(function ($key) use ($stocks, $reserved, $damaged, $held, $products, $warehouses) {
            [$pid, $wid] = array_map('intval', explode(':', $key));
            if (! $products->has($pid)) {
                return null;
            }
            $physical = (int) ($stocks[$key]->quantity ?? 0);

            return ['product' => $products[$pid], 'warehouse' => $warehouses->get($wid), 'warehouse_id' => $wid, 'physical' => $physical, 'reserved' => $reserved[$key] ?? 0, 'available' => $physical - ($reserved[$key] ?? 0),
                'damaged' => $damaged[$key] ?? 0, 'held' => $held[$key] ?? 0, 'updated' => $stocks[$key]->updated_at ?? null];
        })->filter()->sortBy(fn ($r) => mb_strtolower($r['product']->product_name).'|'.($r['warehouse']?->name ?? ''))->values();
    }

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $q = mb_strtolower(trim((string) $request->input('q')));
        $level = $request->input('level');
        $rows = self::rows()->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['product']->product_name.' '.$r['product']->sku), $q)))
            ->when($request->integer('warehouse_id'), fn ($c, $w) => $c->where('warehouse_id', $w))
            ->when($request->integer('branch_id'), fn ($c, $b) => $c->filter(fn ($r) => (int) $r['warehouse']?->branch_id === $b))
            ->when($request->integer('category_id'), fn ($c, $v) => $c->filter(fn ($r) => (int) $r['product']->parent_category_id === $v))
            ->when(in_array($level, ['low', 'out', 'damaged', 'held'], true), fn ($c) => $c->filter(fn ($r) => match ($level) {
                'low' => $r['available'] > 0 && $r['available'] <= $r['product']->alertLevel(), 'out' => $r['available'] <= 0, 'damaged' => $r['damaged'] > 0, 'held' => $r['held'] > 0,
            }))->values();

        return $this->listing($request, [
            'title' => 'Stock Management', 'subtitle' => 'Current stock of every product in every warehouse. Available = Physical − Reserved.', 'export' => 'stock', 'rows' => $rows,
            'buttons' => [['Stock Adjustment', route('stock-adjustments.create'), 'stock-adjustments.create'], ['Stock History', route('stock.history'), 'stock.history'], ['Adjustments', route('stock-adjustments.index'), 'stock-adjustments.index']],
            'cards' => [['Physical', number_format($rows->sum('physical'))], ['Reserved', number_format($rows->sum('reserved')), 'info'], ['Available', number_format($rows->sum('available')), 'success'], ['Damaged', number_format($rows->sum('damaged')), 'warning'], ['Engineer-held', number_format($rows->sum('held')), 'primary']],
            'filters' => ['q' => ['Product', 'text', 'Name or SKU'], 'category_id' => ['Category', 'select', ParentCategory::orderBy('name')->pluck('name', 'id')], 'branch_id' => ['Branch', 'select', \App\Models\Branch::orderBy('name')->pluck('name', 'id')], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'level' => ['Show', 'select', ['low' => 'Low stock', 'out' => 'Out of stock', 'damaged' => 'With damaged units', 'held' => 'Held by engineers']]],
            'columns' => [
                'Product Name' => fn ($r) => self::link(route('stock.show', $r['product']->id), $r['product']->product_name), 'SKU' => fn ($r) => $r['product']->sku, 'Category' => fn ($r) => $r['product']->parentCategorie?->name ?? '—',
                'Warehouse / Branch' => fn ($r) => $r['warehouse'] ? $r['warehouse']->name.($r['warehouse']->branch ? ' · '.$r['warehouse']->branch->name : '') : 'Not recorded', 'Physical Stock' => fn ($r) => $r['physical'], 'Reserved Stock' => fn ($r) => $r['reserved'], 'Available Stock' => fn ($r) => $r['available'],
                'Damaged Stock' => fn ($r) => $r['damaged'], 'Engineer-held Stock' => fn ($r) => $r['held'], 'Last Updated' => fn ($r) => self::date($r['updated'], 'd M Y, h:i A'),
            ],
            'actions' => fn ($r) => [['Details', route('stock.show', $r['product']->id)], ['History', route('stock.history', array_filter(['product_id' => $r['product']->id, 'warehouse_id' => $r['warehouse_id']]))],
                $r['warehouse'] && PanelPermission::allowsRoute('stock-adjustments.create') ? ['Adjust', route('stock-adjustments.create', ['product_id' => $r['product']->id, 'warehouse_id' => $r['warehouse_id']])] : null],
        ]);
    }

    public function show(Product $product)
    {
        $rows = self::rows($product->id);
        $moves = StockMovement::with(['warehouse', 'staff'])->whereNotNull('warehouse_id')->where('product_id', $product->id)->latest('id')->limit(20)->get();

        return view('warehouse.module.show', [
            'heading' => $product->product_name, 'back' => route('stock.index'),
            'links' => [PanelPermission::allowsRoute('stock-adjustments.create') ? ['Stock Adjustment', route('stock-adjustments.create', ['product_id' => $product->id])] : null, ['Full history', route('stock.history', ['product_id' => $product->id])], PanelPermission::allowsRoute('serials.index') && $product->isSerialized() ? ['Serial numbers', route('serials.index', ['product_id' => $product->id])] : null],
            'facts' => ['SKU' => $product->sku, 'Type' => Product::TYPES[$product->product_type], 'Unit' => $product->unit, 'Total Stock' => $product->stock_quantity, 'Reserved' => $rows->sum('reserved'), 'Available' => $rows->sum('available'), 'In transit' => StockFigures::inTransit()[$product->id] ?? 0, 'Damaged' => $rows->sum('damaged'), 'With engineers' => $rows->sum('held'), 'Low-stock level' => $product->alertLevel()],
            'tables' => [
                ['Stock by warehouse', ['Warehouse / Branch', 'Physical', 'Reserved', 'Available', 'Damaged', 'Engineer-held'], $rows->map(fn ($r) => [$r['warehouse'] ? $r['warehouse']->name.($r['warehouse']->branch ? ' · '.$r['warehouse']->branch->name : '') : 'Not recorded', $r['physical'], $r['reserved'], $r['available'], $r['damaged'], $r['held']])],
                ['Latest movements', ['Date', 'Warehouse', 'Movement', 'Quantity', 'Before', 'After', 'By', 'Note'], $moves->map(fn ($m) => [$m->created_at->format('d M Y, h:i A'), $m->warehouse?->name, $m->typeLabel(), $m->quantity, $m->stock_before, $m->stock_after, self::person($m->staff), $m->notes])],
            ],
        ]);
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
            'columns' => ['Date' => fn ($m) => $m->created_at->format('d M Y, h:i A'), 'Product' => fn ($m) => $m->product?->product_name ?? '—', 'SKU' => fn ($m) => $m->product?->sku ?? '—', 'Warehouse' => fn ($m) => $m->warehouse?->name, 'Movement' => fn ($m) => $m->typeLabel(),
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
