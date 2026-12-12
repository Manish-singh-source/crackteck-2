<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarrantyClaim extends Model
{
    public const STATUS_LABELS = [
        'received' => 'Received',
        'in_repair' => 'In Repair',
        'repaired' => 'Repaired',
        'replaced' => 'Replaced (Scrapped)',
        'rejected' => 'Rejected',
    ];

    public const STATUS_BADGES = [
        'received' => 'bg-info-subtle text-info',
        'in_repair' => 'bg-warning-subtle text-warning',
        'repaired' => 'bg-success-subtle text-success',
        'replaced' => 'bg-primary-subtle text-primary',
        'rejected' => 'bg-danger-subtle text-danger',
    ];

    protected $fillable = [
        'claim_number',
        'warranty_id',
        'old_serial_number',
        'new_serial_number',
        'received_date',
        'issue_description',
        'within_warranty',
        'service_center_name',
        'service_center_phone',
        'service_center_address',
        'sent_for_repair_date',
        'status',
        'repaired_date',
        'repair_notes',
        'rejection_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'received_date' => 'date',
        'repaired_date' => 'date',
        'sent_for_repair_date' => 'date',
        'within_warranty' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (WarrantyClaim $claim) {
            if (empty($claim->claim_number)) {
                $claim->claim_number = Warranty::generateNumber('WCL');
            }
        });
    }

    public function warranty()
    {
        return $this->belongsTo(Warranty::class);
    }

    /** The damaged unit, when the claim ended in scrap & replace. */
    public function scrapItem()
    {
        return $this->hasOne(ScrapItem::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'bg-secondary-subtle text-secondary';
    }
}
