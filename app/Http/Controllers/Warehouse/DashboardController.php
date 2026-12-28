<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\EngineerStock;
use App\Models\EngineerStockLog;
use App\Models\DamagedStock;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockReceipt;
use App\Models\StockTransfer;
use App\Services\Warehouse\StockFigures;
use App\Support\PanelPermission;

/** Warehouse dashboard: current stock, quick actions, latest activity and what is waiting. */
class DashboardController extends Controller
{
    use Listing;

    public function index()
    {
        $may = fn (string $route) => PanelPermission::allowsRoute($route);
        $rows = StockController::rows();
        $low = \App\Services\Warehouse\LowStock::rows();
        $physical = (int) $rows->sum('physical');
        $value = $rows->sum(fn ($r) => $r['physical'] * (float) $r['product']->cost_price);
        $products = fn (string $s) => $low->where('status', $s)->pluck('product.id')->unique()->count();

        $cards = [
            ['Total Inventory Value', $value, 'At cost price, without GST', 'fas fa-rupee-sign', 'success', 'warehouse-reports.index', ['report' => 'valuation'], true],
            ['Total Products', Product::whereNull('deleted_at')->count(), 'Products in the catalogue', 'fas fa-boxes', 'primary', 'products.index', []],
            ['Total Units', $physical, 'Good units in all warehouses', 'fas fa-cubes', 'info', 'stock.index', []],
            ['Available Stock', (int) $rows->sum('available'), 'Free to sell or issue', 'fas fa-check-circle', 'success', 'stock.index', ['level' => 'available']],
            ['Reserved Stock', (int) $rows->sum('reserved'), 'For invoices, transfers and engineers', 'fas fa-lock', 'info', 'stock.index', ['level' => 'reserved']],
            ['Engineer-held Stock', (int) $rows->sum('held'), 'Units with field engineers', 'fas fa-user-cog', 'primary', 'engineer-stock.index', ['show' => 'held']],
            ['In-transit Stock', array_sum(StockFigures::inTransit()), 'Dispatched, not received yet', 'fas fa-truck-moving', 'primary', 'stock-transfers.index', ['status' => 'dispatched']],
            ['Damaged / Quarantine Stock', (int) $rows->sum('damaged'), 'Not for sale', 'fas fa-heart-broken', 'danger', 'stock.index', ['level' => 'damaged']],
            ['Scrap Stock', array_sum(StockFigures::scrap()), 'Units written off', 'fas fa-trash', 'secondary', 'scrap-items.index', []],
            ['Low Stock Products', $products('low'), 'At or below the minimum', 'fas fa-exclamation-triangle', 'warning', 'warehouse.low-stock.index', ['status' => 'low']],
            ['Out of Stock Products', $products('out'), 'Nothing available', 'fas fa-times-circle', 'danger', 'warehouse.low-stock.index', ['status' => 'out']],
            ['Total Warehouses', \App\Models\Warehouse::count(), 'Active and inactive', 'fas fa-warehouse', 'secondary', 'warehouses-list.index', []],
        ];
        $actions = array_filter([['Add Product', 'product-list.create', 'mdi-package-variant-closed-plus'], ['Add Purchase', 'purchases.orders.create', 'mdi-cart-plus'], ['Receive Stock', 'grn.create', 'mdi-package-down'], ['Stock Transfer', 'stock-transfers.create', 'mdi-swap-horizontal'], ['Stock Issue', 'engineer-stock.create', 'mdi-account-arrow-right']], fn ($a) => $may($a[1]));

        $row = fn (string $text, string $sub, $date, string $url) => ['text' => $text, 'sub' => $sub, 'date' => self::date($date), 'url' => $url];
        $activity = [];
        if ($may('products.index')) {
            $activity['Recently added products'] = Product::whereNull('deleted_at')->latest('id')->limit(5)->get()->map(fn ($p) => $row($p->product_name, $p->sku, $p->created_at, $may('product-list.view') ? route('product-list.view', $p->id) : route('products.index')));
        }
        if ($may('grn.index')) {
            $activity['Recently received stock'] = StockReceipt::with(['items.product', 'warehouse'])->where('status', 'submitted')->latest('id')->limit(5)->get()->map(fn ($r) => $row($r->receipt_number, $r->items->sum('quantity').' unit(s) of '.$this->names($r->items).($r->warehouse ? ' into '.$r->warehouse->name : ''), $r->received_at, route('grn.show', $r->id)));
        }
        if ($may('stock-transfers.index')) {
            $activity['Stock transferred'] = StockTransfer::with(['items.product', 'fromWarehouse', 'toWarehouse', 'fromEngineer', 'toEngineer'])->whereIn('status', ['dispatched', 'partial', 'received'])->latest('dispatched_at')->limit(5)->get()->map(fn ($t) => $row("{$t->transfer_number}: {$t->fromName()} → {$t->toName()}", $t->items->sum('quantity').' unit(s) of '.$this->names($t->items).', '.mb_strtolower($t->statusLabel()), $t->dispatched_at, route('stock-transfers.show', $t->id)));
        }
        if ($may('engineer-stock.index')) {
            $activity['Stock issued to engineers'] = EngineerStock::with(['engineer', 'product'])->latest('id')->limit(5)->get()->map(fn ($s) => $row("{$s->issued_quantity} × {$s->product?->product_name}", self::person($s->engineer).', '.$s->issue_number, $s->issue_date, route('engineer-stock.show', $s->id)));
        }
        if ($may('stock-adjustments.index')) {
            $activity['Stock adjustments'] = StockAdjustment::with(['product', 'warehouse'])->latest('id')->limit(5)->get()->map(fn ($a) => $row(ucfirst($a->type)." {$a->quantity} × {$a->product?->product_name}", $a->reason.', '.($a->warehouse?->name ?? '—').', '.mb_strtolower(StockAdjustment::STATUSES[$a->status][0] ?? $a->status), $a->created_at, route('stock-adjustments.show', $a->id)));
        }

        $pending = array_filter([
            ['Pending stock transfers', fn () => StockTransfer::whereIn('status', ['requested', 'approved', 'dispatched', 'partial'])->count(), 'stock-transfers.index', []],
            ['Pending goods receipts', fn () => GrnController::pending()->count(), 'grn.index', ['tab' => 'pending']],
            ['Spare part requests to approve', fn () => PartRequestController::inState(\App\Models\ServiceRequestProductRequestPart::query(), 'pending')->count(), 'spare-parts.index', []],
            ['Engineer handovers to confirm', fn () => \App\Models\EngineerHandover::whereIn('status', \App\Models\EngineerHandover::OPEN)->count(), 'engineer-stock.handovers', []],
            ['Invoices waiting for delivery', fn () => DeliveryController::waiting()->count(), 'stock-deliveries.index', []],
            ['Deliveries to dispatch', fn () => \App\Models\StockDelivery::where('status', 'assigned')->count(), 'stock-deliveries.index', ['tab' => 'assigned']],
            ['Returns to inspect', fn () => \App\Models\StockReturn::where('status', 'pending')->count(), 'stock-returns.index', []],
            ['Installations to complete', fn () => \App\Models\Installation::whereIn('status', ['assigned', 'scanned'])->count(), 'installations.index', []],
            ['Pending engineer stock requests', fn () => EngineerStockController::requests()->count(), 'engineer-stock.requests', []],
            ['Engineer returns to verify', fn () => EngineerStockLog::where('type', 'return')->where('status', 'pending')->count(), 'engineer-stock.returns', []],
            ['Stock adjustments to approve', fn () => StockAdjustment::where('status', 'pending')->count(), 'stock-adjustments.index', ['status' => 'pending']],
            ['Stock counts to approve', fn () => \App\Models\StockCount::where('status', 'pending')->count(), 'stock-counts.index', ['status' => 'pending']],
            ['Scrap to approve', fn () => DamagedStock::where('status', 'scrap_requested')->count(), 'damaged-stock.index', ['status' => 'scrap_requested']],
        ], fn ($p) => $may($p[2]));

        return view('warehouse.dashboard', [
            'cards' => array_map(fn ($c) => ['label' => $c[0], 'value' => empty($c[7]) ? number_format($c[1]) : self::money($c[1]), 'sub' => $c[2], 'icon' => $c[3], 'color' => $c[4], 'url' => route($c[5], $c[6])], array_values(array_filter($cards, fn ($c) => $may($c[5])))),
            'actions' => $actions, 'activity' => $activity, 'pending' => array_map(fn ($p) => ['label' => $p[0], 'count' => $p[1](), 'url' => route($p[2], $p[3])], $pending),
        ]);
    }

    private function names($items): string
    {
        $names = $items->map(fn ($i) => $i->product?->product_name)->filter();

        return $names->take(2)->implode(', ').($names->count() > 2 ? ' and '.($names->count() - 2).' more' : '');
    }
}
