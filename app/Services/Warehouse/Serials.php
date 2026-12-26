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
        $auto = ProductSerial::generateAutoSerial($product->sku);

        return ProductSerial::create($extra + [
            'product_id' => $product->id, 'warehouse_id' => $warehouseId, 'auto_generated_serial' => $auto, 'manual_serial' => $code, 'cost_price' => $product->cost_price,
            'selling_price' => $product->selling_price, 'discount_price' => $product->discount_price, 'tax' => $product->tax, 'final_price' => $product->final_price ?? $product->selling_price,
            'barcode_url' => self::barcode($auto), 'main_product_image' => $product->main_product_image, 'status' => 'active',
        ]);
    }

    /** A SKU with a slash cannot be a file name; the label can be printed later from Barcode Report. */
    private static function barcode(string $serial): ?string
    {
        return preg_match('#[\\\\/:*?"<>|]#', $serial) ? null : ProductSerial::generateBarcode($serial);
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['serials' => $message]);
    }
}
