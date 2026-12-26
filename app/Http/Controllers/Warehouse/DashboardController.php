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
        $physical = (int) Product::whereNull('deleted_at')->sum('stock_quantity');
        $reserved = array_sum(StockFigures::reserved());
        $low = Product::stockAlert()->count();

        $cards = [
            ['Total Products', Product::whereNull('deleted_at')->count(), 'Products in the catalogue', 'fas fa-boxes', 'primary', 'products.index', []],
            ['Total Stock Quantity', $physical, 'Good units in all warehouses', 'fas fa-warehouse', 'info', 'stock.index', []],
            ['Available Stock', $physical - $reserved, "{$reserved} reserved", 'fas fa-check-circle', 'success', 'stock.index', []],
            ['Low Stock', $low, 'Products at or below the minimum', 'fas fa-exclamation-triangle', 'warning', 'warehouse.low-stock.index', []],
            ['Damaged Stock', array_sum(StockFigures::damaged()), 'Units not for sale', 'fas fa-heart-broken', 'danger', 'damaged-stock.index', ['status' => 'open']],
            ['Engineer-held Stock', array_sum(StockFigures::engineerHeld()), 'Units with field engineers', 'fas fa-user-cog', 'secondary', 'engineer-stock.index', ['show' => 'held']],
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
            ['Pending engineer stock requests', fn () => EngineerStockController::requests()->count(), 'engineer-stock.requests', []],
            ['Engineer returns to verify', fn () => EngineerStockLog::where('type', 'return')->where('status', 'pending')->count(), 'engineer-stock.returns', []],
            ['Stock adjustments to approve', fn () => StockAdjustment::where('status', 'pending')->count(), 'stock-adjustments.index', ['status' => 'pending']],
            ['Scrap to approve', fn () => DamagedStock::where('status', 'scrap_requested')->count(), 'damaged-stock.index', ['status' => 'scrap_requested']],
        ], fn ($p) => $may($p[2]));

        return view('warehouse.dashboard', [
            'cards' => array_map(fn ($c) => ['label' => $c[0], 'value' => number_format($c[1]), 'sub' => $c[2], 'icon' => $c[3], 'color' => $c[4], 'url' => $may($c[5]) ? route($c[5], $c[6]) : null], $cards),
            'actions' => $actions, 'activity' => $activity, 'pending' => array_map(fn ($p) => ['label' => $p[0], 'count' => $p[1](), 'url' => route($p[2], $p[3])], $pending),
        ]);
    }

    private function names($items): string
    {
        $names = $items->map(fn ($i) => $i->product?->product_name)->filter();

        return $names->take(2)->implode(', ').($names->count() > 2 ? ' and '.($names->count() - 2).' more' : '');
    }
}
