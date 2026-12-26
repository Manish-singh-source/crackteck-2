<?php

namespace App\Services\Warehouse;

use App\Http\Controllers\Warehouse\StockController;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Products to reorder. A warehouse with its own minimum is judged on its own available stock;
 * otherwise the available stock of all warehouses together is compared with the product's level.
 */
class LowStock
{
    /** Rows: product, warehouse (null = all warehouses), available, reserved, minimum, reorder, suggested, restocked, status low|out. */
    public static function rows(): Collection
    {
        $stock = StockController::rows()->groupBy(fn ($r) => $r['product']->id);
        $last = StockMovement::whereIn('movement_type', ['in', 'grn'])->whereNotNull('warehouse_id')->whereColumn('stock_after', '>', 'stock_before')->groupBy('product_id', 'warehouse_id')->get(['product_id', 'warehouse_id', DB::raw('MAX(created_at) d')])->groupBy('product_id');
        $row = function (Product $p, ?Warehouse $w, int $available, int $reserved, int $minimum) use ($last) {
            $dates = $last->get($p->id, collect())->when($w, fn ($c) => $c->where('warehouse_id', $w->id));

            return ['product' => $p, 'warehouse' => $w, 'available' => $available, 'reserved' => $reserved, 'minimum' => $minimum, 'reorder' => $p->reorder_quantity,
                'suggested' => max(1, (int) $p->reorder_quantity, $minimum - $available), 'restocked' => $dates->max('d'), 'status' => $available <= 0 ? 'out' : 'low'];
        };

        return Product::with(['parentCategorie', 'brand'])->whereNull('deleted_at')->where('status', 'active')->orderBy('product_name')->get()->flatMap(function ($p) use ($stock, $row) {
            $rows = $stock->get($p->id, collect());
            $out = $rows->filter(fn ($r) => $r['own_minimum'] !== null && $r['warehouse'] && $r['available'] <= $r['own_minimum'])->map(fn ($r) => $row($p, $r['warehouse'], $r['available'], $r['reserved'], (int) $r['own_minimum']))->values();
            $total = (int) $rows->sum('available');
            if ($total <= 0 || $total <= $p->alertLevel()) {
                $out->prepend($row($p, null, $total, (int) $rows->sum('reserved'), $p->alertLevel()));
            }

            return $out;
        })->values();
    }
}
