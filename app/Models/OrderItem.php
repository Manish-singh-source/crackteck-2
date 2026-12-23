<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_serial_id',
        'product_serial_ids',
        'product_name',
        'product_sku',
        'hsn_code',
        'quantity',
        'unit_price',
        'discount_per_unit',
        'tax_per_unit',
        'line_total',
        'variant_details',
        'custom_options',
        'item_status',
        'weight',
        'dimensions',
        'shipping_time',
        'cod',
        'installation',
    ];

    protected $casts = [
        'variant_details' => 'array',
        'custom_options' => 'array',
        'product_serial_ids' => 'array',
    ];

    public static function createFromProduct($product, $quantity, $orderId)
    {
        $warehouseProduct = $product->warehouseProduct;

        $unitPrice = $warehouseProduct->final_price ?? $warehouseProduct->selling_price ?? 0;
        $lineTotal = $unitPrice * $quantity;
        $taxPerUnit = $warehouseProduct->tax ?? 0;

        return self::create([
            'order_id' => $orderId,
            'product_id' => $warehouseProduct->id,
            'product_serial_id' => null,
            'product_name' => $warehouseProduct->product_name,
            'product_sku' => $warehouseProduct->sku ?? null,
            'hsn_code' => $warehouseProduct->hsn_code ?? null,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'discount_per_unit' => 0,
            'tax_per_unit' => $taxPerUnit,
            'line_total' => $lineTotal,
            'variant_details' => null,
            'custom_options' => null,
            'item_status' => 'pending',
            'weight' => $warehouseProduct->weight ?? null,
            'dimensions' => $warehouseProduct->dimensions ?? null,
            'shipping_time' => $warehouseProduct->shipping_time ?? null,
            'cod' => $warehouseProduct->cod ?? 'no',
            'installation' => $warehouseProduct->installation ?? 'no',
        ]);
    }

    public static function createFromCartItem($cartItem, $orderId)
    {
        $product = $cartItem->ecommerceProduct;
        $warehouseProduct = $product->warehouseProduct;

        $unitPrice = $warehouseProduct->final_price ?? $warehouseProduct->selling_price ?? 0;
        $lineTotal = $unitPrice * $cartItem->quantity;
        $taxPerUnit = $warehouseProduct->tax ?? 0;

        return self::create([
            'order_id' => $orderId,
            'product_id' => $warehouseProduct->id,
            'product_serial_id' => null,
            'product_name' => $warehouseProduct->product_name,
            'product_sku' => $warehouseProduct->sku ?? 'SKU-'.$warehouseProduct->id,
            'hsn_code' => $warehouseProduct->hsn_code ?? null,
            'quantity' => $cartItem->quantity,
            'unit_price' => $unitPrice,
            'discount_per_unit' => 0,
            'tax_per_unit' => $taxPerUnit,
            'line_total' => $lineTotal,
            'variant_details' => null,
            'custom_options' => null,
            'item_status' => 'pending',
            'weight' => $warehouseProduct->weight ?? null,
            'dimensions' => $warehouseProduct->dimensions ?? null,
            'shipping_time' => $warehouseProduct->shipping_time ?? null,
            'cod' => $warehouseProduct->cod ?? 'no',
            'installation' => $warehouseProduct->installation ?? 'no',
        ]);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * order_items.product_id is the WAREHOUSE product (see createFromProduct / product()).
     * The e-commerce listing is the one that points at that warehouse product.
     * (This used to look for an `ecommerce_product_id` column that does not exist,
     * so it was always null and stock was never deducted for orders.)
     */
    public function ecommerceProduct()
    {
        return $this->hasOne(EcommerceProduct::class, 'product_id', 'product_id');
    }

    public function productSerial()
    {
        return $this->belongsTo(ProductSerial::class);
    }

    /** IDs of the serials picked for this line, one per unit. */
    public function serialIds(): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($this->product_serial_ids ?? []))));

        return $ids ?: ($this->product_serial_id ? [(int) $this->product_serial_id] : []);
    }

    /** The picked serial units, in pick order. */
    public function pickedSerials(): \Illuminate\Support\Collection
    {
        $ids = $this->serialIds();

        return ProductSerial::whereIn('id', $ids)->get()->sortBy(fn ($s) => array_search($s->id, $ids))->values();
    }

    public function returnOrders()
    {
        return $this->hasMany(ReturnOrder::class);
    }

    public function replacementRequests()
    {
        return $this->hasMany(ReplacementRequest::class);
    }
}
