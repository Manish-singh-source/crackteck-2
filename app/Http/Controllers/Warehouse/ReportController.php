<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\DamagedStock;
use App\Models\Branch;
use App\Models\EngineerStock;
use App\Models\Installation;
use App\Models\InvoiceItem;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\PurchaseOrder;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Models\StockDelivery;
use App\Models\StockDeliveryItem;
use App\Models\StockMovement;
use App\Models\StockReceiptItem;
use App\Models\StockReturn;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\VendorPurchaseOrder;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Models\Warranty;
use App\Services\Warehouse\GrnService;
use App\Services\Warehouse\InvoiceStock;
use App\Services\Warehouse\LowStock;
use App\Services\Warehouse\PartUsage;
use App\Services\Warehouse\SerialHistory;
use App\Services\Warehouse\StockFigures;
use App\Support\RequestDate;
use App\Support\RequestText;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** All warehouse reports. Every report uses the same filters, as far as they apply to it. */
class ReportController extends Controller
{
    use Listing;

    public const REPORTS = [
        'stock' => 'Current Stock', 'branches' => 'Branch-wise Stock', 'warehouses' => 'Warehouse-wise Stock', 'racks' => 'Rack-wise Stock', 'low' => 'Low Stock', 'serials' => 'Serial Numbers', 'grn' => 'GRN', 'purchase' => 'Purchase', 'movements' => 'Stock Movement', 'transfers' => 'Stock Transfer', 'engineers' => 'Engineer Stock',
        'parts' => 'Spare Parts Usage', 'holding' => 'Engineer Stock in Hand', 'sales' => 'Sales Serial', 'deliveries' => 'Delivery', 'installations' => 'Installation', 'returns' => 'Returns', 'damaged' => 'Damaged Stock', 'scrap' => 'Scrap', 'warranty' => 'Warranty', 'ageing' => 'Stock Ageing', 'valuation' => 'Stock Valuation', 'opening' => 'Opening Stock Value',
    ];

    private const AGES = ['0–30 days' => 30, '31–60 days' => 60, '61–90 days' => 90, '91–180 days' => 180, 'Over 180 days' => PHP_INT_MAX];

    private const PRODUCT = ['product', 'category', 'brand'];

    private const PLACE = ['branch', 'warehouse'];

    public function index(Request $request)
    {
        RequestText::clean($request);
        $report = isset(self::REPORTS[$request->input('report')]) ? $request->input('report') : 'stock';
        $tabs = [];
        foreach (self::REPORTS as $k => $label) {
            $tabs[] = [$label, route('warehouse-reports.index', ['report' => $k]), $k === $report];
        }

        return $this->listing($request, $this->{$report.'Report'}($request) + ['title' => self::REPORTS[$report].' Report', 'tabs' => $tabs, 'pills' => true, 'export' => "{$report}-report"]);
    }

    // ------------------------------------------------------------ filters

    /** @param  string[]  $use */
    private static function filters(array $use, array $status = []): array
    {
        $all = [
            'from' => fn () => ['Date From', 'date'], 'to' => fn () => ['Date To', 'date'], 'branch' => fn () => ['Branch', 'select', Branch::orderBy('name')->pluck('name', 'id')], 'warehouse' => fn () => ['Warehouse', 'select', self::warehouses(false)], 'product' => fn () => ['Product', 'select', self::products()],
            'category' => fn () => ['Category', 'select', self::categories()], 'brand' => fn () => ['Brand', 'select', self::brands()], 'vendor' => fn () => ['Vendor', 'select', self::vendors()], 'engineer' => fn () => ['Engineer', 'select', self::engineers()], 'serial' => fn () => ['Serial Number', 'text', 'SRB or manufacturer'],
        ];
        $out = [];
        foreach (array_keys($all) as $k) {
            if (in_array($k, $use, true)) {
                $out[in_array($k, ['from', 'to', 'serial'], true) ? $k : "{$k}_id"] = $all[$k]();
            }
        }

        return $out + ($status ? ['status' => ['Status', 'select', $status]] : []);
    }

    /** Condition on a column of the row itself ("col") or of a related record ("relation.col"). */
    private static function on($q, string $path, Closure $condition)
    {
        $dot = strrpos($path, '.');

        return $dot === false ? $condition($q, $path) : $q->whereHas(substr($path, 0, $dot), fn ($w) => $condition($w, substr($path, $dot + 1)));
    }

    /**
     * Apply the filters the user chose. $at: filter => column path. 'warehouse' may list several columns
     * (either one matches); 'serial' names the relation to the unit ('' when the row is the unit).
     */
    private static function apply(Request $r, $q, array $at)
    {
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            if (isset($at['date']) && ($day = RequestDate::get($r, $key))) {
                self::on($q, $at['date'], fn ($w, $c) => $w->whereDate($c, $op, $day));
            }
        }
        if (isset($at['warehouse']) && ($places = self::places($r)) !== null) {
            $q->where(function ($w) use ($at, $places) {
                foreach ((array) $at['warehouse'] as $path) {
                    $w->orWhere(fn ($x) => self::on($x, $path, fn ($y, $c) => $y->whereIn($c, $places)));
                }
            });
        }
        if (isset($at['product'])) {
            if ($id = $r->integer('product_id')) {
                self::on($q, $at['product'], fn ($w, $c) => $w->where($c, $id));
            }
            if ($r->integer('category_id') || $r->integer('brand_id')) {
                self::on($q, $at['product'], fn ($w, $c) => $w->whereIn($c, self::productsOf($r)->select('id')));
            }
        }
        foreach (['vendor', 'engineer'] as $k) {
            if (isset($at[$k]) && ($id = $r->integer("{$k}_id"))) {
                self::on($q, $at[$k], fn ($w, $c) => $w->where($c, $id));
            }
        }
        if (isset($at['serial']) && ($like = self::like($r, 'serial'))) {
            $match = fn ($w) => $w->where(fn ($x) => $x->where('auto_generated_serial', 'like', $like)->orWhere('manual_serial', 'like', $like));
            $at['serial'] === '' ? $match($q) : $q->whereHas($at['serial'], $match);
        }

