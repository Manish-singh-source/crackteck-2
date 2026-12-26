<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\VendorPurchaseOrder;
use App\Services\Warehouse\GrnService;
use App\Services\Warehouse\StockFigures;
use App\Support\RequestDate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Stock, purchase, ageing and valuation reports. */
class ReportController extends Controller
{
    use Listing;

    private const AGES = ['0–30 days' => 30, '31–60 days' => 60, '61–90 days' => 90, '91–180 days' => 180, 'Over 180 days' => PHP_INT_MAX];

    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $report = in_array($request->input('report'), ['purchase', 'ageing', 'valuation'], true) ? $request->input('report') : 'stock';
        $tabs = [];
        foreach (['stock' => 'Stock Report', 'purchase' => 'Purchase Report', 'ageing' => 'Stock Ageing', 'valuation' => 'Stock Valuation'] as $k => $label) {
            $tabs[] = [$label, route('warehouse-reports.index', ['report' => $k]), $k === $report];
        }

        return $this->listing($request, ['title' => 'Warehouse Reports', 'tabs' => $tabs, 'export' => "{$report}-report"] + $this->{$report}($request));
    }

    /** Products chosen by the common filters. */
    private function products(Request $request)
    {
        $like = self::like($request);

        return Product::with(['parentCategorie', 'brand'])->whereNull('deleted_at')->when($request->integer('category_id'), fn ($q, $v) => $q->where('parent_category_id', $v))->when($request->integer('brand_id'), fn ($q, $v) => $q->where('brand_id', $v))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('product_name', 'like', $like)->orWhere('sku', 'like', $like)))->orderBy('product_name');
    }

    private static function productFilters(): array
    {
        return ['q' => ['Product', 'text', 'Name or SKU'], 'category_id' => ['Category', 'select', \App\Models\ParentCategory::orderBy('name')->pluck('name', 'id')], 'brand_id' => ['Brand', 'select', \App\Models\Brand::orderBy('name')->pluck('name', 'id')]];
    }

    private function stock(Request $request): array
    {
        $figures = StockController::rows()->groupBy(fn ($r) => $r['product']->id);
        $transit = StockFigures::inTransit();
        $rows = $this->products($request)->get()->map(function ($p) use ($figures, $transit) {
            $g = $figures->get($p->id, collect());

            return ['p' => $p] + collect(['physical', 'reserved', 'available', 'damaged', 'held'])->mapWithKeys(fn ($k) => [$k => (int) $g->sum($k)])->all() + ['transit' => (int) ($transit[$p->id] ?? 0)];
        });

        return [
            'subtitle' => 'Stock of every product in all warehouses and branches together.', 'rows' => $rows, 'filters' => self::productFilters(),
            'cards' => [['Physical', $rows->sum('physical')], ['Available', $rows->sum('available'), 'success'], ['In transit', $rows->sum('transit'), 'primary'], ['Damaged', $rows->sum('damaged'), 'warning'], ['Engineer-held', $rows->sum('held'), 'info']],
            'columns' => ['Product' => fn ($r) => $r['p']->product_name, 'SKU' => fn ($r) => $r['p']->sku, 'Category' => fn ($r) => $r['p']->parentCategorie?->name, 'Brand' => fn ($r) => $r['p']->brand?->name, 'Unit' => fn ($r) => $r['p']->unit, 'Physical' => fn ($r) => $r['physical'], 'Reserved' => fn ($r) => $r['reserved'], 'Available' => fn ($r) => $r['available'],
                'In transit' => fn ($r) => $r['transit'], 'Damaged' => fn ($r) => $r['damaged'], 'Engineer-held' => fn ($r) => $r['held'], 'Minimum' => fn ($r) => $r['p']->alertLevel(), 'Level' => fn ($r) => $r['p']->status !== 'active' ? 'Inactive' : ['out_of_stock' => 'Out of stock', 'low_stock' => 'Low stock', 'in_stock' => 'In stock'][Product::stockStatusFor($r['physical'], $r['p']->alertLevel())]],
        ];
    }

    private function purchase(Request $request): array
    {
        [$from, $to, $vendor] = [RequestDate::get($request, 'from'), RequestDate::get($request, 'to'), $request->integer('vendor_id') ?: null];
        $grn = app(GrnService::class);
        $numbers = PurchaseOrder::pluck('po_number')->flip();
        $row = function ($s, bool $po) use ($grn) {
            $l = $grn->lines($s);
            $gst = $po ? (float) $s->tax_amount : (float) $s->items->sum('tax_amount');
            $total = (float) ($po ? $s->total_amount : $s->po_amount);

            return ['type' => $po ? 'Purchase order' : 'Direct purchase', 'number' => $po ? $s->po_number : $s->invoice_number, 'url' => route($po ? 'purchases.orders.show' : 'purchases.direct.show', $s->id), 'date' => Carbon::parse($po ? $s->po_date : $s->purchase_date), 'vendor' => $s->vendor?->displayName(),
                'ordered' => $l->sum('ordered'), 'accepted' => $l->sum('accepted'), 'pending' => $po && in_array($s->status, ['closed', 'cancelled'], true) ? 0 : $l->sum('pending'), 'gst' => $gst, 'total' => $total];
        };
        $dates = fn ($q, $col) => $q->when($vendor, fn ($w) => $w->where('vendor_id', $vendor))->when($from, fn ($w) => $w->whereDate($col, '>=', $from))->when($to, fn ($w) => $w->whereDate($col, '<=', $to));
        // An invoice entered against a purchase order is the same purchase: only the order is counted.
        $rows = $dates(PurchaseOrder::with('vendor')->whereNotIn('status', ['draft', 'cancelled']), 'po_date')->get()->map(fn ($o) => $row($o, true))
            ->concat($dates(VendorPurchaseOrder::with(['vendor', 'items'])->whereNull('deleted_at')->whereNotIn('po_status', ['rejected', 'cancelled']), 'purchase_date')->get()->reject(fn ($b) => $b->po_number && $numbers->has($b->po_number))->map(fn ($b) => $row($b, false)))
            ->sortByDesc('date')->values();

        return [
            'subtitle' => 'Submitted purchase orders and direct purchases, with what has arrived.', 'rows' => $rows, 'filters' => ['vendor_id' => ['Vendor', 'select', self::vendors()], 'from' => ['From', 'date'], 'to' => ['To', 'date']],
            'cards' => [['Purchases', $rows->count()], ['Purchase value', self::money($rows->sum('total')), 'success'], ['Units received', $rows->sum('accepted'), 'info'], ['Units to come', $rows->sum('pending'), 'warning']],
            'columns' => ['Date' => fn ($r) => self::date($r['date']), 'Type' => fn ($r) => $r['type'], 'Number' => fn ($r) => self::link($r['url'], $r['number']), 'Vendor' => fn ($r) => $r['vendor'], 'Ordered' => fn ($r) => $r['ordered'] ?: '—', 'Received' => fn ($r) => $r['accepted'], 'To come' => fn ($r) => $r['pending'], 'GST (₹)' => fn ($r) => round($r['gst'], 2), 'Total (₹)' => fn ($r) => round($r['total'], 2)],
        ];
    }

    private function ageing(Request $request): array
    {
        $products = $this->products($request)->where('stock_quantity', '>', 0)->get();
        // First in, first out: what is left came in with the latest receipts. Transfers do not make stock younger.
        $in = StockMovement::whereNotNull('warehouse_id')->whereIn('product_id', $products->modelKeys())->whereColumn('stock_after', '>', 'stock_before')->whereNotIn('movement_type', ['transfer_in', 'engineer_return', 'damage_restored'])->latest('id')->get(['product_id', 'created_at', DB::raw('stock_after - stock_before as q')])->groupBy('product_id');
        $rows = $products->map(function ($p) use ($in) {
            $left = (int) $p->stock_quantity;
            $row = ['p' => $p, 'oldest' => 0, 'value' => $left * (float) $p->cost_price] + array_fill_keys(array_keys(self::AGES), 0);
            $layers = $in->get($p->id, collect())->map(fn ($m) => [(int) $m->q, $m->created_at])->push([PHP_INT_MAX, $p->created_at ?? now()]);
            foreach ($layers as [$q, $date]) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, $q);
                $days = (int) $date->diffInDays(now());
                foreach (self::AGES as $label => $max) {
                    if ($days <= $max) {
                        $row[$label] += $take;
                        break;
                    }
                }
                $row['oldest'] = max($row['oldest'], $days);
                $left -= $take;
            }

            return $row;
        })->sortByDesc('oldest')->values();

        return [
            'subtitle' => 'How long the stock has been in the warehouses, first in first out.', 'rows' => $rows, 'filters' => self::productFilters(),
            'cards' => collect(self::AGES)->map(fn ($m, $label) => [$label, $rows->sum($label)])->values()->all(),
            'columns' => ['Product' => fn ($r) => $r['p']->product_name, 'SKU' => fn ($r) => $r['p']->sku, 'Category' => fn ($r) => $r['p']->parentCategorie?->name, 'In stock' => fn ($r) => (int) $r['p']->stock_quantity]
                + collect(self::AGES)->map(fn ($m, $label) => fn ($r) => $r[$label])->all() + ['Oldest (days)' => fn ($r) => $r['oldest'], 'Value (₹)' => fn ($r) => round($r['value'], 2)],
            'note' => 'Stock without a recorded receipt is counted from the day the product was created.',
        ];
    }

    private function valuation(Request $request): array
    {
        $warehouse = $request->integer('warehouse_id') ?: null;
        $figures = StockController::rows()->when($warehouse, fn ($c) => $c->where('warehouse_id', $warehouse))->groupBy(fn ($r) => $r['product']->id);
        $rows = $this->products($request)->get()->map(function ($p) use ($figures) {
            $g = $figures->get($p->id, collect());
            $cost = (float) $p->cost_price;

            return ['p' => $p, 'qty' => (int) $g->sum('physical'), 'cost' => $cost, 'value' => $g->sum('physical') * $cost, 'sale' => $g->sum('physical') * (float) $p->selling_price, 'held' => $g->sum('held') * $cost, 'damaged' => $g->sum('damaged') * $cost];
        })->filter(fn ($r) => $r['qty'] || $r['held'] || $r['damaged'])->values();

        return [
            'subtitle' => 'Value of the stock at the product cost price, without GST.', 'rows' => $rows, 'filters' => self::productFilters() + ['warehouse_id' => ['Warehouse', 'select', self::warehouses(false)]],
            'cards' => [['Units', number_format($rows->sum('qty'))], ['Stock value', self::money($rows->sum('value')), 'success'], ['At selling price', self::money($rows->sum('sale')), 'info'], ['With engineers', self::money($rows->sum('held')), 'primary'], ['Damaged', self::money($rows->sum('damaged')), 'warning']],
            'columns' => ['Product' => fn ($r) => $r['p']->product_name, 'SKU' => fn ($r) => $r['p']->sku, 'Category' => fn ($r) => $r['p']->parentCategorie?->name, 'Quantity' => fn ($r) => $r['qty'], 'Cost Price (₹)' => fn ($r) => round($r['cost'], 2), 'Stock Value (₹)' => fn ($r) => round($r['value'], 2), 'At Selling Price (₹)' => fn ($r) => round($r['sale'], 2), 'With Engineers (₹)' => fn ($r) => round($r['held'], 2), 'Damaged (₹)' => fn ($r) => round($r['damaged'], 2)],
        ];
    }
}
