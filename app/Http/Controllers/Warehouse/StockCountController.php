<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\ParentCategory;
use App\Models\StockCount;
use App\Services\Warehouse\StockCountService;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Stock reconciliation: count a warehouse, compare with the system, correct the differences after approval. */
class StockCountController extends Controller
{
    use Listing;

    public function __construct(private StockCountService $service) {}

    public function index(Request $request)
    {
        $status = $request->input('status');
        $may = PanelPermission::allowsRoute('stock-counts.edit');

        return $this->listing($request, [
            'title' => 'Stock Count', 'subtitle' => 'Count what is on the shelf, compare it with the system, and correct the differences after approval.', 'export' => 'stock-counts', 'buttons' => [['New Stock Count', route('stock-counts.create'), 'stock-counts.create'], ['Stock Adjustments', route('stock-adjustments.index'), 'stock-adjustments.index']],
            'rows' => StockCount::with(['warehouse', 'creator', 'decider'])->withCount(['items', 'items as counted_count' => fn ($q) => $q->whereNotNull('counted_quantity'), 'items as different_count' => fn ($q) => self::different($q)])
                ->when(is_string($status) && isset(StockCount::STATUSES[$status]), fn ($q) => $q->where('status', $status))->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))->latest('id'),
            'filters' => ['status' => ['Status', 'select', array_map(fn ($s) => $s[0], StockCount::STATUSES)], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)]],
            'columns' => ['Number' => fn ($c) => self::link(route('stock-counts.show', $c->id), $c->count_number), 'Date' => fn ($c) => self::date($c->created_at), 'Warehouse' => fn ($c) => $c->warehouse?->name, 'Products' => fn ($c) => $c->scope ?? 'All', 'Counted' => fn ($c) => "{$c->counted_count} of {$c->items_count}", 'With difference' => fn ($c) => $c->different_count,
                'Started by' => fn ($c) => self::person($c->creator), 'Decided by' => fn ($c) => self::person($c->decider), 'Status' => fn ($c) => self::badge(StockCount::STATUSES, $c->status)],
            'actions' => fn ($c) => [$c->status === 'draft' && $may ? ['Enter counts', route('stock-counts.edit', $c->id)] : null, [$c->status === 'pending' ? 'Review' : 'View', route('stock-counts.show', $c->id)]],
        ]);
    }

    public function create(Request $request)
    {
        return view('warehouse.module.form', [
            'title' => 'New Stock Count', 'subtitle' => 'Lists every product recorded in the warehouse, so you can enter what is really there. Avoid moving stock while you count.', 'back' => route('stock-counts.index'), 'action' => route('stock-counts.store'), 'submit' => 'Start counting',
            'fields' => [
                'warehouse_id' => ['label' => 'Warehouse / Branch', 'type' => 'select', 'options' => self::warehouses(), 'value' => $request->integer('warehouse_id') ?: null, 'required' => true],
                'category_id' => ['label' => 'Category', 'type' => 'select', 'options' => self::categories(), 'hint' => 'Leave empty to count all products.'],
                'remarks' => ['label' => 'Remarks', 'type' => 'textarea', 'rows' => 2, 'col' => 'col-12'],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['warehouse_id' => 'required|integer|exists:warehouses,id', 'category_id' => 'nullable|integer|exists:parent_categories,id', 'remarks' => 'nullable|string|max:1000']);
        $category = $d['category_id'] ?? null;

        return $this->step(fn () => $this->service->start((int) $d['warehouse_id'], $category ? (int) $category : null, $category ? ParentCategory::whereKey($category)->value('name') : null, $d['remarks'] ?? null), fn ($c) => "{$c->count_number} started.", fn ($c) => route('stock-counts.edit', $c->id));
    }

    public function edit(Request $request, StockCount $count)
    {
        if ($count->status !== 'draft') {
            return redirect()->route('stock-counts.show', $count->id);
        }
        $q = self::like($request);
        $items = $count->items()->with('product')->join('products', 'products.id', '=', 'stock_count_items.product_id')->select('stock_count_items.*')
            ->when($q, fn ($x) => $x->where(fn ($w) => $w->where('products.product_name', 'like', $q)->orWhere('products.sku', 'like', $q)))
            ->when($request->input('show') === 'left', fn ($x) => $x->whereNull('counted_quantity'))
            ->orderBy('products.product_name')->orderBy('stock_count_items.id')->paginate(50)->withQueryString();

        return view('warehouse.stock-counts.edit', [
            'count' => $count->load('warehouse'), 'items' => $items, 'total' => $count->items()->count(), 'done' => $count->items()->whereNotNull('counted_quantity')->count(),
            'now' => self::stockNow($count, $items->pluck('product_id')->all()),
            'others' => array_diff_key(self::products(), array_flip($count->items()->pluck('product_id')->all())),
        ]);
    }

    public function update(Request $request, StockCount $count)
    {
        $d = $request->validate(['items' => 'required|array|max:50', 'items.*.counted' => 'nullable|integer|min:0|max:1000000', 'items.*.serials' => 'nullable|string|max:50000', 'items.*.note' => 'nullable|string|max:255', 'items.*.again' => 'nullable|boolean'],
            ['items.*.counted.*' => 'A count must be a whole number, 0 or more.']);
        $review = $request->input('then') === 'review';

        return $this->step(fn () => $this->service->save($count, $d['items']), 'Counts saved.', fn () => $review ? route('stock-counts.show', $count->id) : url()->previous(route('stock-counts.edit', $count->id)));
    }

    public function addProduct(Request $request, StockCount $count)
    {
        $d = $request->validate(['product_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('products', 'id')->whereNull('deleted_at')]]);

        return $this->step(fn () => $this->service->add($count, (int) $d['product_id']), 'Product added. Enter its count.', fn () => route('stock-counts.edit', ['count' => $count->id, 'q' => \App\Models\Product::whereKey($d['product_id'])->value('sku')]));
    }

    public function show(Request $request, StockCount $count)
    {
        $count->load(['warehouse', 'creator', 'submitter', 'decider', 'items.product', 'adjustments']);
        $items = $count->items->sortBy(fn ($i) => mb_strtolower((string) $i->product?->product_name))->values();
        $signed = fn (?int $n) => $n === null ? 'Not counted' : ($n > 0 ? '+'.$n : (string) $n);
        if ($request->input('export') === 'excel') {
            return $this->excel($count->count_number, ['Product' => fn ($i) => $i->product?->product_name, 'SKU' => fn ($i) => $i->product?->sku, 'System' => fn ($i) => $i->system_quantity, 'Counted' => fn ($i) => $i->counted_quantity, 'Difference' => fn ($i) => $i->difference() ?? 'Not counted',
                'Missing serials' => fn ($i) => implode(', ', $i->missing_serials ?? []), 'New serials' => fn ($i) => implode(', ', $i->new_serials ?? []), 'Note' => fn ($i) => $i->note], $items);
        }
        $different = $items->filter->needsCorrection();
        $left = $items->whereNull('counted_quantity');
        $matched = $items->count() - $different->count() - $left->count();
        $now = self::stockNow($count, $different->pluck('product_id')->all());
        $open = in_array($count->status, StockCount::OPEN, true);
        $may = fn (string $r) => PanelPermission::allowsRoute('stock-counts.'.$r);
        $value = $different->sum(fn ($i) => $i->difference() * (float) $i->product?->cost_price);

        $forms = [];
        if ($count->status === 'draft' && $may('submit') && $left->count() < $items->count()) {
            $forms[] = ['title' => 'Send for approval', 'text' => 'Stock changes only after someone else approves.', 'action' => route('stock-counts.submit', $count->id), 'fields' => $left->isEmpty() ? [] : ['partial' => ['type' => 'checkbox', 'label' => "Leave {$left->count()} uncounted product(s) unchanged"]], 'submit' => 'Send for approval'];
        }
        if ($count->status === 'pending' && $may('decide')) {
            $url = route('stock-counts.decide', $count->id);
            $forms[] = ['title' => 'Approve', 'text' => $different->count().' product(s) will be corrected.', 'action' => $url, 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'approve'], 'note' => ['label' => 'Note', 'maxlength' => 400]], 'submit' => 'Approve and update stock', 'color' => 'success'];
            $forms[] = ['title' => 'Send back', 'text' => 'Products with a difference must be counted again.', 'action' => $url, 'fields' => ['decision' => ['type' => 'hidden', 'value' => 'recount'], 'note' => ['label' => 'Reason', 'required' => true, 'maxlength' => 400]], 'submit' => 'Send back for recount', 'color' => 'outline-danger'];
        }
        if ($open && $may('cancel')) {
            $forms[] = ['title' => 'Cancel this count', 'text' => 'Stock stays as it is.', 'action' => route('stock-counts.cancel', $count->id), 'fields' => [], 'submit' => 'Cancel count', 'color' => 'outline-secondary'];
        }

        $tables = [['Differences', ['Product', 'SKU', 'System when counted', 'Counted', 'Difference', $open ? 'System now' : 'Stock today', 'Missing serials', 'New serials', 'Note'], $different->map(fn ($i) => [$i->product?->product_name, $i->product?->sku, $i->system_quantity, $i->counted_quantity, $signed($i->difference()), $now[$i->product_id] ?? 0, implode(', ', $i->missing_serials ?? []), implode(', ', $i->new_serials ?? []), $i->note])->all()]];
        if ($left->isNotEmpty()) {
            $tables[] = ['Not counted', ['Product', 'SKU', 'System'], $left->map(fn ($i) => [$i->product?->product_name, $i->product?->sku, $i->system_quantity])->all()];
        }
        if ($count->adjustments->isNotEmpty()) {
            $names = $items->pluck('product.product_name', 'product_id');
            $tables[] = ['Stock corrections made', ['Adjustment', 'Product', 'Change'], $count->adjustments->map(fn ($a) => [self::link(route('stock-adjustments.show', $a->id), $a->adjustment_number), $names[$a->product_id] ?? '', ($a->type === 'increase' ? '+' : '-').$a->quantity])->all()];
        }

        return view('warehouse.module.show', [
            'heading' => $count->count_number, 'status' => self::badge(StockCount::STATUSES, $count->status), 'back' => route('stock-counts.index'),
            'links' => [$count->status === 'draft' && $may('edit') ? ['Enter counts', route('stock-counts.edit', $count->id)] : null, ['Excel', route('stock-counts.show', ['count' => $count->id, 'export' => 'excel'])]],
            'facts' => ['Warehouse' => $count->warehouse?->name, 'Products' => $count->scope ?? 'All', 'Matched' => (string) $matched, 'With difference' => (string) $different->count(), 'Not counted' => (string) $left->count(), 'Value of differences (at cost)' => self::money($value),
                'Started by' => self::person($count->creator).', '.self::date($count->created_at), 'Sent by' => $count->submitted_at ? self::person($count->submitter).', '.self::date($count->submitted_at) : null, ($count->status === 'draft' ? 'Sent back by' : 'Decided by') => $count->decided_at ? self::person($count->decider).', '.self::date($count->decided_at) : null, 'Decision note' => $count->decision_note, 'Remarks' => $count->remarks],
            'tables' => $tables, 'forms' => $forms,
        ]);
    }

    public function submit(Request $request, StockCount $count)
    {
        return $this->step(fn () => $this->service->submit($count, $request->boolean('partial')), 'Sent for approval. Stock is not changed yet.', fn () => route('stock-counts.show', $count->id));
    }

    public function decide(Request $request, StockCount $count)
    {
        $d = $request->validate(['decision' => 'required|in:approve,recount', 'note' => 'nullable|string|max:400|required_if:decision,recount'], ['note.required_if' => 'Say what must be counted again.']);

        return $this->step(fn () => $this->service->decide($count, $d['decision'] === 'approve', $d['note'] ?? null), $d['decision'] === 'approve' ? 'Approved. Stock is updated.' : 'Sent back for a recount. Stock is not changed.');
    }

    public function cancel(StockCount $count)
    {
        return $this->step(fn () => $this->service->cancel($count), 'Stock count cancelled. Stock is not changed.');
    }

    /** Query form of StockCountItem::needsCorrection(). */
    private static function different($q)
    {
        return $q->whereNotNull('counted_quantity')->where(fn ($w) => $w->whereColumn('counted_quantity', '!=', 'system_quantity')->orWhereNotNull('missing_serials')->orWhereNotNull('new_serials'));
    }

    /** @return array<int,int> product => units now in the counted warehouse */
    private static function stockNow(StockCount $count, array $productIds): array
    {
        return DB::table('warehouse_stocks')->where('warehouse_id', $count->warehouse_id)->whereIn('product_id', $productIds)->pluck('quantity', 'product_id')->all();
    }
}
