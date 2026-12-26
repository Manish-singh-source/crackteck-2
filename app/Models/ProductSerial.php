<?php

namespace App\Models;

use App\Helpers\FileUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Milon\Barcode\Facades\DNS1DFacade;

class ProductSerial extends Model
{
    //
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'warehouse_rack_id',
        'auto_generated_serial',
        'manual_serial',
        'cost_price',
        'selling_price',
        'discount_price',
        'tax',
        'final_price',
        'barcode_url',
        'main_product_image',
        'additional_product_images',
        'variations',
        'status',
        'vendor_id',
        'stock_receipt_id',
        'engineer_stock_id',
        'purchase_date',
        'warranty_start_date',
        'warranty_end_date',
    ];

    public const STATUSES = [
        'active' => ['In stock', 'success'], 'reserved' => ['Reserved', 'info'], 'dispatched' => ['Out for delivery', 'primary'], 'delivered' => ['Delivered', 'secondary'], 'installed' => ['Installed', 'secondary'],
        'returned' => ['Returned, inspection pending', 'warning'], 'in_transit' => ['In transit', 'primary'], 'with_engineer' => ['With engineer', 'info'], 'used' => ['Used on service', 'secondary'],
        'sold' => ['Sold', 'secondary'], 'damaged' => ['Damaged', 'warning'], 'scrap' => ['Scrapped', 'danger'], 'lost' => ['Missing / removed', 'danger'], 'inactive' => ['Inactive', 'secondary'],
    ];

    /** Good units on the warehouse shelf. Only these have a rack. */
    public const ON_SHELF = ['active', 'reserved'];

    /** Units a customer has, or is about to get. */
    public const WITH_CUSTOMER = ['sold', 'delivered', 'installed'];

    protected $casts = [
        'additional_product_images' => 'array',
        'variations' => 'array',
        'purchase_date' => 'date',
        'warranty_start_date' => 'date',
        'warranty_end_date' => 'date',
    ];

    protected static function booted(): void
    {
        // A new unit sits where the stock is being received (or the product's home warehouse).
        static::creating(function (ProductSerial $serial) {
            if (! $serial->warehouse_id) {
                $serial->warehouse_id = \App\Services\BranchStockService::contextWarehouse()
                    ?? Product::whereKey($serial->product_id)->value('warehouse_id')
                    ?? \App\Services\BranchStockService::defaultWarehouseId();
            }
        });
        // A unit that leaves the shelf or the warehouse also leaves its rack.
        static::saving(function (ProductSerial $serial) {
            if (! in_array($serial->status, self::ON_SHELF, true) || ($serial->exists && $serial->isDirty('warehouse_id') && ! $serial->isDirty('warehouse_rack_id'))) {
                $serial->warehouse_rack_id = null;
            }
        });
        static::saved(function (ProductSerial $serial) {
            if ($serial->wasRecentlyCreated || $serial->wasChanged('warehouse_rack_id')) {
                WarehouseRack::recount([$serial->warehouse_rack_id, $serial->getOriginal('warehouse_rack_id')]);
            }
        });
        static::deleted(fn (ProductSerial $serial) => WarehouseRack::recount([$serial->warehouse_rack_id]));
    }

    public function rack()
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    /** Warranty given to the customer who bought this unit. */
    public function customerWarranty()
    {
        return $this->hasOne(Warranty::class, 'product_serial_id')->latestOfMany();
    }

    public function receipt()
    {
        return $this->belongsTo(StockReceipt::class, 'stock_receipt_id');
    }

    public function engineerStock()
    {
        return $this->belongsTo(EngineerStock::class);
    }

    /** Units whose generated or typed serial is exactly $code. */
    public function scopeCode($query, string $code)
    {
        return $query->where(fn ($q) => $q->where('auto_generated_serial', $code)->orWhere('manual_serial', $code));
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function ecommerceProduct()
    {
        return $this->belongsTo(EcommerceProduct::class);
    }

    // public static function generateAutoSerial($productId)
    // {
    //     $lastSerial = ProductSerial::where('product_id', $productId)
    //         ->orderBy('id', 'desc')
    //         ->first();

    //     if ($lastSerial) {
    //         $lastSerialNumber = intval(substr($lastSerial->auto_generated_serial, -4));
    //         return 'P' . str_pad($lastSerialNumber + 1, 4, '0', STR_PAD_LEFT);
    //     } else {
    //         return 'P0001';
    //     }
    // }

    /** Next SRB serial number (SRB-000001). A number is never used twice, also not after its unit is deleted. */
    public static function generateAutoSerial(): string
    {
        return DB::transaction(function () {
            do {
                $next = (int) DB::table('warehouse_counters')->where('name', 'srb_serial')->lockForUpdate()->value('value') + 1;
                DB::table('warehouse_counters')->updateOrInsert(['name' => 'srb_serial'], ['value' => $next]);
                $serial = 'SRB-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            } while (self::code($serial)->exists());

            return $serial;
        });
    }

    public static function generateBarcode(string $serial)
    {
        // Generate barcode PNG
        $barcode = DNS1DFacade::getBarcodePNG($serial, 'C128');

        // Create directory if not exists
        $barcodePath = public_path('uploads/products/barcodes');

        if (!File::exists($barcodePath)) {
            File::makeDirectory($barcodePath, 0755, true);
        }

        // Save barcode image
        $barcodeFileName = 'barcode_' . $serial . '_' . time() . '.png';

        file_put_contents(
            $barcodePath . '/' . $barcodeFileName,
            base64_decode($barcode)
        );

        return 'uploads/products/barcodes/' . $barcodeFileName;
    }

    public function getFinalSerialAttribute()
    {
        return $this->auto_generated_serial ?: $this->manual_serial;
    }

    public function getIsManualAttribute()
    {
        return ! is_null($this->manual_serial);
    }

    public function getIsAutoGeneratedAttribute()
    {
        return is_null($this->manual_serial);
    }

    public function getIsSoldAttribute()
    {
        return $this->status == 2;
    }

    public function getIsScrapAttribute()
    {
        return $this->status == 3;
    }

    public function getIsActiveAttribute()
    {
        return $this->status == 1;
    }

    public function getIsInactiveAttribute()
    {
        return $this->status == 0;
    }

    public function getIsPendingAttribute()
    {
        return $this->status == 0;
    }

    public function getIsApprovedAttribute()
    {
        return $this->status == 1;
    }

    public function getIsRejectedAttribute()
    {
        return $this->status == 2;
    }

    public function getIsProcessingAttribute()
    {
        return $this->status == 3;
    }

    public function getIsProcessedAttribute()
    {
        return $this->status == 4;
    }

    public function getIsPickingAttribute()
    {
        return $this->status == 5;
    }

    public function getIsPickedAttribute()
    {
        return $this->status == 6;
    }

    public function getIsCompletedAttribute()
    {
        return $this->status == 7;
    }

    public function getIsCancelledAttribute()
    {
        return $this->status == 8;
    }

    public function getIsOnHoldAttribute()
    {
        return $this->status == 9;
    }

    public function getIsDiagnosisCompletedAttribute()
    {
        return $this->status == 10;
    }

    public function getIsInStockAttribute()
    {
        return $this->status == 1;
    }

    public function getIsOutofStockAttribute()
    {
        return $this->status == 2;
    }

    public function getIsLowStockAttribute()
    {
        return $this->status == 3;
    }

    public function getIsHighStockAttribute()
    {
        return $this->status == 4;
    }
}
