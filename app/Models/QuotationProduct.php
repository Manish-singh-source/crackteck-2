<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuotationProduct extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'quotation_id',
        'audit_device_id',
        'sku',
        'quantity',
        'unit_price',
        'discount_per_unit',
        'tax_rate',
        'line_total',
        'sort_order',

        'name',
        'type',
        'device_type',
        'model_no',
        'hsn',
        'serial_number',
        'os_version',
        'purchase_date',
        'brand',
        'description',
        'images',
        'existing_issues',
        'amc_category',

        // warranty
        'warranty_status',
        'warranty_type',
        'warranty_start_date',
        'warranty_expiry_date',
        'warranty_provider',
        'warranty_ref_number',

        // barcode
        'barcode_value',
        'barcode_image_url',
        'barcode_type',
    ];

    protected $casts = [
        'purchase_date'        => 'date',
        'warranty_start_date'  => 'date',
        'warranty_expiry_date' => 'date',
    ];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function auditDevice()
    {
        return $this->belongsTo(AuditDevice::class);
    }
}
