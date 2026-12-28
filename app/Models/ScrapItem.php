<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScrapItem extends Model
{
    //
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'product_serial_id',
        'warranty_claim_id',
        'damaged_stock_id',
        'serial_number',
        'product_name',
        'product_sku',
        'quantity_scrapped',
        'reason_for_scrap',
        'scrap_notes',
        'photos',
        'scrapped_by',
        'scrapped_at',
        'scrap_type',
        'approved_by',
        'loss_value',
    ];

    public function approver()
    {
        return $this->belongsTo(Staff::class, 'approved_by');
    }

    protected $casts = [
        'photos' => 'array',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productSerial()
    {
        return $this->belongsTo(ProductSerial::class);
    }

    /** Set when the unit was scrapped from a warranty claim (customer got a replacement). */
    public function warrantyClaim()
    {
        return $this->belongsTo(WarrantyClaim::class);
    }

    /** Serial to show: the stored one, else the stock serial. */
    public function getDisplaySerialAttribute(): ?string
    {
        return $this->serial_number
            ?: ($this->productSerial ? $this->productSerial->final_serial : null);
    }
}
