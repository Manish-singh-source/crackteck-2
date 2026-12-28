<?php

namespace App\Services\Warehouse;

use App\Models\DamagedStock;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ScrapItem;
use App\Models\Staff;
use App\Models\WarrantyClaim;
use App\Services\BranchStockService;
use App\Services\StaffAlert;
use App\Support\PanelPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Damaged units: damaged -> warranty claim / repair -> back in stock, refunded, or scrapped after approval.
 */
class DamagedStockService
{
    /** status => statuses it may move to */
    public const NEXT = [
        'damaged' => ['warranty_claim', 'repair', 'scrap_requested'],
        'warranty_claim' => ['restored', 'given_back', 'refunded', 'damaged'],
        'repair' => ['restored', 'given_back', 'damaged'],
        'scrap_requested' => ['scrapped', 'damaged'],
    ];

    /** Take good units out of a warehouse because they are damaged. One record per serial, or one for the quantity. */
    public function report(Product $product, int $warehouseId, int $quantity, array $serialCodes, array $data): array
    {
        return DB::transaction(function () use ($product, $warehouseId, $quantity, $serialCodes, $data) {
            $available = StockFigures::available($product->id, $warehouseId);
            if ($available < $quantity) {
                throw ValidationException::withMessages(['quantity' => "{$product->product_name}: only {$available} available in this warehouse."]);
            }
            $serials = Serials::pickInStock($product, $serialCodes, $quantity, $warehouseId);
            $records = $this->record($product, $warehouseId, $quantity, $serials->all(), $data + ['source' => 'warehouse']);
            BranchStockService::change($product->id, $warehouseId, -$quantity, 'damage', $records[0], 'Reported damaged: '.$data['reason']);

            return $records;
        });
    }

    /**
     * Save damaged units that are not (or no longer) part of warehouse stock.
     *
     * @param  ProductSerial[]  $serials
     * @return DamagedStock[]
     */
    public function record(Product $product, int $warehouseId, int $quantity, array $serials, array $data): array
    {
        $lines = array_map(fn ($s) => [1, $s], array_values($serials));
        if (($rest = $quantity - count($lines)) > 0) {
            $lines[] = [$rest, null];
        }

        return array_map(function ($line) use ($product, $warehouseId, $data) {
            [$qty, $serial] = $line;
            $record = DamagedStock::create(array_filter($data, fn ($v) => $v !== null) + [
                'damage_number' => DocNumber::next('damaged_stocks', 'damage_number', 'DMG'), 'product_id' => $product->id, 'product_serial_id' => $serial?->id, 'warehouse_id' => $warehouseId,
                'vendor_id' => $serial?->vendor_id ?? $product->vendor_id, 'quantity' => $qty, 'damage_date' => today(), 'status' => 'damaged', 'reported_by' => auth('staff_web')->id(),
            ]);
            $serial?->update(['status' => 'damaged', 'warehouse_id' => $warehouseId]);
            $this->log($record, 'damaged', $record->reason);

            return $record;
        }, $lines);
    }

    public function move(DamagedStock $record, string $to, ?string $note, ?string $claimReference = null): DamagedStock
    {
        $record = DB::transaction(function () use ($record, $to, $note, $claimReference) {
            $record = DamagedStock::whereKey($record->id)->lockForUpdate()->firstOrFail();
            if (! in_array($to, self::NEXT[$record->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "{$record->damage_number} is \"".DamagedStock::STATUSES[$record->status][0].'"; this step is not possible now.']);
            }
            $staff = auth('staff_web')->user();
            if ($record->status === 'scrap_requested') {
                if (! PanelPermission::allows($staff, 'Warehouse Damaged Stock Approve Scrap')) {
                    throw ValidationException::withMessages(['status' => 'You are not allowed to decide on scrap requests.']);
                }
                if ((int) $record->scrap_requested_by === (int) $staff?->id && ! PanelPermission::isSuperAdmin($staff)) {
                    throw ValidationException::withMessages(['status' => 'Scrap must be approved by someone other than the person who asked for it.']);
                }
            }

            match ($to) {
                'restored' => $this->restore($record),
                'given_back' => $this->giveBack($record),
                'scrapped' => $this->scrap($record, $note),
                'refunded' => $record->serial?->update(['status' => 'lost', 'warehouse_id' => null]),
                default => null,
            };
            $record->update(['status' => $to] + ($to === 'warranty_claim' ? ['claim_reference' => $claimReference] : []) + ($to === 'scrap_requested' ? ['scrap_requested_by' => $staff?->id] : []));
            $this->log($record, $to, $note);

            return $record;
        });
        if ($to === 'scrap_requested') {
            StaffAlert::send('Scrap awaiting approval', "{$record->damage_number}: {$record->product?->product_name} × {$record->quantity}.", 'damaged_stock', 'damaged-stock.show', [$record->id]);
        }

        return $record;
    }

    private function restore(DamagedStock $record): void
    {
        if ($record->warranty_claim_id && WarrantyClaim::whereKey($record->warranty_claim_id)->value('status') === 'replaced') {
            throw ValidationException::withMessages(['status' => 'The customer got a replacement for this unit. It cannot be put into stock; ask for scrap instead.']);
        }
        BranchStockService::change($record->product_id, $record->warehouse_id, (int) $record->quantity, 'damage_restored', $record, "Repaired or replaced ({$record->damage_number})");
        $record->serial?->update(['status' => 'active', 'warehouse_id' => $record->warehouse_id]);
    }

    /** The customer's own unit after a repair. */
    private function giveBack(DamagedStock $record): void
    {
        if (! in_array($record->source, ['return', 'warranty'], true)) {
            throw ValidationException::withMessages(['status' => 'This unit is company stock. Put it back in stock instead.']);
        }
        $record->serial?->update(['status' => 'delivered', 'warehouse_id' => null]);
    }

    private function scrap(DamagedStock $record, ?string $note): void
    {
        $serial = $record->serial;
        ScrapItem::create([
            'product_id' => $record->product_id, 'product_serial_id' => $serial?->id, 'damaged_stock_id' => $record->id, 'serial_number' => $serial?->final_serial, 'product_name' => $record->product?->product_name,
            'product_sku' => $record->product?->sku, 'quantity_scrapped' => $record->quantity, 'reason_for_scrap' => mb_substr($record->reason, 0, 255), 'scrap_notes' => $record->damage_number.($note ? ': '.$note : ''),
            'photos' => $record->photos ?? [], 'scrapped_by' => $record->scrap_requested_by, 'approved_by' => Staff::whereKey(auth('staff_web')->id())->value('id'), 'scrapped_at' => now(),
            'scrap_type' => $record->scrap_type ?? 'other', 'warranty_claim_id' => $record->warranty_claim_id, 'loss_value' => round((float) ($serial?->cost_price ?: $record->product?->cost_price) * (int) $record->quantity, 2),
        ]);
        $serial?->update(['status' => 'scrap']);
        BranchStockService::note($record->product_id, $record->warehouse_id, (int) $record->quantity, 'scrap', $record, "{$record->damage_number}: {$record->reason}");
    }

    private function log(DamagedStock $record, string $status, ?string $note): void
    {
        $record->logs()->create(['status' => $status, 'note' => $note, 'staff_id' => auth('staff_web')->id()]);
    }
}
