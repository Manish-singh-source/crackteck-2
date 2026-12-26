<?php

namespace App\Services\Warehouse;

use App\Models\EngineerStock;
use App\Models\EngineerStockLog;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Services\BranchStockService;
use App\Services\StaffAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock in the hands of field engineers: issue -> consumed on a service request, or returned and verified.
 */
class EngineerStockService
{
    /** Issue from a warehouse straight to an engineer, optionally answering the engineer's stock request. */
    public function issue(int $engineerId, Product $product, int $warehouseId, int $quantity, array $codes, array $extra, ?Part $request = null): EngineerStock
    {
        return DB::transaction(function () use ($engineerId, $product, $warehouseId, $quantity, $codes, $extra, $request) {
            if ($request) {
                $request = Part::whereKey($request->id)->lockForUpdate()->firstOrFail();
                if ($request->issued_at || ! in_array($request->status, ['pending', 'admin_approved', 'warehouse_approved', 'customer_approved', 'assigned', 'ap_approved'], true)) {
                    $this->fail('This stock request is already issued or closed.');
                }
                if ((int) $request->engineer_id !== $engineerId || (int) $request->part_id !== (int) $product->id) {
                    $this->fail('The engineer and product must match the stock request.');
                }
                if ($quantity > (int) $request->requested_quantity) {
                    $this->fail("The engineer asked for {$request->requested_quantity}; you cannot issue more on this request.");
                }
            }
            $available = StockFigures::available($product->id, $warehouseId, ['part' => $request?->id]);
            if ($available < $quantity) {
                $this->fail("{$product->product_name}: only {$available} available in this warehouse.");
            }
            $serials = Serials::pickInStock($product, $codes, $quantity, $warehouseId);
            $stock = $this->hold($engineerId, $product, $quantity, $serials, $extra + ['warehouse_id' => $warehouseId, 'request_part_id' => $request?->id]);
            BranchStockService::change($product->id, $warehouseId, -$quantity, 'issue', $stock, 'Issued to '.$this->name($stock)." ({$stock->issue_number})");
            $request?->update([
                'requested_quantity' => $quantity, 'warehouse_id' => $warehouseId, 'issued_at' => now(), 'issued_by' => auth('staff_web')->id(), 'warehouse_approved_at' => $request->warehouse_approved_at ?? now(),
                'issued_serials' => $serials->map(fn ($s) => ['id' => $s->id, 'serial' => $s->final_serial])->all() ?: null, 'status' => 'picked', 'picked_at' => now(),
            ]);

            return $stock;
        });
    }

    /** Put units on the engineer's account. The caller has already taken them out of the warehouse. */
    public function hold(int $engineerId, Product $product, int $quantity, Collection $serials, array $extra): EngineerStock
    {
        $stock = EngineerStock::create($extra + [
            'issue_number' => DocNumber::next('engineer_stocks', 'issue_number', 'ISS'), 'engineer_id' => $engineerId, 'product_id' => $product->id,
            'issued_quantity' => $quantity, 'issue_date' => today(), 'issued_by' => auth('staff_web')->id(),
        ]);
        $this->log($stock, 'issue', $quantity, $serials, ['remarks' => $extra['remarks'] ?? null, 'warehouse_id' => $extra['warehouse_id'] ?? null, 'service_request_id' => $stock->requestPart?->request_id]);
        $serials->each(fn (ProductSerial $s) => $s->update(['status' => 'with_engineer', 'warehouse_id' => null, 'engineer_stock_id' => $stock->id]));

        return $stock;
    }

    /** Parts used on a service request, recorded by the office. */
    public function consume(EngineerStock $stock, int $quantity, array $codes, int $serviceRequestId, ?string $remarks): void
    {
        DB::transaction(function () use ($stock, $quantity, $codes, $serviceRequestId, $remarks) {
            $stock = $this->lock($stock, $quantity);
            $part = $stock->requestPart;
            if ($part && $part->request_id) {
                if ((int) $part->request_id !== $serviceRequestId) {
                    $this->fail('This stock was issued for service request '.($part->serviceRequest?->request_id ?? '#'.$part->request_id).'. Record it there, or return it to the warehouse.');
                }
                // Keep the case in step. Without events: the consumption is booked right here.
                $used = min((int) $part->requested_quantity, (int) $part->used_quantity + $quantity);
                Part::withoutEvents(fn () => $part->update(['used_quantity' => $used, 'used_at' => now()] + ($used >= (int) $part->requested_quantity ? ['status' => 'used'] : [])));
            }
            $this->use($stock, $quantity, $this->pickHeld($stock, $codes, $quantity), $serviceRequestId, $remarks);
        });
    }

