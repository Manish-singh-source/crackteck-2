<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductSerial;
use App\Models\ScrapItem;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WarrantyService
{
    /**
     * Create warranty records for every unit of a delivered order whose product
     * has a warranty duration. Safe to call more than once: units that already
     * have a warranty are skipped.
     */
    public function createFromOrder(Order $order): int
    {
        $order->loadMissing(['orderItems.product', 'orderItems.productSerial', 'customer']);

        $startDate = ($order->delivered_at ?? now())->toDateString();
        $created = 0;

        DB::transaction(function () use ($order, $startDate, &$created) {
            foreach ($order->orderItems as $item) {
                $months = (int) ($item->product?->company_warranty_months ?? 0);
                if ($months <= 0 || $item->item_status === 'cancelled') {
                    continue;
                }

                $alreadyCreated = Warranty::withTrashed()->where('order_item_id', $item->id)->count();
                $units = max(1, (int) $item->quantity) - $alreadyCreated;

                for ($i = 0; $i < $units; $i++) {
                    // Only the first unit can use the order item's serial (an item carries at most one).
                    $serial = ($i === 0 && $alreadyCreated === 0) ? $item->productSerial : null;
                    $serialNumber = $serial ? ($serial->manual_serial ?: $serial->auto_generated_serial) : null;

                    if ($serialNumber && Warranty::withTrashed()->where('serial_number', $serialNumber)->exists()) {
                        $serialNumber = null; // already registered elsewhere; staff can fix it manually
                    }

                    Warranty::create([
                        'product_id' => $item->product_id,
                        'product_serial_id' => $serialNumber ? $serial->id : null,
                        'serial_number' => $serialNumber,
                        'original_serial_number' => $serialNumber,
                        'customer_id' => $order->customer_id,
                        'customer_name' => trim(($order->customer->first_name ?? '').' '.($order->customer->last_name ?? '')) ?: null,
                        'customer_phone' => $order->customer->phone ?? null,
                        'order_id' => $order->id,
                        'order_item_id' => $item->id,
                        'source' => 'order',
                        'warranty_months' => $months,
                        'start_date' => $startDate,
                        'end_date' => Warranty::calculateEndDate($startDate, $months),
                    ]);
                    $created++;
                }
            }
        });

        return $created;
    }

    /** Called from the Order model; never lets a warranty problem break order delivery. */
    public function createFromOrderSafely(Order $order): void
    {
        try {
            $this->createFromOrder($order);
        } catch (\Throwable $e) {
            Log::error('Warranty auto-create failed for order '.$order->id.': '.$e->getMessage());
        }
    }

    /** Throws a validation error if the serial is already used by another warranty or a stock unit. */
    public function assertSerialAvailable(string $serial, ?int $ignoreWarrantyId = null, ?int $allowProductSerialId = null, string $field = 'serial_number'): void
    {
        $usedByWarranty = Warranty::withTrashed()
            ->where('serial_number', $serial)
            ->when($ignoreWarrantyId, fn ($q) => $q->where('id', '!=', $ignoreWarrantyId))
            ->exists();

        $usedByStock = ProductSerial::where(fn ($q) => $q->where('auto_generated_serial', $serial)->orWhere('manual_serial', $serial))
            ->when($allowProductSerialId, fn ($q) => $q->where('id', '!=', $allowProductSerialId))
            ->exists();

        if ($usedByWarranty || $usedByStock) {
            throw ValidationException::withMessages([$field => "Serial number '{$serial}' is already in use."]);
        }
    }

    public function generateRepairSerial(Warranty $warranty): string
    {
        $sku = $warranty->product->sku ?? 'UNIT';

        do {
            $serial = 'RPR-'.$sku.'-'.strtoupper(Str::random(5));
        } while (
            Warranty::withTrashed()->where('serial_number', $serial)->exists()
            || ProductSerial::where('auto_generated_serial', $serial)->orWhere('manual_serial', $serial)->exists()
        );

        return $serial;
    }

    /**
     * Repair finished: the unit gets a new serial number. The warranty record now
     * follows the new serial and KEEPS its original end date (remaining period).
     */
    public function completeRepair(WarrantyClaim $claim, ?string $newSerial, ?string $notes, $repairedDate, ?int $userId): WarrantyClaim
    {
        return DB::transaction(function () use ($claim, $newSerial, $notes, $repairedDate, $userId) {
            $warranty = $claim->warranty()->lockForUpdate()->first();

            $newSerial = $newSerial ? trim($newSerial) : $this->generateRepairSerial($warranty);
            $this->assertSerialAvailable($newSerial, $warranty->id, null, 'new_serial_number');

            $claim->update([
                'status' => 'repaired',
                'new_serial_number' => $newSerial,
                'repaired_date' => $repairedDate,
                'repair_notes' => $notes,
                'updated_by' => $userId,
            ]);

            $warranty->update([
                'serial_number' => $newSerial,
                'repair_count' => $warranty->repair_count + 1,
                // end_date intentionally unchanged: the repaired unit keeps the remaining warranty.
            ]);

            return $claim;
        });
    }

    /**
     * The unit cannot be repaired: scrap it and give the customer a replacement.
     * The replacement comes from stock (a serial of the same product) or has a serial typed in
     * (e.g. sent by the brand). The warranty follows the replacement and KEEPS its end date.
     */
    public function scrapAndReplace(
        WarrantyClaim $claim,
        ?int $stockSerialId,
        ?string $manualSerial,
        string $scrapReason,
        ?string $notes,
        $replacedDate,
        ?int $userId
    ): WarrantyClaim {
        return DB::transaction(function () use ($claim, $stockSerialId, $manualSerial, $scrapReason, $notes, $replacedDate, $userId) {
            $warranty = $claim->warranty()->with('product')->lockForUpdate()->first();
            $oldSerial = $claim->old_serial_number ?: $warranty->serial_number;

            // ---- replacement unit
            $replacement = null;
            if ($stockSerialId) {
                $replacement = ProductSerial::lockForUpdate()->find($stockSerialId);
                if (! $replacement || (int) $replacement->product_id !== (int) $warranty->product_id || $replacement->status !== 'active') {
                    throw ValidationException::withMessages([
                        'replacement_serial_id' => 'Pick an in-stock unit of the same product as the replacement.',
                    ]);
                }
                $newSerial = $replacement->manual_serial ?: $replacement->auto_generated_serial;
                $this->assertSerialAvailable($newSerial, $warranty->id, $replacement->id, 'replacement_serial_id');
            } else {
                $newSerial = trim((string) $manualSerial);
                $this->assertSerialAvailable($newSerial, $warranty->id, null, 'replacement_serial');
            }

            // ---- damaged unit -> scrap. It was already sold, so stock is not reduced again.
            $oldStockUnit = $warranty->product_serial_id
                ? ProductSerial::lockForUpdate()->find($warranty->product_serial_id)
                : ProductSerial::where('product_id', $warranty->product_id)
                    ->where(fn ($q) => $q->where('auto_generated_serial', $oldSerial)->orWhere('manual_serial', $oldSerial))
                    ->lockForUpdate()->first();
            if ($oldStockUnit && $oldStockUnit->id === $replacement?->id) {
                $oldStockUnit = null;
            }
            $oldStockUnit?->update(['status' => 'scrap']);

            ScrapItem::create([
                'product_id' => $warranty->product_id,
                'product_serial_id' => $oldStockUnit?->id,
                'warranty_claim_id' => $claim->id,
                'serial_number' => $oldSerial,
                'product_name' => $warranty->product->product_name ?? null,
                'product_sku' => $warranty->product->sku ?? null,
                'quantity_scrapped' => 1,
                'reason_for_scrap' => $scrapReason,
                'scrap_notes' => 'Warranty claim '.$claim->claim_number.' ('.$warranty->warranty_number.'), replaced with '.$newSerial.'.'
                    .($notes ? ' '.$notes : ''),
                'photos' => [],
                // scrapped_by points at the users table; staff logins may not be users
                'scrapped_by' => $userId && User::whereKey($userId)->exists() ? $userId : null,
                'scrapped_at' => now(),
            ]);

            // ---- replacement leaves stock
            if ($replacement) {
                $replacement->update(['status' => 'sold']);
                if ($replacement->product && $replacement->product->stock_quantity > 0) {
                    $replacement->product->decrement('stock_quantity');
                }
            }

            $claim->update([
                'status' => 'replaced',
                'new_serial_number' => $newSerial,
                'repaired_date' => $replacedDate,
                'repair_notes' => $notes,
                'updated_by' => $userId,
            ]);

            $warranty->update([
                'serial_number' => $newSerial,
                'product_serial_id' => $replacement?->id,
                // end_date intentionally unchanged: the replacement keeps the remaining warranty.
            ]);

            return $claim;
        });
    }
}
