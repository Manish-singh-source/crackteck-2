<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuditDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'audit_assignment_id',
        'device_type',
        'brand',
        'model',
        'serial_number',
        'os_version',
        'purchase_date',
        'existing_issues',
        'physical_condition',
        'installed_software',
        'photo_url',
        'amc_suggested_price',
        'warranty_status',
        'warranty_type',
        'warranty_start_date',
        'warranty_expiry_date',
        'warranty_provider',
        'warranty_ref_number',
    ];

    protected $casts = [
        'purchase_date'        => 'date',
        'warranty_start_date'  => 'date',
        'warranty_expiry_date' => 'date',
        'amc_suggested_price'  => 'decimal:2',
    ];

    public function auditAssignment()
    {
        return $this->belongsTo(AuditAssignment::class);
    }

    public function quotationProduct()
    {
        return $this->hasOne(QuotationProduct::class);
    }

    public function isWarrantyActive(): bool
    {
        return $this->warranty_status === 'in_warranty'
            && $this->warranty_expiry_date
            && $this->warranty_expiry_date->isFuture();
    }
}
