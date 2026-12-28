<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Staff;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Warehouse\DamagedStockService;
use App\Services\Warehouse\DocNumber;
use App\Services\Warehouse\EngineerStockService;
use App\Services\Warehouse\Racks;
use App\Services\Warehouse\Serials;
use App\Services\Warehouse\StockFigures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock transfer between warehouses, branches and engineers.
 *
 * requested (the units are reserved) → approved (by someone other than the requester) → dispatched (stock
 * leaves the source, serials checked) → received in one or more parts. Units that arrive damaged go to damaged
 * stock; units that never arrive are written off as missing when the transfer is closed.
 *
 * Company total (products.stock_quantity): unchanged while units move between warehouses, lower once units go to an
 * engineer, higher when they come back.
 */
class StockTransferService
{
    public function __construct(private EngineerStockService $engineers) {}

    /**
     * @param  string  $from  "w:ID" (warehouse) or "e:ID" (engineer)
     * @param  string  $to  same
     * @param  array<int, array{product_id:int, quantity:int, serials?:string, warehouse_rack_id?:int}>  $lines  serial numbers are needed when serialized stock leaves a warehouse
     */
    public function request(string $from, string $to, array $lines, ?string $notes, int $staffId, ?string $date = null, ?string $reason = null): StockTransfer
    {
        if ($from === $to) {
            throw ValidationException::withMessages(['to' => 'Choose a different destination.']);
        }
        [$fromWh, $fromEng] = $this->place($from, 'from');
        [$toWh, $toEng] = $this->place($to, 'to');

        $lines = collect($lines)->filter(fn ($l) => ! empty($l['product_id']) && (int) ($l['quantity'] ?? 0) > 0)
            ->groupBy('product_id')->map(fn ($g, $pid) => ['product_id' => (int) $pid, 'quantity' => (int) $g->sum('quantity'), 'warehouse_rack_id' => $g->first()['warehouse_rack_id'] ?? null, 'codes' => Serials::parse($g->map(fn ($l) => $l['serials'] ?? '')->implode("\n"))])->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one product with a quantity.']);
        }

