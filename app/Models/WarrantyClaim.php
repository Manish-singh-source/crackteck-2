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
        'estimated_days',
        'expected_return_date',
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
        'expected_return_date' => 'date',
        'estimated_days' => 'integer',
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

    /** Expected return date from the explicit date or start date + estimated days. */
    public function getEffectiveExpectedReturnDateAttribute()
    {
        if ($this->expected_return_date) {
            return $this->expected_return_date;
        }

        if ($this->estimated_days && ($start = $this->sent_for_repair_date ?? $this->received_date)) {
            return $start->copy()->addDays($this->estimated_days);
        }

        return null;
    }

    /** Days remaining until expected return (negative means overdue) for open claims. */
    public function getRemainingDaysAttribute(): ?int
    {
        if (! in_array($this->status, ['received', 'in_repair'], true) || ! $this->effective_expected_return_date) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->effective_expected_return_date->startOfDay(), false);
    }

    /** Total days from receipt (or repair start) until successful repair/replacement. */
    public function getSuccessfulTurnaroundDaysAttribute(): ?int
    {
        if (! in_array($this->status, ['repaired', 'replaced'], true) || ! $this->repaired_date) {
            return null;
        }

        $start = $this->received_date ?? $this->sent_for_repair_date;
        if (! $start) {
            return null;
        }

        return max(0, (int) $start->startOfDay()->diffInDays($this->repaired_date->startOfDay(), false));
    }
}
