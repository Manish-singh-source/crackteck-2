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

        'product_name',
        'hsn_code',
        'sku',
        'model_no',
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
