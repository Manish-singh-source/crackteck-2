<?php

namespace App\Services\Warehouse;

use App\Models\DamagedStock;
use App\Models\EngineerStock;
use App\Services\BranchStockService;
use Illuminate\Support\Facades\DB;

/**
 * Stock figures per product and warehouse.
 *
 * Physical  = good units on the shelf (warehouse_stocks).
 * Reserved  = promised but not handed out yet: approved transfers waiting for dispatch, and approved part /
 *             engineer stock requests waiting for issue. Worked out from those documents, never stored.
 * Available = Physical - Reserved.
 * Damaged and engineer-held units are already out of Physical and shown on their own.
 */
class StockFigures
{
    /** Part requests that will take stock from the warehouse. */
    private const PART_RESERVING = ['customer_approved', 'warehouse_approved', 'assigned', 'ap_approved'];

    private const ENGINEER_RESERVING = ['admin_approved', 'warehouse_approved', 'customer_approved', 'assigned', 'ap_approved'];

    /** @return array<string,int> "product:warehouse" => units. $except: ['transfer' => id, 'part' => id] */
    public static function reserved(?int $productId = null, array $except = []): array
    {
        $out = [];
        $add = function ($rows) use (&$out) {
            foreach ($rows as $r) {
                $key = $r->product_id.':'.$r->warehouse_id;
                $out[$key] = ($out[$key] ?? 0) + (int) $r->qty;
            }
        };
        $add(DB::table('stock_transfer_items as i')->join('stock_transfers as t', 't.id', '=', 'i.stock_transfer_id')
            ->where('t.status', 'approved')->whereNotNull('t.from_warehouse_id')
            ->when($productId, fn ($q) => $q->where('i.product_id', $productId))->when($except['transfer'] ?? null, fn ($q, $id) => $q->where('t.id', '!=', $id))
            ->groupBy('i.product_id', 't.from_warehouse_id')->get(['i.product_id', 't.from_warehouse_id as warehouse_id', DB::raw('SUM(i.quantity) qty')]));
        $add(DB::table('service_request_product_request_parts as r')->join('products as p', 'p.id', '=', 'r.part_id')
            ->whereNull('r.deleted_at')->whereNull('r.issued_at')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('r.request_type', '!=', 'stock_in_hand')->whereIn('r.status', self::PART_RESERVING))
                ->orWhere(fn ($w) => $w->where('r.request_type', 'stock_in_hand')->whereNull('r.request_id')->whereIn('r.status', self::ENGINEER_RESERVING)))
            ->when($productId, fn ($q) => $q->where('r.part_id', $productId))->when($except['part'] ?? null, fn ($q, $id) => $q->where('r.id', '!=', $id))
            ->get(['r.part_id as product_id', DB::raw('COALESCE(r.warehouse_id, p.warehouse_id) as warehouse_id'), 'r.requested_quantity as qty']));

        return $out;
    }

    public static function available(int $productId, int $warehouseId, array $except = []): int
    {
        return BranchStockService::quantity($productId, $warehouseId) - (self::reserved($productId, $except)["{$productId}:{$warehouseId}"] ?? 0);
    }

    /** @return array<string,int> */
    public static function damaged(): array
    {
        return DB::table('damaged_stocks')->whereIn('status', DamagedStock::OPEN)->groupBy('product_id', 'warehouse_id')
            ->get(['product_id', 'warehouse_id', DB::raw('SUM(quantity) qty')])->mapWithKeys(fn ($r) => ["{$r->product_id}:{$r->warehouse_id}" => (int) $r->qty])->all();
    }

    /** Units held by engineers, against the warehouse that issued them (0 when it is not known). @return array<string,int> */
    public static function engineerHeld(): array
    {
        return DB::table('engineer_stocks')->groupBy('product_id', 'warehouse_id')
            ->get(['product_id', 'warehouse_id', DB::raw('SUM('.EngineerStock::HELD_SQL.') qty')])
            ->mapWithKeys(fn ($r) => [$r->product_id.':'.(int) $r->warehouse_id => (int) $r->qty])->all();
    }

    /** Units on their way between locations. @return array<int,int> product => units */
    public static function inTransit(): array
    {
        return DB::table('stock_transfer_items as i')->join('stock_transfers as t', 't.id', '=', 'i.stock_transfer_id')->whereIn('t.status', ['dispatched', 'partial'])
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(CAST(i.quantity AS SIGNED) - i.received_quantity - i.damaged_quantity - i.missing_quantity) qty')->pluck('qty', 'i.product_id')->map(fn ($q) => (int) $q)->all();
    }
}
