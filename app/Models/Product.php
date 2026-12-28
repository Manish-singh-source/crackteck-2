<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    //
    protected $fillable = [
        'vendor_id',
        'vendor_purchase_order_id',
        'brand_id',
        'parent_category_id',
        'sub_category_id',
        'warehouse_id',
        'warehouse_rack_id',

        'product_name',
        'hsn_code',
        'sku',
        'model_no',
        'unit',
        'product_type',
        'manufacturer_serial_required',
        'min_stock_alert',
        'reorder_quantity',
        'warranty_type',
        'warranty_duration',
        'warranty_unit',
        'short_description',
        'full_description',
        'technical_specification',
        'brand_warranty',
        'company_warranty',

        'weight',
        'dimensions',
        'shipping_time',
        'cod',
        'installation',

        'cost_price',
        'selling_price',
        'discount_price',
        'tax',
        'final_price',

        'stock_quantity',
        'stock_status',

        'main_product_image',
        'additional_product_images',
        'datasheet_manual',

        'variation_options',
        'status',
    ];

    protected $casts = [
        'additional_product_images' => 'array',
        'variation_options' => 'array',
    ];

    public const UNITS = ['Piece', 'Box', 'Meter', 'Roll', 'Set', 'Pair', 'Packet', 'Kg', 'Litre'];

    public const TYPES = ['serialized' => 'Serialized', 'non_serialized' => 'Non-Serialized'];

    /** Low-stock level of products that have no Minimum Stock Alert of their own. */
    public const LOW_STOCK_THRESHOLD = 10;

    /**
     * Stock alert: when a stock movement takes a product down to the low-stock
     * threshold (or to zero), tell the staff right away instead of waiting
     * for someone to open the Low Stock Alert page.
     */
    protected static function booted(): void
    {
        // stock_status always follows the quantity and the product's own alert level.
        static::saving(function (Product $product) {
            if ($product->stock_status !== 'scrap' && ($product->isDirty('stock_quantity') || $product->isDirty('min_stock_alert'))) {
                $product->stock_status = self::stockStatusFor((int) $product->stock_quantity, $product->alertLevel());
            }
        });

        // Mirror every change of the company-wide total into the per-warehouse stock (branch-wise stock).
        static::created(function (Product $product) {
            \App\Services\BranchStockService::productStockChanged($product, 0, (int) $product->stock_quantity);
        });
        static::updated(function (Product $product) {
            if ($product->wasChanged('stock_quantity')) {
                \App\Services\BranchStockService::productStockChanged($product, (int) $product->getOriginal('stock_quantity'), (int) $product->stock_quantity);
            }
        });

        static::updated(function (Product $product) {
            if (! $product->wasChanged('stock_quantity') || $product->status !== 'active' || $product->stock_status === 'scrap') {
                return;
            }

            $before = (int) $product->getOriginal('stock_quantity');
            $after = (int) $product->stock_quantity;
            $crossedLow = $before > $product->alertLevel() && $after <= $product->alertLevel();
            $ranOut = $before > 0 && $after <= 0;

            if ($crossedLow || $ranOut) {
                \App\Services\StockAlertService::notify($product, $after);
            }
        });
    }

    /** Rack / bin where this product is stored. */
    public function rack()
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }

    /** Units at or below which this product is low on stock. */
    public function alertLevel(): int
    {
        return (int) ($this->min_stock_alert ?? self::LOW_STOCK_THRESHOLD);
    }

    /** Every unit of a serialized product has its own serial number. */
    public function isSerialized(): bool
    {
        return $this->product_type === 'serialized';
    }

    private static function alertSql(): string
    {
        return 'COALESCE(products.min_stock_alert, '.self::LOW_STOCK_THRESHOLD.')';
    }

    /** Value for the stock_status column that matches a quantity. */
    public static function stockStatusFor(int $quantity, int $alertLevel = self::LOW_STOCK_THRESHOLD): string
    {
        return $quantity <= 0 ? 'out_of_stock' : ($quantity <= $alertLevel ? 'low_stock' : 'in_stock');
    }

    /**
     * Stock level used by dashboards and alerts: scrap, inactive, out, low or in.
     * Based on quantity, because stock_status is not updated by every stock movement.
     */
    public function stockLevel(): string
    {
        if ($this->stock_status === 'scrap') {
            return 'scrap';
        }

        if ($this->status !== 'active') {
            return 'inactive';
        }

        return match (self::stockStatusFor((int) $this->stock_quantity, $this->alertLevel())) {
            'out_of_stock' => 'out',
            'low_stock' => 'low',
            default => 'in',
        };
    }

    /** Products that can be in stock or raise an alert. Query form of stockLevel(). */
    public function scopeSellable($query)
    {
        return $query->whereNull('products.deleted_at')
            ->where('products.status', 'active')
            ->where('products.stock_status', '!=', 'scrap');
    }

    public function scopeInStock($query)
    {
        return $query->sellable()->where('products.stock_quantity', '>', 0)->whereRaw('products.stock_quantity > '.self::alertSql());
    }

    public function scopeLowStock($query)
    {
        return $query->sellable()->where('products.stock_quantity', '>', 0)->whereRaw('products.stock_quantity <= '.self::alertSql());
    }

    public function scopeOutOfStock($query)
    {
        return $query->sellable()->where('products.stock_quantity', '<=', 0);
    }

    /** Low and out of stock together: the Low Stock Alert list. */
    public function scopeStockAlert($query)
    {
        return $query->sellable()->where(fn ($q) => $q->where('products.stock_quantity', '<=', 0)->orWhereRaw('products.stock_quantity <= '.self::alertSql()));
    }

    /** Adds last_restocked_at: the latest stock increase, else the purchase order date. */
    public function scopeWithLastRestocked($query)
    {
        return $query->select('products.*')->selectRaw('COALESCE(
            (SELECT MAX(created_at) FROM stock_movements WHERE stock_movements.product_id = products.id AND stock_after > stock_before),
            (SELECT purchase_date FROM vendor_purchase_orders WHERE vendor_purchase_orders.id = products.vendor_purchase_order_id AND vendor_purchase_orders.deleted_at IS NULL)
        ) as last_restocked_at');
    }

    public const WARRANTY_TYPES = ['manufacturer' => 'Manufacturer warranty', 'company' => 'SRB warranty', 'none' => 'No warranty'];

    public const WARRANTY_UNITS = ['months' => 'Months', 'years' => 'Years'];

    /** The typed duration is also kept as text, which the website and Warranty Master read. */
    public function applyWarrantyDuration(): void
    {
        if ($this->warranty_type === 'none') {
            $this->fill(['warranty_duration' => null, 'warranty_unit' => null, 'company_warranty' => null, 'brand_warranty' => null]);
        } elseif ($this->warranty_type && $this->warranty_duration) {
            $unit = $this->warranty_unit ?: 'months';
            $text = $this->warranty_duration.' '.((int) $this->warranty_duration === 1 ? rtrim($unit, 's') : $unit);
            // The customer is covered for this period in both cases; the vendor only for the manufacturer's warranty.
            $this->company_warranty = $text;
            if ($this->warranty_type === 'manufacturer') {
                $this->brand_warranty = $text;
            }
        }
    }

    /**
     * Pattern for Company Warranty text the Warranty Master can read:
     * a number followed by a year or month unit, e.g. "1 year", "2 Years", "18 months", "1.5 yrs".
     * Extra words are allowed ("1 year onsite").
     */
    public const WARRANTY_TEXT_PATTERN = '/(\d+(?:\.\d+)?)\s*(years?|yrs?|months?|mons?|mths?|mos?)\b/i';

    /** Convert warranty text such as "2 years" or "6 months" to months. Null when not readable or zero. */
    public static function warrantyTextToMonths(?string $text): ?int
    {
        if (! $text || ! preg_match(self::WARRANTY_TEXT_PATTERN, $text, $m)) {
            return null;
        }

        $isYears = str_starts_with(strtolower($m[2]), 'y');
        $months = (int) round((float) $m[1] * ($isYears ? 12 : 1));

        return $months > 0 ? $months : null;
    }

    /** Warranty Master duration, taken from Company Warranty. */
    public function getCompanyWarrantyMonthsAttribute(): ?int
    {
        return self::warrantyTextToMonths($this->company_warranty);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function parentCategorie()
    {
        return $this->belongsTo(ParentCategory::class, 'parent_category_id');
    }

    public function subCategorie()
    {
        return $this->belongsTo(SubCategory::class, 'sub_category_id');
    }

    public function warehouseStocks()
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function warehouseRack()
    {
        return $this->belongsTo(WarehouseRack::class);
    }

    public function productSerials()
    {
        return $this->hasMany(ProductSerial::class)->orderBy('id', 'desc');
    }

    public function productVariantAttributes()
    {
        return $this->hasMany(ProductVariantAttribute::class);
    }

    public function productVariantAttributeValues()
    {
        return $this->hasMany(ProductVariantAttributeValue::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorPurchaseOrder()
    {
        return $this->belongsTo(VendorPurchaseOrder::class, 'vendor_purchase_order_id');
    }

    public function ecommerceProduct()
    {
        return $this->hasOne(EcommerceProduct::class, 'product_id');
    }
}
