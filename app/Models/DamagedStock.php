<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Damaged units kept apart from available stock until they are repaired, replaced, refunded or scrapped. */
class DamagedStock extends Model
{
    public const STATUSES = [
        'damaged' => ['Damaged', 'warning'], 'warranty_claim' => ['Warranty claim sent', 'info'], 'repair' => ['In repair', 'primary'],
        'scrap_requested' => ['Scrap awaiting approval', 'danger'], 'scrapped' => ['Scrapped', 'dark'], 'restored' => ['Back in stock', 'success'], 'given_back' => ['Repaired, given back to customer', 'success'], 'refunded' => ['Refunded by vendor', 'secondary'],
    ];

    /** Still physically in the warehouse as damaged goods. */
    public const OPEN = ['damaged', 'warranty_claim', 'repair', 'scrap_requested'];

    public const SOURCES = ['warehouse' => 'Warehouse', 'grn' => 'Goods receipt', 'engineer' => 'Engineer return', 'transfer' => 'Stock transfer', 'return' => 'Customer return', 'warranty' => 'Warranty claim'];

    public const SCRAP_TYPES = ['physical_damage' => 'Physical damage', 'not_repairable' => 'Cannot be repaired', 'warranty' => 'Replaced under warranty', 'expired' => 'Obsolete or expired', 'missing_parts' => 'Missing parts', 'other' => 'Other'];

    protected $fillable = ['damage_number', 'product_id', 'product_serial_id', 'warehouse_id', 'vendor_id', 'quantity', 'source', 'source_ref', 'reason', 'damage_date', 'photos', 'remarks', 'status', 'claim_reference', 'scrap_type', 'warranty_claim_id', 'reported_by', 'scrap_requested_by'];

    protected $casts = ['photos' => 'array', 'damage_date' => 'date'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function serial()
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function reporter()
    {
        return $this->belongsTo(Staff::class, 'reported_by');
    }

    public function logs()
    {
        return $this->hasMany(DamagedStockLog::class);
    }
}
