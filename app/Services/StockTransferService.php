<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Staff;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock transfer between warehouses (same branch) or between branches.
 *
 * requested → approved (by someone other than the requester) → dispatched (stock leaves the
 * source warehouse, serials checked) → received (stock lands in the destination).
 * A request can be rejected, or cancelled before dispatch.
 */
class StockTransferService
{
    /**
     * @param  array<int, array{product_id:int, quantity:int}>  $lines
     */
    public function request(int $fromId, int $toId, array $lines, ?string $notes, int $staffId): StockTransfer
    {
        if ($fromId === $toId) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Choose a different destination warehouse.']);
        }
        $from = Warehouse::findOrFail($fromId);
        $to = Warehouse::findOrFail($toId);

        $lines = collect($lines)->filter(fn ($l) => ! empty($l['product_id']) && (int) ($l['quantity'] ?? 0) > 0)
            ->groupBy('product_id')->map(fn ($g, $pid) => ['product_id' => (int) $pid, 'quantity' => (int) $g->sum('quantity')])->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one product with a quantity.']);
        }
        foreach ($lines as $l) {
            $have = BranchStockService::quantity($l['product_id'], $fromId);
            if ($have < $l['quantity']) {
                $name = Product::whereKey($l['product_id'])->value('product_name');
                throw ValidationException::withMessages(['lines' => "{$name}: only {$have} in {$from->name}, {$l['quantity']} requested."]);
            }
        }

        $transfer = DB::transaction(function () use ($from, $to, $lines, $notes, $staffId) {
            $transfer = StockTransfer::create([
                'transfer_number' => $this->nextNumber(),
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                // Different branches (or a warehouse without a branch) make it a branch transfer.
                'transfer_type' => $from->branch_id && $from->branch_id === $to->branch_id ? 'warehouse' : 'branch',
                'status' => 'requested',
                'notes' => $notes,
                'requested_by' => $staffId,
            ]);
            foreach ($lines as $l) {
                $transfer->items()->create($l);
            }

            return $transfer;
        });

        $this->notify($transfer, 'Stock transfer awaiting approval',
            "{$transfer->transfer_number}: {$from->name} → {$to->name}, {$lines->sum('quantity')} unit(s). Needs approval.");

        return $transfer;
    }

    public function approve(StockTransfer $transfer, int $staffId, ?string $note): void
    {
        $this->expect($transfer, ['requested']);
        if ((int) $transfer->requested_by === $staffId && ! $this->isSuperAdmin($staffId)) {
            throw ValidationException::withMessages(['transfer' => 'A transfer must be approved by someone other than the person who requested it.']);
        }
        $transfer->update(['status' => 'approved', 'approved_by' => $staffId, 'approved_at' => now(), 'decision_note' => $note]);
        $this->notify($transfer, 'Stock transfer approved', "{$transfer->transfer_number} approved. The source warehouse can dispatch it.");
    }

    public function reject(StockTransfer $transfer, int $staffId, string $note): void
    {
        $this->expect($transfer, ['requested']);
        $transfer->update(['status' => 'rejected', 'approved_by' => $staffId, 'approved_at' => now(), 'decision_note' => $note]);
        $this->notify($transfer, 'Stock transfer rejected', "{$transfer->transfer_number} rejected: {$note}");
    }

    public function cancel(StockTransfer $transfer, string $note): void
    {
        $this->expect($transfer, ['requested', 'approved']);
        $transfer->update(['status' => 'cancelled', 'decision_note' => $note]);
    }

    /**
     * Stock leaves the source warehouse. Serial-tracked products need one serial per unit, in stock
     * at the source warehouse.
     *
     * @param  array<int, string>  $serialsByItem  item id => "SN1, SN2"
     */
    public function dispatch(StockTransfer $transfer, array $serialsByItem, int $staffId): void
    {
        DB::transaction(function () use ($transfer, $serialsByItem, $staffId) {
            $transfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $this->expect($transfer, ['approved']);

            foreach ($transfer->items()->with('product')->get() as $item) {
                $name = $item->product?->product_name ?? 'Product #'.$item->product_id;
                $have = BranchStockService::quantity($item->product_id, $transfer->from_warehouse_id);
                if ($have < $item->quantity) {
                    throw ValidationException::withMessages(['transfer' => "{$name}: only {$have} left in the source warehouse, {$item->quantity} to send."]);
                }

                $serialIds = [];
                if (ProductSerial::where('product_id', $item->product_id)->exists()) {
                    $codes = array_values(array_unique(preg_split('/[\s,]+/', (string) ($serialsByItem[$item->id] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
                    if (count($codes) !== (int) $item->quantity) {
                        throw ValidationException::withMessages(['transfer' => "{$name}: scan exactly {$item->quantity} serial number(s) (got ".count($codes).').']);
                    }
                    foreach ($codes as $code) {
                        $serial = ProductSerial::where(fn ($q) => $q->where('auto_generated_serial', $code)->orWhere('manual_serial', $code))->lockForUpdate()->first();
                        if (! $serial || (int) $serial->product_id !== (int) $item->product_id) {
                            throw ValidationException::withMessages(['transfer' => "Serial {$code} is not a unit of {$name}."]);
                        }
                        if ($serial->status !== 'active' || (int) $serial->warehouse_id !== (int) $transfer->from_warehouse_id) {
                            throw ValidationException::withMessages(['transfer' => "Serial {$code} is not in stock at the source warehouse."]);
                        }
                        $serialIds[] = $serial->id;
                    }
                    // In transit: the unit belongs to no warehouse until it is received.
                    ProductSerial::whereIn('id', $serialIds)->update(['warehouse_id' => null, 'status' => 'inactive']);
                }
                $item->update(['serial_ids' => $serialIds ?: null]);

                $this->moveOut($item->product_id, $transfer, (int) $item->quantity);
            }

            $transfer->update(['status' => 'dispatched', 'dispatched_by' => $staffId, 'dispatched_at' => now()]);
        });

        $this->notify($transfer->fresh(), 'Stock transfer dispatched', "{$transfer->transfer_number} is on its way to {$transfer->toWarehouse?->name}. Confirm receipt when it arrives.");
    }

    public function receive(StockTransfer $transfer, int $staffId): void
    {
        DB::transaction(function () use ($transfer, $staffId) {
            $transfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $this->expect($transfer, ['dispatched']);

            foreach ($transfer->items as $item) {
                $this->moveIn($item->product_id, $transfer, (int) $item->quantity);
                if ($item->serial_ids) {
                    ProductSerial::whereIn('id', $item->serial_ids)->update(['warehouse_id' => $transfer->to_warehouse_id, 'status' => 'active']);
                }
            }
            $transfer->update(['status' => 'received', 'received_by' => $staffId, 'received_at' => now()]);
        });

        $this->notify($transfer->fresh(), 'Stock transfer received', "{$transfer->transfer_number} received at {$transfer->toWarehouse?->name}.");
    }

    /** Units in transit are out of the source but not yet in the destination; the company total is unchanged. */
    private function moveOut(int $productId, StockTransfer $t, int $qty): void
    {
        $this->rawAdjust($productId, $t->from_warehouse_id, -$qty, 'transfer_out', $t, "Sent to {$t->toWarehouse?->name} ({$t->transfer_number})");
    }

    private function moveIn(int $productId, StockTransfer $t, int $qty): void
    {
        $this->rawAdjust($productId, $t->to_warehouse_id, $qty, 'transfer_in', $t, "Received from {$t->fromWarehouse?->name} ({$t->transfer_number})");
    }

    private function rawAdjust(int $productId, int $warehouseId, int $delta, string $type, StockTransfer $t, string $note): void
    {
        $row = \App\Models\WarehouseStock::lockForUpdate()->firstOrCreate(['warehouse_id' => $warehouseId, 'product_id' => $productId], ['quantity' => 0]);
        $before = (int) $row->quantity;
        $row->update(['quantity' => $before + $delta]);
        \App\Models\StockMovement::create([
            'product_id' => $productId, 'warehouse_id' => $warehouseId, 'movement_type' => $type, 'quantity' => abs($delta),
            'stock_before' => $before, 'stock_after' => $before + $delta, 'reference_type' => StockTransfer::class,
            'reference_id' => $t->id, 'created_by' => auth('staff_web')->id(), 'notes' => $note,
        ]);
    }

    private function expect(StockTransfer $transfer, array $statuses): void
    {
        if (! in_array($transfer->status, $statuses, true)) {
            throw ValidationException::withMessages(['transfer' => "{$transfer->transfer_number} is {$transfer->statusLabel()}; this step is not possible now."]);
        }
    }

    private function isSuperAdmin(int $staffId): bool
    {
        return (bool) Staff::find($staffId)?->hasRole(config('panel_permissions.super_admin_role'));
    }

    private function nextNumber(): string
    {
        $prefix = 'STR-'.now()->format('Ym').'-';
        $last = StockTransfer::where('transfer_number', 'like', $prefix.'%')->lockForUpdate()->max('transfer_number');

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function notify(StockTransfer $transfer, string $title, string $body): void
    {
        StaffAlert::send($title, $body, "stock_transfer", "stock-transfers.show", [$transfer->id]);
    }
}
