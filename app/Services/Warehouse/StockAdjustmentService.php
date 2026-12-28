<?php

namespace App\Services\Warehouse;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockAdjustment;
use App\Services\BranchStockService;
use App\Services\StaffAlert;
use App\Support\PanelPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    public function request(array $d, array $codes): StockAdjustment
    {
        $adjustment = DB::transaction(function () use ($d, $codes) {
            $this->check(Product::findOrFail($d['product_id']), $d['type'], (int) $d['quantity'], (int) $d['warehouse_id'], $codes);

            return $this->create($d + ['serials' => $codes ?: null, 'requested_by' => auth('staff_web')->id()]);
        });
        StaffAlert::send('Stock adjustment awaiting approval', "{$adjustment->adjustment_number}: {$adjustment->product->product_name}, {$adjustment->type} by {$adjustment->quantity}.", 'stock_adjustment', 'stock-adjustments.index', ['status' => 'pending']);

        return $adjustment;
    }

    public function create(array $d): StockAdjustment
    {
        return StockAdjustment::create($d + ['adjustment_number' => DocNumber::next('stock_adjustments', 'adjustment_number', 'ADJ'), 'status' => 'pending']);
    }

    /** @return array{0:\Illuminate\Support\Collection,1:string[]} units to remove, and new serials to add */
    public function check(Product $product, string $type, int $quantity, int $warehouseId, array $codes): array
    {
        if ($type === 'decrease') {
            $available = StockFigures::available($product->id, $warehouseId);
            if ($available < $quantity) {
                throw ValidationException::withMessages(['quantity' => "{$product->product_name}: only {$available} available in this warehouse, so it cannot go down by {$quantity}."]);
            }

            return [Serials::pickInStock($product, $codes, $quantity, $warehouseId), []];
        }
        if ($product->isSerialized() && $codes) {
            if (count($codes) !== $quantity) {
                Serials::fail("Enter {$quantity} serial number(s), or leave the box empty to generate them.");
            }
            Serials::assertNew($codes);
        }

        return [collect(), $product->isSerialized() ? ($codes ?: array_fill(0, $quantity, null)) : []];
    }

    public function decide(StockAdjustment $adjustment, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($adjustment, $approve, $note) {
            $a = StockAdjustment::whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            $staff = auth('staff_web')->user();
            if ($a->status !== 'pending') {
                throw ValidationException::withMessages(['status' => "{$a->adjustment_number} is already {$a->status}."]);
            }
            if ((int) $a->requested_by === (int) $staff?->id && ! PanelPermission::isSuperAdmin($staff)) {
                throw ValidationException::withMessages(['status' => 'An adjustment must be approved by someone other than the person who asked for it.']);
            }
            if ($approve) {
                [$remove, $add] = $this->check($a->product, $a->type, (int) $a->quantity, (int) $a->warehouse_id, $a->serials ?? []);
                BranchStockService::change($a->product_id, $a->warehouse_id, $a->type === 'increase' ? (int) $a->quantity : -(int) $a->quantity, 'adjustment', $a, "{$a->adjustment_number}: {$a->reason}");
                $remove->each(fn (ProductSerial $s) => $s->update(['status' => 'lost', 'warehouse_id' => null]));
                foreach ($add as $code) {
                    Serials::create($a->product, $code, $a->warehouse_id);
                }
            }
            $a->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $staff?->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
    }
}
