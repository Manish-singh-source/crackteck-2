<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductSerial;
use App\Models\Invoice;
use App\Models\StockDelivery;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
                $picked = $item->pickedSerials();

                for ($i = 0; $i < $units; $i++) {
                    // Each unit carries the serial picked for it at the warehouse (one per unit).
                    $serial = $picked->get($alreadyCreated + $i);
                    $serialNumber = $serial?->final_serial;

                    if ($serialNumber && $this->hasRunningWarranty($serialNumber)) {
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

    /** An ended warranty (unit returned and sold again) does not block a new one. */
    private function hasRunningWarranty(string $serialNumber): bool
    {
        return Warranty::where('serial_number', $serialNumber)->whereDate('end_date', '>', today())->exists();
    }

    /** Warranties of a delivered sales invoice: one per serialized unit, or one per unit without serial number. */
    public function createFromDelivery(StockDelivery $delivery): void
    {
        foreach ($delivery->items as $item) {
            foreach (ProductSerial::with('product')->whereIn('id', $item->serial_ids ?? [])->get() as $unit) {
                $this->createForUnit($unit, $delivery->invoice, now());
            }
        }
    }

    /** Warranty of one sold unit; does nothing when it already runs or the product has no warranty. */
    public function createForUnit(ProductSerial $unit, Invoice $invoice, $start): ?Warranty
    {
        $months = (int) ($unit->product?->company_warranty_months ?? 0);
        if ($months <= 0 || $this->hasRunningWarranty($unit->final_serial)) {
            return null;
        }
        $customer = $invoice->customer;
        $start = \Illuminate\Support\Carbon::parse($start)->toDateString();

        return Warranty::create([
            'product_id' => $unit->product_id, 'product_serial_id' => $unit->id, 'serial_number' => $unit->final_serial, 'original_serial_number' => $unit->final_serial, 'customer_id' => $invoice->customer_id,
            'customer_name' => trim($customer?->first_name.' '.$customer?->last_name) ?: null, 'customer_phone' => $customer?->phone, 'invoice_id' => $invoice->id, 'source' => 'invoice',
            'warranty_months' => $months, 'start_date' => $start, 'end_date' => Warranty::calculateEndDate($start, $months),
        ]);
    }

    /** The unit came back and is in stock again: the customer's warranty ends. */
    public function endForReturnedUnit(ProductSerial $unit, string $reference): void
    {
        Warranty::where('product_serial_id', $unit->id)->whereDate('end_date', '>', today())->get()->each(fn ($w) => $w->update(['end_date' => today(), 'notes' => trim($w->notes."\nEnded: unit returned ({$reference}).")]));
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

    /** Repair finished. The unit keeps its serial number, and the warranty keeps its end date. */
    public function completeRepair(WarrantyClaim $claim, ?string $notes, $repairedDate, ?int $userId): WarrantyClaim
    {
        return DB::transaction(function () use ($claim, $notes, $repairedDate, $userId) {
            $warranty = $claim->warranty()->lockForUpdate()->first();
            $claim->update(['status' => 'repaired', 'repaired_date' => $repairedDate, 'repair_notes' => $notes, 'updated_by' => $userId]);
            $warranty->update(['repair_count' => $warranty->repair_count + 1]);

            return $claim;
        });
    }

    /**
     * The unit cannot be repaired: send it for scrap approval and give the customer a replacement.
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
                $newSerial = $replacement->final_serial;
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
            // The unit is written off after someone else approves it (Damaged & Scrap).
            $open = \App\Models\DamagedStock::where('warranty_claim_id', $claim->id)->whereIn('status', ['damaged', 'warranty_claim', 'repair'])->first();
            $service = app(Warehouse\DamagedStockService::class);
            $record = $open ?? $service->record($warranty->product, (int) ($oldStockUnit?->warehouse_id ?: BranchStockService::defaultWarehouseId()), 1, array_filter([$oldStockUnit]), [
                'source' => 'warranty', 'source_ref' => $claim->claim_number, 'reason' => $scrapReason, 'remarks' => $oldStockUnit ? null : 'Serial '.$oldSerial, 'warranty_claim_id' => $claim->id,
            ])[0];
            $record->update(['scrap_type' => 'warranty']);
            if ($record->status !== 'damaged') {
                $service->move($record, 'damaged', 'Cannot be repaired');
            }
            $service->move($record, 'scrap_requested', 'Replaced with '.$newSerial.($notes ? '. '.$notes : ''));

            // ---- replacement leaves stock
            if ($replacement) {
                if (Warehouse\StockFigures::available($replacement->product_id, (int) $replacement->warehouse_id) < 1) {
                    throw ValidationException::withMessages(['replacement_serial_id' => 'All units in this warehouse are reserved for other documents.']);
                }
                BranchStockService::change($replacement->product_id, (int) $replacement->warehouse_id, -1, 'warranty_replacement', $claim, 'Replacement on warranty claim '.$claim->claim_number);
                $replacement->update(['status' => 'delivered', 'warehouse_id' => null]);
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
