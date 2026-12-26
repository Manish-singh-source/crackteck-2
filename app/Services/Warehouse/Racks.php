<?php

namespace App\Services\Warehouse;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\WarehouseRack;
use App\Models\WarehouseStock;
use App\Services\BranchStockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Which rack stock stands in: per unit for serialized products, per product and warehouse for the rest. */
class Racks
{
    /** Labels for a select, grouped by nothing but the warehouse name. @return array<int,string> */
    public static function options(?int $warehouseId = null): array
    {
        return WarehouseRack::with('warehouse')->active()->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->orderBy('warehouse_id')->orderBy('rack_name')->get()
            ->mapWithKeys(fn ($r) => [$r->id => ($warehouseId ? '' : ($r->warehouse?->name ?? '—').' · ').$r->label()])->all();
    }

    /** Stop when the rack is in another warehouse, switched off or too full. */
    public static function check(?int $rackId, int $quantity, int $warehouseId, Product $product): void
    {
        if (! $rackId || ! $quantity) {
            return;
        }
        $rack = WarehouseRack::whereKey($rackId)->lockForUpdate()->first();
        $why = match (true) {
            ! $rack || $rack->status !== 'active' => 'The rack is not in use any more.',
            (int) $rack->warehouse_id !== $warehouseId => "Rack {$rack->label()} is not in the warehouse of the stock.",
            (int) $rack->quantity > 0 && $rack->freeSpace() < $quantity => "Rack {$rack->label()} has space for {$rack->freeSpace()} more unit(s); {$quantity} of {$product->product_name} to store.",
            default => null,
        };
        if ($why) {
            throw ValidationException::withMessages(['warehouse_rack_id' => $why]);
        }
    }

    /** Rack of a product without serial numbers. */
    public static function store(int $productId, int $warehouseId, ?int $rackId): void
    {
        WarehouseStock::firstOrCreate(['product_id' => $productId, 'warehouse_id' => $warehouseId], ['quantity' => 0])->update(['warehouse_rack_id' => $rackId]);
    }

    /** Move stock to a rack. Without serial numbers: all units of the product that have no rack yet. @param  string[]  $codes */
    public static function place(Product $product, int $warehouseId, int $rackId, array $codes): int
    {
        return DB::transaction(function () use ($product, $warehouseId, $rackId, $codes) {
            Product::whereKey($product->id)->lockForUpdate()->first();
            if ($product->isSerialized()) {
                $here = fn ($q) => $q->whereIn('status', ProductSerial::ON_SHELF)->where('warehouse_id', $warehouseId);
                $units = $codes ? Serials::pick($product, $codes, count($codes), $here, 'in this warehouse') : $here(ProductSerial::where('product_id', $product->id)->whereNull('deleted_at'))->whereNull('warehouse_rack_id')->get();
                $units = $units->where('warehouse_rack_id', '!=', $rackId);
                $n = $units->count();
            } else {
                $row = WarehouseStock::where(['product_id' => $product->id, 'warehouse_id' => $warehouseId])->first();
                $n = $row && (int) $row->warehouse_rack_id !== $rackId ? (int) $row->quantity : 0;
            }
            if (! $n) {
                throw ValidationException::withMessages(['warehouse_rack_id' => 'There are no units to move to this rack.']);
            }
            self::check($rackId, $n, $warehouseId, $product);
            $product->isSerialized() ? $units->each(fn (ProductSerial $s) => $s->update(['warehouse_rack_id' => $rackId])) : self::store($product->id, $warehouseId, $rackId);
            $label = WarehouseRack::find($rackId)->label();
            // One line per serialized unit, so that its own history shows the rack.
            $product->isSerialized() ? $units->each(fn (ProductSerial $s) => BranchStockService::note($product->id, $warehouseId, 1, 'rack', null, "{$s->final_serial} moved to rack {$label}"))
                : BranchStockService::note($product->id, $warehouseId, $n, 'rack', null, "Moved to rack {$label}");

            return $n;
        });
    }
}