    /** Usage recorded on the case itself. It never blocks the engineer: what is not on the account is left out. */
    public function consumeForPart(Part $part, int $quantity): void
    {
        if (! $part->part_id) {
            return;
        }
        $lots = EngineerStock::where('request_part_id', $part->id)->lockForUpdate()->get();
        if ($part->request_type === 'stock_in_hand' && $part->engineer_id) {
            $lots = $lots->concat(EngineerStock::where('engineer_id', $part->engineer_id)->where('product_id', $part->part_id)->whereNotIn('id', $lots->modelKeys())->whereNull('request_part_id')->orderBy('id')->lockForUpdate()->get());
        }
        foreach ($lots as $lot) {
            $take = min($quantity, max(0, $lot->free()));
            if ($take > 0) {
                $this->use($lot, $take, $lot->serials()->orderBy('id')->limit($take)->get(), $part->request_id, 'Recorded on the service request');
                $quantity -= $take;
            }
        }
    }

    private function use(EngineerStock $stock, int $quantity, Collection $serials, ?int $serviceRequestId, ?string $remarks): void
    {
        $stock->increment('consumed_quantity', $quantity);
        $serials->each(fn (ProductSerial $s) => $s->update(['status' => 'used']));
        $this->log($stock, 'consume', $quantity, $serials, ['service_request_id' => $serviceRequestId, 'remarks' => $remarks]);
    }

    /** The engineer hands units back. Stock goes up only after the warehouse verifies them. */
    public function requestReturn(EngineerStock $stock, int $quantity, array $codes, int $warehouseId, ?string $remarks): EngineerStockLog
    {
        $log = DB::transaction(function () use ($stock, $quantity, $codes, $warehouseId, $remarks) {
            $stock = $this->lock($stock, $quantity);
            $serials = $this->pickHeld($stock, $codes, $quantity);
            $waiting = $stock->logs()->where('type', 'return')->where('status', 'pending')->get()->pluck('serial_ids')->flatten()->filter();
            if ($twice = $serials->first(fn ($s) => $waiting->contains($s->id))) {
                Serials::fail("Serial {$twice->final_serial} is already waiting for verification.");
            }

            return $this->log($stock, 'return', $quantity, $serials, ['status' => 'pending', 'warehouse_id' => $warehouseId, 'remarks' => $remarks]);
        });
        StaffAlert::send('Engineer return to verify', "{$stock->issue_number}: {$stock->product?->product_name} × {$quantity} from {$this->name($stock)}.", 'engineer_stock', 'engineer-stock.returns');

        return $log;
    }