        return $q;
    }

    /** Warehouses chosen by warehouse and branch, or null when neither is chosen. */
    private static function places(Request $r): ?array
    {
        [$branch, $warehouse] = [$r->integer('branch_id'), $r->integer('warehouse_id')];

        return $branch || $warehouse ? Warehouse::when($branch, fn ($q) => $q->where('branch_id', $branch))->when($warehouse, fn ($q) => $q->whereKey($warehouse))->pluck('id')->all() : null;
    }

    private static function productsOf(Request $r)
    {
        return Product::query()->when($r->integer('product_id'), fn ($q, $v) => $q->whereKey($v))->when($r->integer('category_id'), fn ($q, $v) => $q->where('parent_category_id', $v))->when($r->integer('brand_id'), fn ($q, $v) => $q->where('brand_id', $v));
    }

    private function catalogue(Request $r)
    {
        return self::productsOf($r)->with(['parentCategorie', 'brand'])->whereNull('deleted_at')->orderBy('product_name');
    }

    /** Stock per product and warehouse, filtered. */
    private function stockRows(Request $r): Collection
    {
        $places = self::places($r);
        $products = $r->integer('product_id') || $r->integer('category_id') || $r->integer('brand_id') ? self::productsOf($r)->pluck('id')->flip() : null;

        return StockController::rows()->filter(fn ($x) => ($places === null || in_array($x['warehouse_id'], $places)) && ($products === null || $products->has($x['product']->id)))->values();
    }

    private static function statuses(array $map): array
    {
        return array_map(fn ($s) => is_array($s) ? $s[0] : $s, $map);
    }

    /** Status chosen by the user, when it is one of $allowed. */
    private static function status(Request $r, array $allowed): ?string
    {
        $s = $r->input('status');

        return is_string($s) && isset($allowed[$s]) ? $s : null;
    }

    private static function unit(?ProductSerial $s): mixed
    {
        return $s ? (\App\Support\PanelPermission::allowsRoute('track-product.show') ? self::link(route('track-product.show', $s->id), $s->final_serial) : $s->final_serial) : '—';
    }

    // ------------------------------------------------------------ stock

    private const FIGURES = ['Physical' => 'physical', 'Reserved' => 'reserved', 'Available' => 'available', 'Damaged / Quarantine' => 'damaged', 'Engineer-held' => 'held'];

    private static function figures(): array
    {
        return array_map(fn ($k) => fn ($r) => $r[$k], self::FIGURES);
    }

    private static function totals(Collection $rows): array
    {
        return [['Physical', $rows->sum('physical')], ['Reserved', $rows->sum('reserved'), 'info'], ['Available', $rows->sum('available'), 'success'], ['Damaged / Quarantine', $rows->sum('damaged'), 'warning'], ['Engineer-held', $rows->sum('held'), 'primary']];
    }

    private static function sums(Collection $g): array
    {
        return array_map(fn ($k) => (int) $g->sum($k), array_combine(self::FIGURES, self::FIGURES));
    }

    private function stockReport(Request $r): array
    {
        $figures = $this->stockRows($r)->groupBy(fn ($x) => $x['product']->id);
        $transit = StockFigures::inTransit();
        $low = LowStock::rows()->whereNull('warehouse')->keyBy(fn ($x) => $x['product']->id);
        $rows = $this->catalogue($r)->get()->map(fn ($p) => ['p' => $p, 'transit' => (int) ($transit[$p->id] ?? 0), 'level' => $p->status !== 'active' ? 'inactive' : ($low[$p->id]['status'] ?? 'in')] + self::sums($figures->get($p->id, collect())))
            ->when(self::places($r) !== null, fn ($c) => $c->filter(fn ($x) => $figures->has($x['p']->id)));
        $levels = StockController::LEVELS + ['inactive' => ['Inactive', 'secondary']];
        if ($s = self::status($r, $levels)) {
            $rows = $rows->where('level', $s);
        }

        return [
            'subtitle' => 'Stock of every product, all chosen warehouses together.', 'rows' => $rows->values(), 'filters' => self::filters([...self::PLACE, ...self::PRODUCT], self::statuses($levels)), 'cards' => self::totals($rows),
            'columns' => ['Product' => fn ($x) => $x['p']->product_name, 'SKU' => fn ($x) => $x['p']->sku, 'Category' => fn ($x) => $x['p']->parentCategorie?->name, 'Brand' => fn ($x) => $x['p']->brand?->name, 'Unit' => fn ($x) => $x['p']->unit] + self::figures() + ['In transit' => fn ($x) => $x['transit'], 'Minimum' => fn ($x) => $x['p']->alertLevel(), 'Status' => fn ($x) => self::badge($levels, $x['level'])],
        ];
    }

    private function branchesReport(Request $r): array
    {
        $rows = $this->stockRows($r)->groupBy(fn ($x) => $x['product']->id.':'.(int) $x['warehouse']?->branch_id)->map(fn ($g) => ['product' => $g[0]['product'], 'branch' => $g[0]['warehouse']?->branch?->name ?? 'No branch'] + self::sums($g))->sortBy(fn ($x) => $x['branch'].'|'.mb_strtolower($x['product']->product_name))->values();

        return ['subtitle' => 'Stock of every product per branch.', 'rows' => $rows, 'filters' => self::filters(['branch', ...self::PRODUCT]), 'cards' => self::totals($rows), 'columns' => ['Branch' => fn ($x) => $x['branch'], 'Product' => fn ($x) => $x['product']->product_name, 'SKU' => fn ($x) => $x['product']->sku] + self::figures()];
    }

    private function warehousesReport(Request $r): array
    {
        $rows = $this->stockRows($r)->when(self::status($r, StockController::LEVELS), fn ($c, $s) => $c->where('status', $s))->sortBy(fn ($x) => ($x['warehouse']?->name ?? '').'|'.mb_strtolower($x['product']->product_name))->values();

        return ['subtitle' => 'Stock in each warehouse.', 'rows' => $rows, 'filters' => self::filters([...self::PLACE, ...self::PRODUCT], self::statuses(StockController::LEVELS)), 'cards' => self::totals($rows),
            'columns' => ['Warehouse' => fn ($x) => $x['warehouse']?->name ?? 'Not recorded', 'Branch' => fn ($x) => $x['warehouse']?->branch?->name ?? '—', 'Product' => fn ($x) => $x['product']->product_name, 'SKU' => fn ($x) => $x['product']->sku] + self::figures() + ['Minimum' => fn ($x) => $x['minimum'], 'Status' => fn ($x) => self::badge(StockController::LEVELS, $x['status'])]];
    }

    private function racksReport(Request $r): array
    {
        $places = self::places($r);
        $products = $this->catalogue($r)->get()->keyBy('id');
        $all = WarehouseRack::with('warehouse')->get()->keyBy('id');
        $rows = StockController::racksOf(null)->filter(fn ($x) => $products->has($x->product_id) && ($places === null || in_array($x->warehouse_id, $places)))->map(fn ($x) => ['rack' => $all[$x->rack_id], 'product' => $products[$x->product_id], 'units' => (int) $x->units, 'place' => $x->label, 'warehouse' => $x->warehouse])->sortBy(fn ($x) => $x['warehouse'].'|'.$x['place'])->values();
        $physical = $this->stockRows($r)->sum('physical');

        return ['subtitle' => 'Stock in each rack and bin.', 'rows' => $rows, 'filters' => self::filters([...self::PLACE, ...self::PRODUCT]), 'cards' => [['Racks used', $rows->pluck('rack.id')->unique()->count()], ['Units in racks', $rows->sum('units'), 'success'], ['Units without a rack', max(0, $physical - $rows->sum('units')), 'warning']],
            'columns' => ['Warehouse' => fn ($x) => $x['warehouse'], 'Rack / Bin' => fn ($x) => $x['place'], 'Product' => fn ($x) => $x['product']->product_name, 'SKU' => fn ($x) => $x['product']->sku, 'Units' => fn ($x) => $x['units'], 'Rack capacity' => fn ($x) => $x['rack']->quantity]];
    }

    private function lowReport(Request $r): array
    {
        $products = $this->catalogue($r)->pluck('id')->flip();
        $places = self::places($r);
        $rows = LowStock::rows()->filter(fn ($x) => $products->has($x['product']->id) && ($places === null || in_array($x['warehouse']?->id, $places)))->when(self::status($r, ['low' => 1, 'out' => 1]), fn ($c, $s) => $c->where('status', $s))->values();

        return ['subtitle' => 'Products at or below their minimum stock.', 'rows' => $rows, 'filters' => self::filters([...self::PLACE, ...self::PRODUCT], ['low' => 'Low Stock', 'out' => 'Out of Stock']), 'columns' => self::lowColumns(), 'note' => 'A warehouse is listed on its own when it has its own minimum.'];
    }

    /** Also used by the Low Stock page. */
    public static function lowColumns(): array
    {
        return ['Product' => fn ($x) => $x['product']->product_name, 'SKU' => fn ($x) => $x['product']->sku, 'Brand' => fn ($x) => $x['product']->brand?->name ?? '—', 'Category' => fn ($x) => $x['product']->parentCategorie?->name ?? '—', 'Warehouse' => fn ($x) => $x['warehouse']?->name ?? 'All warehouses', 'Available' => fn ($x) => $x['available'], 'Reserved' => fn ($x) => $x['reserved'], 'Minimum Stock' => fn ($x) => $x['minimum'],
            'Reorder Quantity' => fn ($x) => $x['reorder'] ?? '—', 'Last Restocked' => fn ($x) => self::date($x['restocked']), 'Suggested Purchase' => fn ($x) => $x['suggested'], 'Status' => fn ($x) => self::badge(StockController::LEVELS, $x['status'])];
    }

    private function serialsReport(Request $r): array
    {
        $q = self::apply($r, ProductSerial::with(['product', 'vendor', 'warehouse', 'rack', 'receipt', 'engineerStock.engineer', 'customerWarranty'])->whereNull('deleted_at'), ['date' => 'purchase_date', 'warehouse' => 'warehouse_id', 'product' => 'product_id', 'vendor' => 'vendor_id', 'engineer' => 'engineerStock.engineer_id', 'serial' => ''])->when(self::status($r, ProductSerial::STATUSES), fn ($w, $s) => $w->where('status', $s))->latest('id');

        return ['subtitle' => 'All SRB and manufacturer serial numbers. Dates are purchase dates.', 'rows' => $q, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'vendor', 'engineer', 'serial'], self::statuses(ProductSerial::STATUSES)),
            'columns' => ['SRB Serial' => fn ($s) => self::unit($s), 'Manufacturer Serial' => fn ($s) => $s->manual_serial ?? '—', 'Product' => fn ($s) => $s->product?->product_name, 'SKU' => fn ($s) => $s->product?->sku, 'Vendor' => fn ($s) => $s->vendor?->displayName() ?? '—', 'GRN' => fn ($s) => $s->receipt?->receipt_number ?? '—', 'Purchased' => fn ($s) => self::date($s->purchase_date), 'Now with' => fn ($s) => SerialHistory::custodian($s), 'Rack / Bin' => fn ($s) => $s->rack?->label() ?? '—', 'Status' => fn ($s) => self::badge(ProductSerial::STATUSES, $s->status)]];
    }

    // ------------------------------------------------------------ goods in and out

    private function grnReport(Request $r): array
    {
        $q = self::apply($r, StockReceiptItem::with(['product', 'rack', 'receipt.vendor', 'receipt.warehouse', 'receipt.order', 'receipt.purchaseOrder']), ['date' => 'receipt.received_at', 'warehouse' => 'receipt.warehouse_id', 'product' => 'product_id', 'vendor' => 'receipt.vendor_id', 'serial' => 'units'])->whereHas('receipt', fn ($w) => $w->where('status', self::status($r, ['draft' => 1]) ?? 'submitted'));
        $sum = (clone $q)->reorder()->selectRaw('SUM(quantity) a, SUM(damaged_quantity) d, SUM(short_quantity) s')->first();

        return ['subtitle' => 'Goods received, line by line.', 'rows' => $q->latest('id'), 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'vendor', 'serial'], ['submitted' => 'Submitted', 'draft' => 'Draft']), 'cards' => [['Accepted', (int) $sum->a, 'success'], ['Damaged', (int) $sum->d, 'warning'], ['Short', (int) $sum->s, 'danger']],
            'columns' => ['GRN' => fn ($i) => self::link(route('grn.show', $i->stock_receipt_id), $i->receipt->receipt_number), 'Date' => fn ($i) => self::date($i->receipt->received_at), 'Purchase' => fn ($i) => $i->receipt->reference(), 'Vendor' => fn ($i) => $i->receipt->vendor?->displayName() ?? '—', 'Warehouse' => fn ($i) => $i->receipt->warehouse?->name, 'Product' => fn ($i) => $i->product?->product_name, 'SKU' => fn ($i) => $i->product?->sku, 'Received' => fn ($i) => $i->received_quantity, 'Accepted' => fn ($i) => $i->quantity, 'Damaged' => fn ($i) => $i->damaged_quantity, 'Short' => fn ($i) => $i->short_quantity, 'Rack / Bin' => fn ($i) => $i->rack?->label() ?? '—']];
    }

    private function purchaseReport(Request $r): array
    {
        [$from, $to, $vendor] = [RequestDate::get($r, 'from'), RequestDate::get($r, 'to'), $r->integer('vendor_id') ?: null];
        $places = self::places($r);
        $products = $r->integer('product_id') || $r->integer('category_id') || $r->integer('brand_id') ? self::productsOf($r)->pluck('id')->all() : null;
        $grn = app(GrnService::class);
        $numbers = PurchaseOrder::pluck('po_number')->flip();
        $names = Product::pluck('product_name', 'id');
        $row = function ($s, bool $po) use ($grn, $names) {
            $l = $grn->lines($s);
            $gst = $po ? (float) $s->tax_amount : (float) $s->items->sum('tax_amount');
            $total = (float) ($po ? $s->total_amount : $s->po_amount);

            return ['type' => $po ? 'Purchase order' : 'Direct purchase', 'number' => $po ? $s->po_number : $s->invoice_number, 'url' => route($po ? 'purchases.orders.show' : 'purchases.direct.show', $s->id), 'date' => Carbon::parse($po ? $s->po_date : $s->purchase_date), 'vendor' => $s->vendor?->displayName(), 'products' => $l->map(fn ($x) => $names[$x['product_id']] ?? null)->filter()->unique()->implode(', '),
                'ordered' => $l->sum('ordered'), 'accepted' => $l->sum('accepted'), 'pending' => $po && in_array($s->status, ['closed', 'cancelled'], true) ? 0 : $l->sum('pending'), 'gst' => $gst, 'total' => $total];
        };
        $common = fn ($q, $col) => $q->when($vendor, fn ($w) => $w->where('vendor_id', $vendor))->when($from, fn ($w) => $w->whereDate($col, '>=', $from))->when($to, fn ($w) => $w->whereDate($col, '<=', $to))->when($places !== null, fn ($w) => $w->whereIn('warehouse_id', $places))->when($products !== null, fn ($w) => $w->whereHas('items', fn ($i) => $i->whereIn('product_id', $products)));
        // An invoice entered against a purchase order is the same purchase: only the order is counted.
        $rows = $common(PurchaseOrder::with('vendor')->whereNotIn('status', ['draft', 'cancelled']), 'po_date')->get()->map(fn ($o) => $row($o, true))
            ->concat($common(VendorPurchaseOrder::with(['vendor', 'items'])->whereNull('deleted_at')->whereNull('purchase_order_id')->whereNotIn('po_status', ['rejected', 'cancelled']), 'purchase_date')->get()->reject(fn ($b) => $b->po_number && $numbers->has($b->po_number))->map(fn ($b) => $row($b, false)))
            ->when(self::status($r, ['open' => 1, 'received' => 1]), fn ($c, $s) => $c->filter(fn ($x) => ($x['pending'] > 0) === ($s === 'open')))->sortByDesc('date')->values();

        return [
            'subtitle' => 'Submitted purchase orders and direct purchases, with what has arrived.', 'rows' => $rows, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'vendor'], ['open' => 'Goods still to come', 'received' => 'Fully received']),
            'cards' => [['Purchases', $rows->count()], ['Purchase value', self::money($rows->sum('total')), 'success'], ['Units received', $rows->sum('accepted'), 'info'], ['Units to come', $rows->sum('pending'), 'warning']],
            'columns' => ['Date' => fn ($x) => self::date($x['date']), 'Type' => fn ($x) => $x['type'], 'Number' => fn ($x) => self::link($x['url'], $x['number']), 'Vendor' => fn ($x) => $x['vendor'], 'Products' => fn ($x) => $x['products'] ?: '—', 'Ordered' => fn ($x) => $x['ordered'] ?: '—', 'Received' => fn ($x) => $x['accepted'], 'To come' => fn ($x) => $x['pending'], 'GST (₹)' => fn ($x) => round($x['gst'], 2), 'Total (₹)' => fn ($x) => round($x['total'], 2)],
        ];
    }

    private function movementsReport(Request $r): array
    {
        $q = self::apply($r, StockMovement::with(['product', 'warehouse', 'staff'])->whereNotNull('warehouse_id'), ['date' => 'created_at', 'warehouse' => 'warehouse_id', 'product' => 'product_id'])->when(self::status($r, StockMovement::TYPES), fn ($w, $s) => $w->where('movement_type', $s));
        $sum = (clone $q)->selectRaw('SUM(GREATEST(CAST(stock_after AS SIGNED) - stock_before, 0)) i, SUM(GREATEST(CAST(stock_before AS SIGNED) - stock_after, 0)) o')->first();

        return ['subtitle' => 'Every inward and outward movement.', 'rows' => $q->latest('id'), 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT], StockMovement::TYPES), 'cards' => [['Units in', (int) $sum->i, 'success'], ['Units out', (int) $sum->o, 'danger']],
            'columns' => ['Date' => fn ($m) => $m->created_at->format('d M Y, h:i A'), 'Product' => fn ($m) => $m->product?->product_name ?? '—', 'SKU' => fn ($m) => $m->product?->sku ?? '—', 'Warehouse' => fn ($m) => $m->warehouse?->name, 'Movement' => fn ($m) => $m->typeLabel(), 'From' => fn ($m) => $m->route()[0], 'To' => fn ($m) => $m->route()[1], 'Reference' => fn ($m) => $m->documentNumber(), 'In' => fn ($m) => max(0, $m->stock_after - $m->stock_before) ?: '', 'Out' => fn ($m) => max(0, $m->stock_before - $m->stock_after) ?: '', 'Balance' => fn ($m) => $m->stock_after, 'By' => fn ($m) => self::person($m->staff), 'Note' => fn ($m) => $m->notes]];
    }

    /** Ids of the units matching the serial box, for documents that keep a list of units. */
    private static function unitIds(Request $r): ?array
    {
        return self::like($r, 'serial') ? self::apply($r, ProductSerial::query(), ['serial' => ''])->limit(200)->pluck('id')->all() : null;
    }

    private function transfersReport(Request $r): array
    {
        $q = self::apply($r, StockTransferItem::with(['product', 'transfer.fromWarehouse', 'transfer.toWarehouse', 'transfer.fromEngineer', 'transfer.toEngineer']), ['date' => 'transfer.transfer_date', 'warehouse' => ['transfer.from_warehouse_id', 'transfer.to_warehouse_id'], 'product' => 'product_id'])
            ->whereHas('transfer', fn ($w) => $w->when(self::status($r, StockTransfer::STATUSES), fn ($x, $s) => $x->where('status', $s))->when($r->integer('engineer_id'), fn ($x, $v) => $x->where(fn ($y) => $y->where('from_engineer_id', $v)->orWhere('to_engineer_id', $v))));
        if (($ids = self::unitIds($r)) !== null) {
            $q->where(fn ($w) => $ids ? array_map(fn ($id) => $w->orWhereJsonContains('serial_ids', $id), $ids) : $w->whereRaw('1 = 0'));
        }

        return ['subtitle' => 'Transfers between warehouses and engineers, line by line.', 'rows' => $q->latest('id'), 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'engineer', 'serial'], self::statuses(StockTransfer::STATUSES)),
            'columns' => ['Transfer' => fn ($i) => self::link(route('stock-transfers.show', $i->stock_transfer_id), $i->transfer->transfer_number), 'Date' => fn ($i) => self::date($i->transfer->transfer_date), 'From' => fn ($i) => $i->transfer->fromName(), 'To' => fn ($i) => $i->transfer->toName(), 'Product' => fn ($i) => $i->product?->product_name, 'Quantity' => fn ($i) => $i->quantity, 'Received' => fn ($i) => $i->received_quantity, 'Damaged' => fn ($i) => $i->damaged_quantity, 'Missing' => fn ($i) => $i->missing_quantity,
                'Serial numbers' => fn ($i) => $i->serial_ids ? ProductSerial::whereIn('id', $i->serial_ids)->get()->map->final_serial->implode(', ') : '—', 'Status' => fn ($i) => self::badge(StockTransfer::STATUSES, $i->transfer->status)]];
    }

    private function engineersReport(Request $r): array
    {
        $states = ['held' => 'Still with the engineer', 'done' => 'Nothing left'];
        $q = self::apply($r, EngineerStock::with(['engineer', 'product', 'warehouse', 'requestPart.serviceRequest', 'serials']), ['date' => 'issue_date', 'warehouse' => 'warehouse_id', 'product' => 'product_id', 'engineer' => 'engineer_id', 'serial' => 'serials'])->when(self::status($r, $states) ?? ($r->has('status') ? null : 'held'), fn ($w, $s) => $s === 'held' ? $w->holding() : $w->whereRaw(EngineerStock::HELD_SQL.' <= 0'));

        return ['subtitle' => 'Stock issued to engineers. Without a choice of status, only what they still hold.', 'rows' => $q->latest('id'), 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'engineer', 'serial'], $states), 'cards' => [['Units held', (int) (clone $q)->reorder()->selectRaw('SUM('.EngineerStock::HELD_SQL.') n')->value('n'), 'primary']],
            'columns' => ['Engineer' => fn ($s) => self::person($s->engineer), 'Issue No.' => fn ($s) => self::link(route('engineer-stock.show', $s->id), $s->issue_number), 'Issued' => fn ($s) => self::date($s->issue_date), 'Product' => fn ($s) => $s->product?->product_name, 'SKU' => fn ($s) => $s->product?->sku, 'From Warehouse' => fn ($s) => $s->warehouse?->name ?? '—', 'Service Request' => fn ($s) => $s->requestPart?->serviceRequest?->request_id ?? '—', 'Issued Qty' => fn ($s) => $s->issued_quantity, 'Used' => fn ($s) => $s->consumed_quantity, 'Returned' => fn ($s) => $s->returned_quantity, 'Held' => fn ($s) => $s->held(), 'Serials held' => fn ($s) => $s->serials->map->final_serial->implode(', ') ?: '—']];
    }

    /** One row per serial number used; usage without a serial on record is listed too. */
    private function partsReport(Request $r): array
    {
        $logs = self::apply($r, PartUsage::logs(), ['date' => 'created_at', 'warehouse' => 'stock.warehouse_id', 'product' => 'stock.product_id', 'engineer' => 'stock.engineer_id'])->get();
        $parts = self::apply($r, PartUsage::parts(), ['date' => 'used_at', 'warehouse' => 'warehouse_id', 'product' => 'part_id', 'engineer' => 'engineer_id'])->get();
        $match = self::unitIds($r);
        $states = ['ok' => 'Recorded properly', 'check' => 'Needs checking'];
        $rows = PartUsage::rows($logs, $parts)
            ->when($match !== null, fn ($c) => $c->filter(fn ($x) => $x['serial'] && in_array($x['serial']->id, $match)))
            ->when(self::status($r, $states), fn ($c, $s) => $c->filter(fn ($x) => $x['ok'] === ($s === 'ok')))->values();
        $case = function ($x) {
            $sr = $x['case'];
            if (! $sr) {
                return '—';
            }
            $route = $sr->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request';

            return \App\Support\PanelPermission::allowsRoute($route) ? self::link(route($route, $sr->id), $sr->request_id) : $sr->request_id;
        };

        return ['subtitle' => 'Parts used on service requests: which serial number went into which device.', 'rows' => $rows, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'engineer', 'serial'], $states),
            'cards' => [['Parts used', (int) $rows->sum('quantity'), 'info'], ['Needs checking', (int) $rows->where('ok', false)->sum('quantity'), 'warning']],
            'columns' => ['Used on' => fn ($x) => self::date($x['at']), 'Service Request' => $case, 'Customer' => fn ($x) => self::person($x['case']?->customer), 'Device' => fn ($x) => $x['device']?->name ?? '—', 'Device Model / MAC' => fn ($x) => implode(' / ', array_filter([$x['device']?->model_no, $x['device']?->mac_address])) ?: '—',
                'Engineer' => fn ($x) => self::person($x['engineer']), 'Part' => fn ($x) => $x['part']?->product_name, 'SKU' => fn ($x) => $x['part']?->sku, 'SRB Serial' => fn ($x) => self::unit($x['serial']), 'Manufacturer Serial' => fn ($x) => $x['serial']?->manual_serial ?? '—', 'Quantity' => fn ($x) => $x['quantity'], 'Record' => fn ($x) => $x['record']]];
    }

    /** Every engineer and what they have with them now: one row per engineer and product. */
    private function holdingReport(Request $r): array
    {
        if ($r->input('view') === 'units' && $r->integer('engineer_id')) {
            return $this->engineerUnits($r);
        }
        $stocks = self::apply($r, EngineerStock::with(['engineer', 'product', 'warehouse', 'serials'])->holding(), ['warehouse' => 'warehouse_id', 'product' => 'product_id', 'engineer' => 'engineer_id'])->get();
        if (($match = self::unitIds($r)) !== null) {
            $stocks = $stocks->filter(fn ($s) => $s->serials->pluck('id')->intersect($match)->isNotEmpty());
        }
        $rows = $stocks->groupBy(fn ($s) => $s->engineer_id.'-'.$s->product_id)->map(fn ($g) => [
            'engineer' => $g->first()->engineer, 'product' => $g->first()->product, 'quantity' => $g->sum(fn ($s) => $s->held()),
            'serials' => $g->flatMap->serials->map->final_serial->implode(', '), 'from' => $g->pluck('warehouse.name')->filter()->unique()->implode(', '), 'since' => $g->pluck('issue_date')->filter()->min(),
        ])->values();

        // Engineers with nothing are listed too, unless a product, place or serial is being looked for.
        if ($match === null && self::places($r) === null && ! $r->integer('product_id') && ! $r->integer('category_id') && ! $r->integer('brand_id')) {
            $empty = \App\Models\Staff::where('staff_role', 'engineer')->where('status', 'active')->when($r->integer('engineer_id'), fn ($q, $id) => $q->whereKey($id))->whereNotIn('id', $stocks->pluck('engineer_id')->unique()->values())->get()
                ->map(fn ($s) => ['engineer' => $s, 'product' => null, 'quantity' => 0, 'serials' => '', 'from' => '', 'since' => null]);
            $rows = $rows->concat($empty);
        }
        $rows = $rows->sortBy(fn ($x) => strtolower(self::person($x['engineer']).' '.($x['product']?->product_name ?? '')))->values();

        $details = fn ($x, $product) => route('warehouse-reports.index', array_filter(['report' => 'holding', 'view' => 'units', 'engineer_id' => $x['engineer']?->id, 'product_id' => $product]));

        return ['subtitle' => 'What each engineer has with them now, with serial numbers.', 'rows' => $rows,
            'actions' => fn ($x) => [$x['product'] ? ['View serial numbers', $details($x, $x['product']->id)] : null, ['All products', $details($x, null)]], 'filters' => self::filters([...self::PLACE, ...self::PRODUCT, 'engineer', 'serial']),
            'cards' => [['Engineers holding stock', $stocks->pluck('engineer_id')->unique()->count(), 'primary'], ['Units held', (int) $rows->sum('quantity'), 'info']],
            'columns' => ['Engineer' => fn ($x) => self::person($x['engineer']), 'Phone' => fn ($x) => $x['engineer']?->phone ?? '—', 'Product' => fn ($x) => $x['product']?->product_name ?? 'No stock in hand', 'SKU' => fn ($x) => $x['product']?->sku ?? '—', 'Quantity in hand' => fn ($x) => $x['quantity'],
                'Serial numbers' => fn ($x) => $x['serials'] ?: '—', 'Issued from' => fn ($x) => $x['from'] ?: '—', 'Holding since' => fn ($x) => self::date($x['since'])]];
    }

    /** Every unit ever issued to one engineer (of one product, if chosen): what happened to each serial number. */
    private function engineerUnits(Request $r): array
    {
        $engineer = \App\Models\Staff::findOrFail($r->integer('engineer_id'));
        $stocks = EngineerStock::with(['product', 'warehouse', 'requestPart.serviceRequest', 'logs.serviceRequest', 'logs.device'])
            ->where('engineer_id', $engineer->id)->when($r->integer('product_id'), fn ($q, $id) => $q->where('product_id', $id))->latest('id')->get();
        $units = ProductSerial::whereIn('id', $stocks->flatMap->logs->pluck('serial_ids')->flatten()->filter()->unique()->values())->get()->keyBy('id');

        $rows = $stocks->flatMap(function (EngineerStock $stock) use ($units) {
            $state = [];
            foreach ($stock->logs->sortBy('id') as $log) {
                $status = match (true) {
                    $log->type === 'issue' => 'In hand',
                    $log->type === 'consume' => 'Used',
                    $log->type === 'transfer' => 'Transferred',
                    $log->type === 'return' && $log->status === 'pending' => 'Return to be checked',
                    $log->type === 'return' && $log->status === 'done' => 'Returned',
                    default => null,
                };
                foreach ($status ? (array) $log->serial_ids : [] as $id) {
                    $state[$id] = [$status, $log];
                }
            }
            $row = fn ($unit, $quantity, $status, $log = null) => ['stock' => $stock, 'unit' => $unit, 'quantity' => $quantity, 'status' => $status, 'log' => $log];
            $out = collect($state)->map(fn ($s, $id) => $row($units->get($id), 1, $s[0], $s[1]))->values();

            // Quantities that have no serial number on record.
            foreach (['In hand' => $stock->held(), 'Used' => (int) $stock->consumed_quantity, 'Returned' => (int) $stock->returned_quantity, 'Transferred' => (int) $stock->transferred_quantity] as $status => $total) {
                $counted = $out->filter(fn ($x) => $x['unit'] && ($x['status'] === $status || ($status === 'In hand' && $x['status'] === 'Return to be checked')))->count();
                if ($total > $counted) {
                    $out->push($row(null, $total - $counted, $status, $status === 'Used' ? $stock->logs->where('type', 'consume')->last() : null));
                }
            }

            return $out;
        })->sortBy(fn ($x) => [$x['status'] === 'In hand' ? 0 : 1, $x['stock']->product?->product_name])->values();

        $product = $r->integer('product_id') ? Product::find($r->integer('product_id')) : null;
        $sum = fn (string $column) => (int) $stocks->sum($column);

        return ['title' => self::person($engineer).' - '.($product?->product_name ?? 'All products'), 'subtitle' => $product ? 'SKU '.$product->sku.' · every unit issued to this engineer.' : 'Every unit issued to this engineer.',
            'rows' => $rows, 'filters' => [], 'tabs' => [],
            'buttons' => [['Back to all engineers', route('warehouse-reports.index', ['report' => 'holding']), 'warehouse-reports.index']],
            'cards' => [['Issued', $sum('issued_quantity')], ['In hand', (int) $stocks->sum(fn ($s) => $s->held()), 'primary'], ['Used', $sum('consumed_quantity'), 'success'], ['Returned', $sum('returned_quantity'), 'info'], ['Transferred', $sum('transferred_quantity')]],
            'columns' => ['Product' => fn ($x) => $x['stock']->product?->product_name, 'SRB Serial' => fn ($x) => $x['unit'] ? self::unit($x['unit']) : ($x['stock']->product?->isSerialized() ? 'Not recorded' : 'Not serial tracked'), 'Manufacturer Serial' => fn ($x) => $x['unit']?->manual_serial ?? '—',
                'Quantity' => fn ($x) => $x['quantity'], 'Status' => fn ($x) => $x['status'], 'Issue No.' => fn ($x) => self::link(route('engineer-stock.show', $x['stock']->id), $x['stock']->issue_number), 'Issued on' => fn ($x) => self::date($x['stock']->issue_date), 'From' => fn ($x) => $x['stock']->warehouse?->name ?? '—',
                'Issued for' => fn ($x) => $x['stock']->requestPart?->serviceRequest?->request_id ?? 'Stock to carry', 'Used in' => fn ($x) => $x['status'] === 'Used' ? ($x['log']?->serviceRequest?->request_id ?? '—') : '—', 'Device' => fn ($x) => $x['status'] === 'Used' ? ($x['log']?->device?->name ?? '—') : '—',
                'Used / returned on' => fn ($x) => $x['log'] && $x['status'] !== 'In hand' ? self::date($x['log']->created_at) : '—']];
    }

    // ------------------------------------------------------------ customers

    /** Units of invoices and website orders: one row per unit. */
    private function salesReport(Request $r): array
    {
        $states = ProductSerial::STATUSES;
        $lines = self::apply($r, InvoiceItem::with(['product', 'invoice.customer'])->whereNotNull('serial_ids')->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'cancelled')), ['date' => 'invoice.invoice_date', 'product' => 'product_id'])->get()
            ->map(fn ($i) => ['ids' => InvoiceStock::serialIds($i), 'number' => $i->invoice->invoice_number, 'type' => 'Invoice', 'date' => $i->invoice->invoice_date, 'customer' => $i->invoice->customer, 'product' => $i->product])
            ->concat(self::apply($r, OrderItem::with(['product', 'order.customer'])->where(fn ($q) => $q->whereNotNull('product_serial_ids')->orWhereNotNull('product_serial_id'))->whereHas('order', fn ($q) => $q->where('status', '!=', 'cancelled')), ['date' => 'order.created_at', 'product' => 'product_id'])->get()
                ->map(fn ($i) => ['ids' => $i->serialIds(), 'number' => $i->order->order_number, 'type' => 'Website order', 'date' => $i->order->created_at, 'customer' => $i->order->customer, 'product' => $i->product]));
        $places = self::places($r);
        $match = self::unitIds($r);
        $units = ProductSerial::with(['warehouse', 'customerWarranty'])->whereIn('id', $lines->pluck('ids')->flatten()->unique()->values())->get()->keyBy('id');
        $rows = $lines->flatMap(fn ($l) => collect($l['ids'])->filter(fn ($id) => $units->has($id) && ($match === null || in_array($id, $match)) && ($places === null || in_array($units[$id]->warehouse_id, $places)))->map(fn ($id) => $l + ['unit' => $units[$id]]))
            ->when(self::status($r, $states), fn ($c, $s) => $c->filter(fn ($x) => $x['unit']->status === $s))->sortByDesc(fn ($x) => (string) Carbon::parse($x['date']))->values();

        return ['subtitle' => 'Serial numbers allocated to invoices and website orders.', 'rows' => $rows, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'serial'], self::statuses($states)), 'cards' => [['Units', $rows->count(), 'primary']],
            'columns' => ['Date' => fn ($x) => self::date($x['date']), 'Type' => fn ($x) => $x['type'], 'Invoice / Order' => fn ($x) => $x['number'], 'Customer' => fn ($x) => self::person($x['customer']), 'Product' => fn ($x) => $x['product']?->product_name, 'SRB Serial' => fn ($x) => self::unit($x['unit']), 'Manufacturer Serial' => fn ($x) => $x['unit']->manual_serial ?? '—', 'Warehouse' => fn ($x) => $x['unit']->warehouse?->name ?? '—', 'Warranty until' => fn ($x) => self::date($x['unit']->customerWarranty?->end_date), 'Unit now' => fn ($x) => self::badge($states, $x['unit']->status)]];
    }

    private function deliveriesReport(Request $r): array
    {
        $items = self::apply($r, StockDeliveryItem::with(['product', 'warehouse', 'delivery.invoice', 'delivery.customer', 'delivery.person']), ['date' => 'delivery.created_at', 'warehouse' => 'warehouse_id', 'product' => 'product_id'])->when($r->integer('person_id'), fn ($q, $v) => $q->whereHas('delivery', fn ($d) => $d->where('delivery_person_id', $v)))
            ->when(self::status($r, StockDelivery::STATUSES), fn ($q, $s) => $q->whereHas('delivery', fn ($d) => $d->where('status', $s)))->latest('id')->get();
        $units = ProductSerial::whereIn('id', $items->pluck('serial_ids')->flatten()->filter()->unique()->values())->get()->keyBy('id');
        $match = self::unitIds($r);
        $rows = $items->flatMap(fn ($i) => $i->serial_ids ? collect($i->serial_ids)->filter(fn ($id) => $match === null || in_array($id, $match))->map(fn ($id) => ['i' => $i, 'd' => $i->delivery, 'unit' => $units->get($id), 'qty' => 1, 'checked' => in_array($id, $i->delivery_scans ?? [], true)]) : ($match === null ? [['i' => $i, 'd' => $i->delivery, 'unit' => null, 'qty' => $i->quantity, 'checked' => null]] : []))->values();
        $people = \App\Models\Staff::whereIn('id', StockDelivery::distinct()->pluck('delivery_person_id'))->get()->mapWithKeys(fn ($s) => [$s->id => self::person($s)])->all();

        return ['subtitle' => 'Deliveries of invoices, unit by unit.', 'rows' => $rows, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'serial'], self::statuses(StockDelivery::STATUSES)) + ['person_id' => ['Delivery Person', 'select', $people]],
            'columns' => ['Delivery' => fn ($x) => self::link(route('stock-deliveries.show', $x['d']->id), $x['d']->delivery_number), 'Invoice' => fn ($x) => $x['d']->invoice?->invoice_number, 'Customer' => fn ($x) => self::person($x['d']->customer), 'Delivery Person' => fn ($x) => self::person($x['d']->person), 'Product' => fn ($x) => $x['i']->product?->product_name, 'SRB Serial' => fn ($x) => self::unit($x['unit']), 'Manufacturer Serial' => fn ($x) => $x['unit']?->manual_serial ?? '—', 'Quantity' => fn ($x) => $x['qty'], 'Dispatched' => fn ($x) => self::date($x['d']->dispatched_at), 'Delivered' => fn ($x) => self::date($x['d']->delivered_at, 'd M Y, h:i A'), 'Unit checked at delivery' => fn ($x) => $x['checked'] === null ? '—' : ($x['checked'] ? 'Yes' : 'No'), 'Confirmed by' => fn ($x) => ['otp' => 'Customer OTP', 'office' => 'Office'][$x['d']->confirmation] ?? '—', 'Status' => fn ($x) => self::badge(StockDelivery::STATUSES, $x['d']->status)],
            'note' => 'Website orders are delivered in the E-commerce panel; their units are in the Sales Serial report.'];
    }

    private function installationsReport(Request $r): array
    {
        return ['subtitle' => 'Installations, unit by unit.', 'rows' => self::apply($r, InstallationController::rows(), ['date' => 'scheduled_date', 'product' => 'serial.product_id', 'engineer' => 'engineer_id', 'serial' => 'serial'])->when(self::status($r, Installation::STATUSES), fn ($q, $s) => $q->where('status', $s)), 'filters' => self::filters(['from', 'to', ...self::PRODUCT, 'engineer', 'serial'], self::statuses(Installation::STATUSES)),
            'columns' => ['Installation' => fn ($i) => self::link(route('installations.show', $i->id), $i->installation_number)] + InstallationController::columns()];
    }

    private function returnsReport(Request $r): array
    {
        $q = self::apply($r, StockReturnController::rows(), ['date' => 'return_date', 'warehouse' => 'warehouse_id', 'product' => 'product_id', 'engineer' => 'engineer_id', 'serial' => 'serial'])->when(self::status($r, StockReturn::STATUSES), fn ($w, $s) => $w->where('status', $s));

        return ['subtitle' => 'Returned products and what inspection decided.', 'rows' => $q, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'engineer', 'serial'], self::statuses(StockReturn::STATUSES)), 'cards' => [['Units returned', (int) (clone $q)->reorder()->sum('quantity')], ['Inspection pending', (int) (clone $q)->reorder()->where('status', 'pending')->sum('quantity'), 'warning']],
            'columns' => ['Return' => fn ($x) => self::link(route('stock-returns.show', $x->id), $x->return_number)] + StockReturnController::columns()];
    }

    // ------------------------------------------------------------ damage, scrap, warranty

    private function damagedReport(Request $r): array
    {
        $states = ['open' => 'All still in the warehouse'] + self::statuses(DamagedStock::STATUSES);
        $q = self::apply($r, DamagedStock::with(['product', 'serial', 'warehouse', 'vendor']), ['date' => 'damage_date', 'warehouse' => 'warehouse_id', 'product' => 'product_id', 'vendor' => 'vendor_id', 'serial' => 'serial'])->when(self::status($r, $states), fn ($w, $s) => $s === 'open' ? $w->whereIn('status', DamagedStock::OPEN) : $w->where('status', $s));
        $quarantine = (int) self::apply($r, StockReturn::where('status', 'pending'), ['date' => 'return_date', 'warehouse' => 'warehouse_id', 'product' => 'product_id', 'serial' => 'serial'])->sum('quantity');

        return ['subtitle' => 'Damaged, claimed, repaired and scrapped units.', 'rows' => $q->latest('id'), 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'vendor', 'serial'], $states), 'cards' => [['Damaged units', (int) (clone $q)->reorder()->sum('quantity'), 'warning'], ['Returns in quarantine', $quarantine, 'info', route('warehouse-reports.index', ['report' => 'returns', 'status' => 'pending'])]],
            'columns' => ['Number' => fn ($d) => self::link(route('damaged-stock.show', $d->id), $d->damage_number), 'Date' => fn ($d) => self::date($d->damage_date), 'Product' => fn ($d) => $d->product?->product_name, 'SKU' => fn ($d) => $d->product?->sku, 'SRB Serial' => fn ($d) => self::unit($d->serial), 'Manufacturer Serial' => fn ($d) => $d->serial?->manual_serial ?? '—', 'Quantity' => fn ($d) => $d->quantity, 'Warehouse' => fn ($d) => $d->warehouse?->name, 'Vendor' => fn ($d) => $d->vendor?->displayName() ?? '—', 'Reason' => fn ($d) => $d->reason, 'Found at' => fn ($d) => DamagedStock::SOURCES[$d->source] ?? $d->source, 'Status' => fn ($d) => self::badge(DamagedStock::STATUSES, $d->status)]];
    }

    private function scrapReport(Request $r): array
    {
        $q = self::apply($r, ScrapItemController::rows(), ['date' => 'scrapped_at', 'warehouse' => 'productSerial.warehouse_id', 'product' => 'product_id', 'vendor' => 'productSerial.vendor_id', 'serial' => 'productSerial'])->when(self::status($r, DamagedStock::SCRAP_TYPES), fn ($w, $s) => $w->where('scrap_type', $s));

        return ['subtitle' => 'Scrapped units and the loss.', 'rows' => $q, 'filters' => self::filters(['from', 'to', ...self::PLACE, ...self::PRODUCT, 'vendor', 'serial'], DamagedStock::SCRAP_TYPES), 'columns' => ScrapItemController::columns(),
            'cards' => [['Units scrapped', (int) (clone $q)->reorder()->sum(DB::raw('GREATEST(1, CAST(quantity_scrapped AS UNSIGNED))')), 'danger'], ['Loss value', self::money((clone $q)->reorder()->sum('loss_value')), 'danger']]];
    }

    private function warrantyReport(Request $r): array
    {
        $states = ['active' => 'In warranty', 'expired' => 'Expired', 'claimed' => 'With a claim', 'serial_pending' => 'Serial number missing'];
        $q = self::apply($r, Warranty::with(['product', 'productSerial', 'customer', 'order', 'invoice', 'claims']), ['date' => 'start_date', 'product' => 'product_id', 'vendor' => 'productSerial.vendor_id', 'serial' => 'productSerial']);
        $n = fn (string $s) => (clone $q)->status($s)->count();
        $cards = [['Warranties', (clone $q)->count()], ['In warranty', $n('active'), 'success'], ['Expired', $n('expired'), 'danger'], ['With a claim', (clone $q)->whereHas('claims')->count(), 'warning']];

        return ['subtitle' => 'Customer warranties. Dates are the start of the warranty.', 'rows' => $q->when(self::status($r, $states), fn ($w, $s) => $s === 'claimed' ? $w->whereHas('claims') : $w->status($s))->latest('id'), 'filters' => self::filters(['from', 'to', ...self::PRODUCT, 'vendor', 'serial'], $states), 'cards' => $cards,
            'columns' => ['Warranty' => fn ($w) => self::link(route('warranty-master.show', $w->id), $w->warranty_number), 'Product' => fn ($w) => $w->product?->product_name, 'SRB Serial' => fn ($w) => $w->productSerial ? self::unit($w->productSerial) : ($w->serial_number ?? '—'), 'Manufacturer Serial' => fn ($w) => $w->productSerial?->manual_serial ?? '—', 'Customer' => fn ($w) => $w->customer ? self::person($w->customer) : ($w->customer_name ?? '—'), 'Invoice / Order' => fn ($w) => $w->invoice?->invoice_number ?? $w->order?->order_number ?? '—', 'Start' => fn ($w) => self::date($w->start_date), 'End' => fn ($w) => self::date($w->end_date), 'Claims' => fn ($w) => $w->claims->count(), 'Repairs' => fn ($w) => $w->repair_count, 'Status' => fn ($w) => $w->status_label]];
    }

    // ------------------------------------------------------------ ageing and value

    private function ageingReport(Request $r): array
    {
        $places = self::places($r);
        $stock = $this->stockRows($r)->groupBy(fn ($x) => $x['product']->id)->map(fn ($g) => (int) $g->sum('physical'));
        $products = $this->catalogue($r)->get()->filter(fn ($p) => ($stock[$p->id] ?? 0) > 0);
        // First in, first out: what is left came in with the latest receipts. Within the company a transfer does not make stock younger.
        $skip = $places === null ? ['transfer_in', 'engineer_return', 'damage_restored'] : ['engineer_return', 'damage_restored'];
        $in = StockMovement::whereNotNull('warehouse_id')->when($places !== null, fn ($q) => $q->whereIn('warehouse_id', $places))->whereIn('product_id', $products->pluck('id'))->whereColumn('stock_after', '>', 'stock_before')->whereNotIn('movement_type', $skip)->latest('id')->get(['product_id', 'created_at', DB::raw('stock_after - stock_before as q')])->groupBy('product_id');
        $rows = $products->map(function ($p) use ($in, $stock) {
            $left = $stock[$p->id];
            $row = ['p' => $p, 'qty' => $left, 'oldest' => 0, 'value' => $left * (float) $p->cost_price] + array_fill_keys(array_keys(self::AGES), 0);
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
            'subtitle' => 'How long the stock has been in the warehouses, first in first out.', 'rows' => $rows, 'filters' => self::filters([...self::PLACE, ...self::PRODUCT]),
            'cards' => collect(self::AGES)->map(fn ($m, $label) => [$label, $rows->sum($label)])->values()->all(),
            'columns' => ['Product' => fn ($x) => $x['p']->product_name, 'SKU' => fn ($x) => $x['p']->sku, 'Category' => fn ($x) => $x['p']->parentCategorie?->name, 'In stock' => fn ($x) => $x['qty']]
                + collect(self::AGES)->map(fn ($m, $label) => fn ($x) => $x[$label])->all() + ['Oldest (days)' => fn ($x) => $x['oldest'], 'Value (₹)' => fn ($x) => round($x['value'], 2)],
            'note' => 'Stock without a recorded receipt is counted from the day the product was created.',
        ];
    }

    private function valuationReport(Request $r): array
    {
        $figures = $this->stockRows($r)->groupBy(fn ($x) => $x['product']->id);
        $rows = $this->catalogue($r)->get()->map(function ($p) use ($figures) {
            $g = $figures->get($p->id, collect());
            $cost = (float) $p->cost_price;

            return ['p' => $p, 'qty' => (int) $g->sum('physical'), 'cost' => $cost, 'value' => $g->sum('physical') * $cost, 'sale' => $g->sum('physical') * (float) $p->selling_price, 'held' => $g->sum('held') * $cost, 'damaged' => $g->sum('damaged') * $cost];
        })->filter(fn ($x) => $x['qty'] || $x['held'] || $x['damaged'])->values();

        return [
            'subtitle' => 'Value of the stock at the product cost price, without GST.', 'rows' => $rows, 'filters' => self::filters([...self::PLACE, ...self::PRODUCT]),
            'cards' => [['Units', number_format($rows->sum('qty'))], ['Stock value', self::money($rows->sum('value')), 'success'], ['At selling price', self::money($rows->sum('sale')), 'info'], ['With engineers', self::money($rows->sum('held')), 'primary'], ['Damaged', self::money($rows->sum('damaged')), 'warning']],
            'columns' => ['Product' => fn ($x) => $x['p']->product_name, 'SKU' => fn ($x) => $x['p']->sku, 'Category' => fn ($x) => $x['p']->parentCategorie?->name, 'Quantity' => fn ($x) => $x['qty'], 'Cost Price (₹)' => fn ($x) => round($x['cost'], 2), 'Stock Value (₹)' => fn ($x) => round($x['value'], 2), 'At Selling Price (₹)' => fn ($x) => round($x['sale'], 2), 'With Engineers (₹)' => fn ($x) => round($x['held'], 2), 'Damaged (₹)' => fn ($x) => round($x['damaged'], 2)],
        ];
    }

    private function openingReport(Request $r): array
    {
        $rows = StockMovement::query()
            ->join('products as p', 'p.id', '=', 'stock_movements.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'stock_movements.warehouse_id')
            ->where('stock_movements.stock_before', 0)
            ->where(fn ($q) => $q->where('stock_movements.notes', 'like', 'Opening stock import %')
                ->orWhere('stock_movements.notes', 'Stock change from opening-stock.store'))
            ->when(RequestDate::get($r, 'from'), fn ($q, $date) => $q->whereDate('stock_movements.created_at', '>=', $date))
            ->when(RequestDate::get($r, 'to'), fn ($q, $date) => $q->whereDate('stock_movements.created_at', '<=', $date))
            ->when($r->integer('warehouse_id'), fn ($q, $id) => $q->where('stock_movements.warehouse_id', $id))
            ->when($r->integer('product_id'), fn ($q, $id) => $q->where('stock_movements.product_id', $id))
            ->orderByDesc('stock_movements.created_at')
            ->get([
                'p.product_name', 'p.sku', 'p.cost_price', 'stock_movements.quantity',
                'stock_movements.created_at', 'w.name as warehouse', 'stock_movements.notes',
            ])
            ->map(function ($row) {
                $row->quantity = (int) $row->quantity;
                $row->cost_price = (float) $row->cost_price;
                $row->value = round($row->quantity * $row->cost_price, 2);

                return $row;
            });

        return [
            'subtitle' => 'Original quantity and cost value recorded when opening stock was imported. This value does not decrease when units are later sold or transferred.',
            'rows' => $rows,
            'filters' => self::filters(['from', 'to', 'warehouse', 'product']),
            'cards' => [
                ['Opening Units', number_format($rows->sum('quantity'))],
                ['Opening Stock Value', self::money($rows->sum('value')), 'success'],
                ['Products', $rows->count()],
            ],
            'columns' => [
                'Imported' => fn ($x) => self::date($x->created_at),
                'Product' => fn ($x) => $x->product_name,
                'SKU' => fn ($x) => $x->sku,
                'Warehouse' => fn ($x) => $x->warehouse ?: '—',
                'Quantity' => fn ($x) => $x->quantity,
                'Cost Price (₹)' => fn ($x) => round($x->cost_price, 2),
                'Opening Value (₹)' => fn ($x) => round($x->value, 2),
            ],
            'note' => 'Opening value = imported quantity × product cost price. Current Stock Valuation remains available for the live stock position.',
        ];
    }
}
