<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\InventoryUpdateLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Stock of an e-commerce order. Goods leave stock when the order is placed; those movements name the order,
 * so the same units can go back to the same warehouse, once, when it is cancelled.
 */
class OrderStock
{
    /** Stages in which the goods are still in the warehouse. */
    private const IN_WAREHOUSE = ['pending', 'admin_approved', 'assigned_delivery_man', 'order_accepted'];

    /** @return array<int,array<int,int>> product => [warehouse => units this order holds] */
    public static function sources(Order $order): array
    {
        $out = [];
        $rows = StockMovement::where(['reference_type' => Order::class, 'reference_id' => $order->id])->whereNotNull('warehouse_id')->groupBy('product_id', 'warehouse_id')
            ->selectRaw('product_id, warehouse_id, SUM(CAST(stock_before AS SIGNED) - CAST(stock_after AS SIGNED)) units')->get();
        foreach ($rows as $r) {
            $out[(int) $r->product_id][(int) $r->warehouse_id] = (int) $r->units;
        }

        return $out;
    }

    /** What still has to come back. Orders from before the movements named the order are read from the inventory log. */
    private static function held(Order $order): array
    {
        if ($sources = self::sources($order)) {
            return array_filter(array_map(fn ($w) => array_filter($w, fn ($n) => $n > 0), $sources));
        }
        $out = [];
        $rows = InventoryUpdateLog::where('ecommerce_order_id', $order->id)->whereIn('update_type', ['order_placed', 'order_cancelled'])->groupBy('product_id')
            ->selectRaw('product_id, SUM(CAST(old_quantity AS SIGNED) - CAST(new_quantity AS SIGNED)) units')->pluck('units', 'product_id');
        foreach ($rows as $productId => $units) {
            if ($units > 0) {
                $out[(int) $productId][(int) (Product::whereKey($productId)->value('warehouse_id') ?: BranchStockService::defaultWarehouseId())] = (int) $units;
            }
        }

        return $out;
    }

    public static function isHeld(Order $order): bool
    {
        return self::held($order) !== [];
    }

    /** The units handed over may come from another warehouse than the one the order was booked on. Call inside a transaction. */
    public static function pickedFrom(Order $order, iterable $serials): void
    {
        $sources = self::sources($order);
        foreach (collect($serials)->whereNotNull('warehouse_id')->groupBy('product_id') as $productId => $units) {
            if (! isset($sources[$productId])) {
                continue; // older order: its warehouse is not known
            }
            $extra = $sources[$productId]; // booked but not picked there (+), picked but not booked there (-)
            foreach ($units->countBy('warehouse_id') as $warehouseId => $n) {
                $extra[$warehouseId] = ($extra[$warehouseId] ?? 0) - $n;
            }
            foreach ($extra as $to => $over) {
                foreach (array_keys($extra) as $from) {
                    $n = min($over, -$extra[$from]);
                    if ($n > 0) {
                        BranchStockService::rebook((int) $productId, $from, $to, $n, $order, "{$order->order_number}: picked in another warehouse than booked");
                        $over -= $n;
                        $extra[$from] += $n;
                    }
                }
            }
        }
    }

    /** Put the goods of an order back in stock. Safe to call twice: only what is still held comes back. */
    public static function giveBack(Order $order, string $note): bool
    {
        return DB::transaction(function () use ($order, $note) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            $held = self::held($order);
            foreach ($held as $productId => $warehouses) {
                foreach ($warehouses as $warehouseId => $units) {
                    $before = (int) Product::whereKey($productId)->lockForUpdate()->value('stock_quantity');
                    BranchStockService::change($productId, $warehouseId, $units, 'order_cancelled', $order, "{$order->order_number}: {$note}");
                    InventoryUpdateLog::create(['product_id' => $productId, 'ecommerce_order_id' => $order->id, 'order_number' => $order->order_number, 'old_quantity' => $before, 'ordered_quantity' => $units, 'new_quantity' => $before + $units, 'update_type' => 'order_cancelled', 'notes' => $note]);
                }
            }
            if ($held) {
                $ids = $order->orderItems()->get()->flatMap(fn ($i) => $i->serialIds())->all();
                ProductSerial::whereIn('id', $ids ?: [0])->whereIn('status', ['sold', 'dispatched'])->get()->each(fn ($s) => $s->update(['status' => 'active']));
                $order->orderItems()->whereNotIn('item_status', ['delivered', 'returned'])->update(['item_status' => 'cancelled']);
            }

            return $held !== [];
        });
    }

    /** Called by the Order model for every cancellation: office, website or app. */
    public static function cancelled(Order $order, ?string $from): void
    {
        try {
            // The coupon of a cancelled app order can be used again.
            if ($order->source_platform === 'mobile_app') {
                CouponUsage::where('order_id', $order->id)->get()->each(function (CouponUsage $usage) {
                    Coupon::whereKey($usage->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                    $usage->delete();
                });
            }
            if (in_array($from, self::IN_WAREHOUSE, true)) {
                self::giveBack($order, 'order cancelled');
            } elseif ($from === 'product_taken') {
                // The delivery person has the goods: the office confirms when they are back.
                app(OrderDeliveryService::class)->tellCancelledOnTheWay($order);
            }
        } catch (\Throwable $e) {
            report($e); // the order page still offers "Goods are back"
        }
    }

    public static function deleting(Order $order): void
    {
        if (in_array($order->status, self::IN_WAREHOUSE, true)) {
            self::giveBack($order, 'order deleted');
        }
    }
}
