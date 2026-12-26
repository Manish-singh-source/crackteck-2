<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Warranty extends Model
{
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_SERIAL_PENDING = 'serial_pending';

    protected $fillable = [
        'warranty_number',
        'product_id',
        'product_serial_id',
        'serial_number',
        'original_serial_number',
        'customer_id',
        'customer_name',
        'customer_phone',
        'order_id',
        'order_item_id',
        'source',
        'warranty_months',
        'start_date',
        'end_date',
        'repair_count',
        'notes',
        'created_by',
        'invoice_id',
        'installed_on',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'installed_on' => 'date',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function unit()
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Warranty $warranty) {
            if (empty($warranty->warranty_number)) {
                $warranty->warranty_number = self::generateNumber('WAR');
            }
        });
    }

    public static function generateNumber(string $prefix): string
    {
        return $prefix.'-'.date('Ymd').'-'.strtoupper(Str::random(6));
    }

    public static function calculateEndDate($startDate, int $months): Carbon
    {
        // e.g. start 15 Jan 2026 + 12 months => valid up to and including 14 Jan 2027
        return Carbon::parse($startDate)->addMonthsNoOverflow($months)->subDay();
    }

    /** True while today is on or before the end date. */
    public function isWithinWarranty(?Carbon $on = null): bool
    {
        $on = ($on ?? now())->copy()->startOfDay();

        return $on->lte($this->end_date) && $on->gte($this->start_date);
    }

    public function getStatusAttribute(): string
    {
        if (empty($this->serial_number)) {
            return self::STATUS_SERIAL_PENDING;
        }

        return $this->end_date->endOfDay()->isPast() ? self::STATUS_EXPIRED : self::STATUS_ACTIVE;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'In Warranty',
            self::STATUS_EXPIRED => 'Expired',
            default => 'Serial Pending',
        };
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'bg-success-subtle text-success',
            self::STATUS_EXPIRED => 'bg-danger-subtle text-danger',
            default => 'bg-warning-subtle text-warning',
        };
    }

    public function getDaysLeftAttribute(): int
    {
        return max(0, (int) now()->startOfDay()->diffInDays($this->end_date, false));
    }

    /** Scope: filter by computed status. */
    public function scopeStatus($query, ?string $status)
    {
        return match ($status) {
            self::STATUS_ACTIVE => $query->whereNotNull('serial_number')->whereDate('end_date', '>=', today()),
            self::STATUS_EXPIRED => $query->whereNotNull('serial_number')->whereDate('end_date', '<', today()),
            self::STATUS_SERIAL_PENDING => $query->whereNull('serial_number'),
            default => $query,
        };
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productSerial()
    {
        return $this->belongsTo(ProductSerial::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function claims()
    {
        return $this->hasMany(WarrantyClaim::class)->latest('id');
    }

    public function openClaim()
    {
        return $this->hasOne(WarrantyClaim::class)->whereIn('status', ['received', 'in_repair'])->latest('id');
    }
}