        $transfer = DB::transaction(function () use ($fromWh, $fromEng, $toWh, $toEng, $lines, $notes, $staffId, $date, $reason) {
            $transfer = StockTransfer::create([
                'transfer_number' => DocNumber::next('stock_transfers', 'transfer_number', 'STR'),
                'from_warehouse_id' => $fromWh?->id, 'to_warehouse_id' => $toWh?->id, 'from_engineer_id' => $fromEng?->id, 'to_engineer_id' => $toEng?->id,
                // Different branches (or a warehouse without a branch) make it a branch transfer.
                'transfer_type' => $fromEng || $toEng ? 'engineer' : ($fromWh->branch_id && $fromWh->branch_id === $toWh->branch_id ? 'warehouse' : 'branch'),
                'transfer_date' => $date ?: today(), 'status' => 'requested', 'reason' => $reason, 'notes' => $notes, 'requested_by' => $staffId,
            ]);
            foreach ($lines as $l) {
                $product = Product::whereKey($l['product_id'])->lockForUpdate()->firstOrFail();
                if ($toWh && $l['warehouse_rack_id']) {
                    Racks::check((int) $l['warehouse_rack_id'], $l['quantity'], $toWh->id, $product);
                }
                $transfer->items()->create(['product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'warehouse_rack_id' => $toWh ? $l['warehouse_rack_id'] : null]);
            }
            $this->assertAvailable($transfer);
            if ($fromWh) {
                // The exact units are chosen now, so nobody else can sell or issue them while the transfer waits.
                foreach ($transfer->items()->with('product')->get() as $item) {
                    $units = Serials::pickInStock($item->product, $lines->firstWhere('product_id', $item->product_id)['codes'], (int) $item->quantity, $fromWh->id);
                    Serials::reserve($units);
                    $item->update(['serial_ids' => $units->pluck('id')->all() ?: null]);
                }
            }

            return $transfer;
        });

        $this->notify($transfer, 'Stock transfer awaiting approval', "{$transfer->transfer_number}: {$transfer->fromName()} → {$transfer->toName()}, {$lines->sum('quantity')} unit(s). Needs approval.");

        return $transfer;
    }

    public function approve(StockTransfer $transfer, int $staffId, ?string $note): void
    {
        DB::transaction(function () use ($transfer, $staffId, $note) {
            $transfer = $this->lock($transfer, ['requested']);
            if ((int) $transfer->requested_by === $staffId && ! $this->isSuperAdmin($staffId)) {
                throw ValidationException::withMessages(['transfer' => 'A transfer must be approved by someone other than the person who requested it.']);
            }
            $this->assertAvailable($transfer);
            $transfer->update(['status' => 'approved', 'approved_by' => $staffId, 'approved_at' => now(), 'decision_note' => $note]);
        });
        $this->notify($transfer, 'Stock transfer approved', "{$transfer->transfer_number} approved. It can be dispatched from {$transfer->fromName()}.");
    }

    public function reject(StockTransfer $transfer, int $staffId, string $note): void
    {
        DB::transaction(function () use ($transfer, $staffId, $note) {
            $transfer = $this->lock($transfer, ['requested']);
            $this->releaseUnits($transfer);
            $transfer->update(['status' => 'rejected', 'approved_by' => $staffId, 'approved_at' => now(), 'decision_note' => $note]);
        });
        $this->notify($transfer, 'Stock transfer rejected', "{$transfer->transfer_number} rejected: {$note}");
    }

    public function cancel(StockTransfer $transfer, string $note): void
    {
        DB::transaction(function () use ($transfer, $note) {
            $transfer = $this->lock($transfer, ['requested', 'approved']);
            $this->releaseUnits($transfer);
            $transfer->update(['status' => 'cancelled', 'decision_note' => $note]);
        });
    }

    private function releaseUnits(StockTransfer $transfer): void
    {
        $transfer->items()->get()->each(function (StockTransferItem $item) {
            Serials::release($item->serial_ids ?? []);
            $item->update(['serial_ids' => null]);
        });
    }

    /**
     * Stock leaves the source. Serialized products need one serial per unit.
     *
     * @param  array<int, string>  $serialsByItem  item id => "SN1, SN2"
     */
    public function dispatch(StockTransfer $transfer, array $serialsByItem, int $staffId): void
    {
        DB::transaction(function () use ($transfer, $serialsByItem, $staffId) {
            $transfer = $this->lock($transfer, ['approved']);

            foreach ($transfer->items()->get() as $item) {
                $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                $qty = (int) $item->quantity;
                $codes = Serials::parse($serialsByItem[$item->id] ?? null);

                if ($transfer->from_engineer_id) {
                    $serials = $this->engineers->giveUp($transfer->from_engineer_id, $product, $qty, $codes, "Transfer {$transfer->transfer_number} to {$transfer->toName()}");
                } else {
                    $have = StockFigures::available($product->id, $transfer->from_warehouse_id, ['transfer' => $transfer->id]);
                    if ($have < $qty) {
                        throw ValidationException::withMessages(['transfer' => "{$product->product_name}: only {$have} available in {$transfer->fromName()}, {$qty} to send."]);
                    }
                    // Transfers requested before units were chosen up front pick them here.
                    $serials = $item->serial_ids ? Serials::matchAll($product, $item->serial_ids, $codes, 'on this transfer') : Serials::pickInStock($product, $codes, $qty, $transfer->from_warehouse_id);
                    $note = "Sent to {$transfer->toName()} ({$transfer->transfer_number})";
                    $transfer->to_engineer_id
                        ? BranchStockService::change($product->id, $transfer->from_warehouse_id, -$qty, 'transfer_out', $transfer, $note)
                        : $this->rawAdjust($product->id, $transfer->from_warehouse_id, -$qty, 'transfer_out', $transfer, $note);
                }
                // In transit: the unit belongs to no location until it is received.
                $serials->each(fn (ProductSerial $s) => $s->update(['status' => 'in_transit', 'warehouse_id' => null, 'engineer_stock_id' => null]));
                $item->update(['serial_ids' => $serials->pluck('id')->all() ?: null]);
            }

            $transfer->update(['status' => 'dispatched', 'dispatched_by' => $staffId, 'dispatched_at' => now()]);
        });

        $this->notify($transfer->fresh(), 'Stock transfer dispatched', "{$transfer->transfer_number} is on its way to {$transfer->toName()}. Confirm receipt when it arrives.");
    }

    /**
     * Book what arrived. $close ends the transfer: whatever is still outstanding is written off as missing.
     *
     * @param  array<int, array{received?:int, damaged?:int, serials?:string, damaged_serials?:string}>  $lines  by item id
     */
    public function receive(StockTransfer $transfer, array $lines, bool $close, ?string $note, int $staffId): StockTransfer
    {
        $transfer = DB::transaction(function () use ($transfer, $lines, $close, $note, $staffId) {
            $transfer = $this->lock($transfer, ['dispatched', 'partial']);
            $any = false;
            $open = 0;

            foreach ($transfer->items()->get() as $item) {
                $line = $lines[$item->id] ?? [];
                $good = max(0, (int) ($line['received'] ?? 0));
                $damaged = max(0, (int) ($line['damaged'] ?? 0));
                $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                $left = $item->outstanding();
                if ($good + $damaged > $left) {
                    throw ValidationException::withMessages(['transfer' => "{$product->product_name}: only {$left} still in transit, ".($good + $damaged).' entered.']);
                }
                $missing = $close ? $left - $good - $damaged : 0;
                if ($good + $damaged + $missing === 0) {
                    $open += $left;

                    continue;
                }
                $any = true;
                [$goodSerials, $badSerials, $lost] = $this->splitSerials($item, $product, $good, $damaged, $line, $close);
                $rack = (int) ($line['warehouse_rack_id'] ?? 0) ?: null;
                if ($transfer->to_warehouse_id) {
                    Racks::check($rack, $good, $transfer->to_warehouse_id, $product);
                }
                $this->arrive($transfer, $product, $good, $goodSerials, $rack);
                if ($rack) {
                    $item->warehouse_rack_id = $rack;
                }

                if ($damaged) {
                    $this->writeOff($transfer, $product, $damaged, 'transfer_damage');
                    app(DamagedStockService::class)->record($product, $transfer->to_warehouse_id ?? $transfer->from_warehouse_id ?? BranchStockService::defaultWarehouseId(), $damaged, $badSerials->all(),
                        ['source' => 'transfer', 'source_ref' => $transfer->transfer_number, 'reason' => $note ?: 'Damaged in transfer']);
                }
                if ($missing) {
                    $this->writeOff($transfer, $product, $missing, 'transfer_loss');
                    $lost->each(fn (ProductSerial $s) => $s->update(['status' => 'lost']));
                }
                $item->update(['received_quantity' => $item->received_quantity + $good, 'damaged_quantity' => $item->damaged_quantity + $damaged, 'missing_quantity' => $missing]);
                $open += $item->outstanding();
            }
            if (! $any) {
                throw ValidationException::withMessages(['transfer' => 'Enter the quantity that arrived.']);
            }
            if ($transfer->items()->where(fn ($q) => $q->where('missing_quantity', '>', 0)->orWhere('damaged_quantity', '>', 0))->exists() && ! $note && ! $transfer->discrepancy_note) {
                throw ValidationException::withMessages(['transfer' => 'Units are missing or damaged: write what happened in the note.']);
            }
            $transfer->update(['status' => $open > 0 ? 'partial' : 'received', 'received_by' => $staffId, 'received_at' => now()] + ($note ? ['discrepancy_note' => mb_substr(trim($transfer->discrepancy_note.' '.$note), 0, 500)] : []));

            return $transfer;
        });

        $this->notify($transfer, 'Stock transfer '.strtolower($transfer->statusLabel()), "{$transfer->transfer_number}: {$transfer->statusLabel()} at {$transfer->toName()}.");

        return $transfer;
    }

    /** @return array{0:Collection,1:Collection,2:Collection} good, damaged, and (when closing) missing units */
    private function splitSerials(StockTransferItem $item, Product $product, int $good, int $damaged, array $line, bool $close): array
    {
        $waiting = ProductSerial::whereIn('id', $item->serial_ids ?? [])->whereIn('status', ['in_transit', 'inactive'])->whereNull('warehouse_id')->get();
        if ($waiting->isEmpty()) {
            return [collect(), collect(), collect()];
        }
        $scope = fn ($q) => $q->whereIn('id', $waiting->pluck('id')->all());
        $bad = Serials::pick($product, Serials::parse($line['damaged_serials'] ?? null), $damaged, $scope, 'in transit on this transfer');
        $rest = $waiting->whereNotIn('id', $bad->pluck('id')->all())->values();
        $ok = Serials::pick($product, Serials::parse($line['serials'] ?? null), $good, $scope, 'in transit on this transfer');
        if ($ok->pluck('id')->intersect($bad->pluck('id'))->isNotEmpty()) {
            Serials::fail("{$product->product_name}: a serial number is entered as both good and damaged.");
        }

        return [$ok, $bad, $close ? $rest->whereNotIn('id', $ok->pluck('id'))->values() : collect()];
    }

    private function arrive(StockTransfer $t, Product $product, int $qty, Collection $serials, ?int $rackId): void
    {
        if (! $qty) {
            return;
        }
        if ($t->to_engineer_id) {
            $this->engineers->hold($t->to_engineer_id, $product, $qty, $serials, ['warehouse_id' => $t->from_warehouse_id, 'stock_transfer_id' => $t->id, 'remarks' => "Transfer {$t->transfer_number} from {$t->fromName()}"]);

            return;
        }
        $note = "Received from {$t->fromName()} ({$t->transfer_number})";
        $t->from_engineer_id
            ? BranchStockService::change($product->id, $t->to_warehouse_id, $qty, 'transfer_in', $t, $note)
            : $this->rawAdjust($product->id, $t->to_warehouse_id, $qty, 'transfer_in', $t, $note);
        $serials->each(fn (ProductSerial $s) => $s->update(['status' => 'active', 'warehouse_id' => $t->to_warehouse_id, 'warehouse_rack_id' => $rackId]));
        if ($rackId && ! $product->isSerialized()) {
            Racks::store($product->id, $t->to_warehouse_id, $rackId);
        }
    }

    /** Units sent between warehouses still count in the company total until they are lost or damaged. */
    private function writeOff(StockTransfer $t, Product $product, int $qty, string $type): void
    {
        if ($t->from_warehouse_id && $t->to_warehouse_id) {
            BranchStockService::silently(fn () => $product->update(['stock_quantity' => (int) $product->stock_quantity - $qty]));
        }
        BranchStockService::note($product->id, $t->to_warehouse_id ?? $t->from_warehouse_id, $qty, $type, $t, "{$t->transfer_number} from {$t->fromName()} to {$t->toName()}");
    }

    private function rawAdjust(int $productId, int $warehouseId, int $delta, string $type, StockTransfer $t, string $note): void
    {
        $row = WarehouseStock::lockForUpdate()->firstOrCreate(['warehouse_id' => $warehouseId, 'product_id' => $productId], ['quantity' => 0]);
        $before = (int) $row->quantity;
        $row->update(['quantity' => $before + $delta]);
        \App\Models\StockMovement::create([
            'product_id' => $productId, 'warehouse_id' => $warehouseId, 'movement_type' => $type, 'quantity' => abs($delta),
            'stock_before' => $before, 'stock_after' => $before + $delta, 'reference_type' => StockTransfer::class,
            'reference_id' => $t->id, 'created_by' => auth('staff_web')->id(), 'notes' => $note,
        ]);
    }

    /** Units the source can give for one product. */
    public function availableAt(StockTransfer $t, Product $product): int
    {
        return $t->from_engineer_id
            ? (int) $this->engineers->transferable($t->from_engineer_id, $product->id)->get()->sum(fn ($s) => $s->free())
            : StockFigures::available($product->id, $t->from_warehouse_id, ['transfer' => $t->id]);
    }

    private function assertAvailable(StockTransfer $transfer): void
    {
        foreach ($transfer->items()->with('product')->get() as $item) {
            $have = $this->availableAt($transfer, $item->product);
            if ($have < $item->quantity) {
                throw ValidationException::withMessages(['lines' => "{$item->product->product_name}: only {$have} available at {$transfer->fromName()}, {$item->quantity} requested."]);
            }
        }
    }

    /** @return array{0:?Warehouse,1:?Staff} */
    private function place(string $code, string $field): array
    {
        [$kind, $id] = array_pad(explode(':', $code, 2), 2, null);
        $warehouse = $kind === 'w' ? Warehouse::where('status', 'active')->find($id) : null;
        $engineer = $kind === 'e' ? Staff::where('staff_role', 'engineer')->where('status', 'active')->find($id) : null;
        if (! $warehouse && ! $engineer) {
            throw ValidationException::withMessages([$field => 'Choose an active warehouse or engineer.']);
        }

        return [$warehouse, $engineer];
    }

    private function lock(StockTransfer $transfer, array $statuses): StockTransfer
    {
        $transfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
        if (! in_array($transfer->status, $statuses, true)) {
            throw ValidationException::withMessages(['transfer' => "{$transfer->transfer_number} is {$transfer->statusLabel()}; this step is not possible now."]);
        }

        return $transfer;
    }

    private function isSuperAdmin(int $staffId): bool
    {
        return (bool) Staff::find($staffId)?->hasRole(config('panel_permissions.super_admin_role'));
    }

    private function notify(StockTransfer $transfer, string $title, string $body): void
    {
        StaffAlert::send($title, $body, 'stock_transfer', 'stock-transfers.show', [$transfer->id]);
    }
}