    /** Warehouse checked the returned units: good ones go to stock, damaged ones to damaged stock. */
    public function verifyReturn(EngineerStockLog $log, bool $accept, int $damaged, array $damagedCodes, ?string $note): void
    {
        DB::transaction(function () use ($log, $accept, $damaged, $damagedCodes, $note) {
            $log = EngineerStockLog::whereKey($log->id)->lockForUpdate()->firstOrFail();
            if ($log->type !== 'return' || $log->status !== 'pending') {
                $this->fail('This return is already verified.');
            }
            $done = ['verified_by' => auth('staff_web')->id(), 'verified_at' => now(), 'remarks' => trim($log->remarks.($note ? ' | '.$note : ''), ' |') ?: null];
            if (! $accept) {
                $log->update(['status' => 'rejected'] + $done);

                return;
            }
            if ($damaged > $log->quantity) {
                $this->fail("Damaged quantity cannot be more than the {$log->quantity} returned.");
            }
            $stock = EngineerStock::whereKey($log->engineer_stock_id)->lockForUpdate()->firstOrFail();
            $product = $stock->product;
            $ids = $log->serial_ids ?? [];
            $bad = Serials::pick($product, $damagedCodes, $damaged, fn ($q) => $q->whereIn('id', $ids), 'part of this return');
            $good = $log->quantity - $damaged;
            $stock->increment('returned_quantity', $log->quantity);
            $log->update(['status' => 'done', 'damaged_quantity' => $damaged] + $done);

            BranchStockService::change($product->id, $log->warehouse_id, $good, 'engineer_return', $stock, 'Returned by '.$this->name($stock)." ({$stock->issue_number})");
            ProductSerial::whereIn('id', $ids)->whereNotIn('id', $bad->pluck('id')->all() ?: [0])->update(['status' => 'active', 'warehouse_id' => $log->warehouse_id, 'engineer_stock_id' => null]);
            if ($damaged) {
                app(DamagedStockService::class)->record($product, $log->warehouse_id, $damaged, $bad->all(), ['source' => 'engineer', 'source_ref' => $stock->issue_number, 'reason' => $note ?: 'Returned damaged by engineer']);
                $bad->each(fn ($s) => $s->update(['engineer_stock_id' => null]));
            }
        });
    }

    /** Units leaving the engineer on a stock transfer, oldest issue first. Case parts stay with their case. @return Collection serials that moved */
    public function giveUp(int $engineerId, Product $product, int $quantity, array $codes, string $ref): Collection
    {
        $lots = $this->transferable($engineerId, $product->id)->lockForUpdate()->orderBy('id')->get();
        $serials = Serials::pick($product, $codes, $quantity, fn ($q) => $q->where('status', 'with_engineer')->whereIn('engineer_stock_id', $lots->modelKeys() ?: [0]), 'held by this engineer');
        $left = $quantity;
        foreach ($lots as $lot) {
            $mine = $serials->where('engineer_stock_id', $lot->id);
            $take = $product->isSerialized() ? $mine->count() : min($left, max(0, $lot->free()));
            if ($take <= 0) {
                continue;
            }
            if ($take > $lot->free()) {
                $this->fail("{$product->product_name}: some of these units are waiting for return verification.");
            }
            $lot->increment('transferred_quantity', $take);
            $this->log($lot, 'transfer', $take, $mine, ['remarks' => $ref]);
            $left -= $take;
        }
        if ($left > 0) {
            $this->fail("{$product->product_name}: the engineer has only ".($quantity - $left).' free to transfer.');
        }

        return $serials;
    }

    public function transferable(int $engineerId, ?int $productId = null)
    {
        return EngineerStock::holding()->where('engineer_id', $engineerId)->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->where(fn ($q) => $q->whereNull('request_part_id')->orWhereHas('requestPart', fn ($p) => $p->whereNull('request_id')));
    }

    private function lock(EngineerStock $stock, int $quantity): EngineerStock
    {
        $stock = EngineerStock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
        if ($quantity > ($free = $stock->free())) {
            $this->fail("The engineer has only {$free} of this issue left to use or return.");
        }

        return $stock;
    }

    private function pickHeld(EngineerStock $stock, array $codes, int $quantity): Collection
    {
        // Older issues may have fewer serials on record than units.
        if (! $stock->serials()->exists()) {
            return collect();
        }

        return Serials::pick($stock->product, $codes, $quantity, fn ($q) => $q->where('status', 'with_engineer')->where('engineer_stock_id', $stock->id), 'with the engineer on this issue');
    }

    private function log(EngineerStock $stock, string $type, int $quantity, Collection $serials, array $extra): EngineerStockLog
    {
        return $stock->logs()->create($extra + ['type' => $type, 'status' => 'done', 'quantity' => $quantity, 'serial_ids' => $serials->pluck('id')->values()->all() ?: null, 'created_by' => auth('staff_web')->id()]);
    }

    private function name(EngineerStock $stock): string
    {
        return trim($stock->engineer?->first_name.' '.$stock->engineer?->last_name);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['quantity' => $message]);
    }
}
