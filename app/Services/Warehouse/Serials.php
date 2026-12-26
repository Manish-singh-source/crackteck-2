<?php

namespace App\Services\Warehouse;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Reading, checking and creating the serial numbers of a warehouse document. */
class Serials
{
    /** Serials typed or scanned, one per line or separated by commas. @return string[] */
    public static function parse(?string $text): array
    {
        return array_values(array_unique(preg_split('/[\s,]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY)));
    }

    /**
     * Exactly $quantity units of $product that match $scope (e.g. in stock in the source warehouse).
     *
     * @param  string[]  $codes
     */
    public static function pick(Product $product, array $codes, int $quantity, callable $scope, string $where): Collection
    {
        if (! $product->isSerialized()) {
            return collect();
        }
        if (count($codes) !== $quantity) {
            self::fail("{$product->product_name}: enter exactly {$quantity} serial number(s) (got ".count($codes).').');
        }

        return collect($codes)->map(function ($code) use ($product, $scope, $where) {
            $serial = $scope(ProductSerial::where('product_id', $product->id)->code($code))->lockForUpdate()->first();

            return $serial ?? self::fail("Serial {$code} of {$product->product_name} is not {$where}.");
        });
    }

    /** @param  string[]  $codes */
    public static function pickInStock(Product $product, array $codes, int $quantity, int $warehouseId): Collection
    {
        return self::pick($product, $codes, $quantity, fn ($q) => $q->where('status', 'active')->where('warehouse_id', $warehouseId), 'in stock in '.(Warehouse::whereKey($warehouseId)->value('name') ?? 'this warehouse'));
    }

    /** Stop when any of these numbers already belongs to a unit. @param  string[]  $codes */
    public static function assertNew(array $codes): void
    {
        foreach ($codes as $code) {
            if (mb_strlen($code) > 100) {
                self::fail('A serial number can have at most 100 characters.');
            }
            if (ProductSerial::code($code)->exists()) {
                self::fail("Serial number {$code} already exists. Every serial number must be unique.");
            }
        }
    }

    public static function create(Product $product, ?string $code, int $warehouseId, array $extra = []): ProductSerial
    {
        $auto = ProductSerial::generateAutoSerial();

        return ProductSerial::create($extra + [
            'product_id' => $product->id, 'warehouse_id' => $warehouseId, 'auto_generated_serial' => $auto, 'manual_serial' => $code, 'cost_price' => $product->cost_price,
            'selling_price' => $product->selling_price, 'discount_price' => $product->discount_price, 'tax' => $product->tax, 'final_price' => $product->final_price ?? $product->selling_price,
            'barcode_url' => ProductSerial::generateBarcode($auto), 'main_product_image' => $product->main_product_image, 'status' => 'active',
        ]);
    }

    /** Set aside units so that no other document can take them. */
    public static function reserve(Collection $serials): void
    {
        $serials->each(fn (ProductSerial $s) => $s->update(['status' => 'reserved']));
    }

    /** Give back units that were only set aside. @param  int[]  $ids */
    public static function release(array $ids): void
    {
        ProductSerial::whereIn('id', $ids)->where('status', 'reserved')->lockForUpdate()->get()->each(fn (ProductSerial $s) => $s->update(['status' => 'active']));
    }

    /** Exactly the units $ids must be scanned: nothing else, nothing missing. @param  int[]  $ids @param  string[]  $codes */
    public static function matchAll(Product $product, array $ids, array $codes, string $where): Collection
    {
        return self::pick($product, $codes, count($ids), fn ($q) => $q->whereIn('id', $ids ?: [0]), $where);
    }

    /**
     * One answer per scanned number, for the "Validate" buttons. $mode 'new' = must not exist yet, 'stock' = must be free in $warehouseId.
     *
     * @param  string[]  $codes
     * @return array<int,array{code:string,ok:bool,message:string,srb:?string,manufacturer:?string,rack:?string}>
     */
    public static function check(?Product $product, array $codes, string $mode, ?int $warehouseId): array
    {
        return array_map(function ($code) use ($product, $mode, $warehouseId) {
            $s = ProductSerial::with(['product', 'warehouse', 'rack'])->code($code)->first();
            $problem = $mode === 'new' ? ($s ? 'already belongs to '.$s->auto_generated_serial : null) : match (true) {
                ! $s => 'not found',
                $product && (int) $s->product_id !== (int) $product->id => 'belongs to '.($s->product?->product_name ?? 'another product'),
                $s->status !== 'active' => 'is not available: '.mb_strtolower(ProductSerial::STATUSES[$s->status][0] ?? $s->status),
                $warehouseId && (int) $s->warehouse_id !== $warehouseId => 'is in '.($s->warehouse?->name ?? 'another warehouse'),
                default => null,
            };

            return ['code' => $code, 'ok' => ! $problem, 'message' => $problem ?? ($mode === 'new' ? 'can be used' : 'available'), 'srb' => $s?->auto_generated_serial, 'manufacturer' => $s?->manual_serial, 'rack' => $s?->rack?->label()];
        }, $codes);
    }

    /** Free units for a "choose from stock" list. @return array<int,array{srb:string,label:string}> */
    public static function free(int $productId, int $warehouseId): array
    {
        return ProductSerial::with('rack')->where(['product_id' => $productId, 'warehouse_id' => $warehouseId, 'status' => 'active'])->whereNull('deleted_at')->orderBy('id')->limit(500)->get()
            ->map(fn ($s) => ['srb' => $s->final_serial, 'label' => $s->final_serial.($s->manual_serial && $s->auto_generated_serial ? ' · Mfr. '.$s->manual_serial : '').($s->rack ? ' · '.$s->rack->label() : '')])->all();
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['serials' => $message]);
    }
}
