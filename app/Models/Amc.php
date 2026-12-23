<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Amc extends Model
{
    use LogsActivity;
    //
    protected $fillable = [
        'request_id',
        'service_type',
        'amc_type',
        'customer_id',
        'customer_address_id',
        'amc_plan_id',
        'renewed_from_id',
        'renewed_to_id',
        'otp',
        'otp_expiry',
        'visit_date',
        'reschedule_date',
        'request_date',
        'request_source',
        'status',
        'payment_status',
        'payment_amount',
        'payment_currency',
        'paid_at',
        'created_by',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    /**
     * Configure activity logging options.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'request_id',
                'service_type',
                'amc_type',
                'customer_id',
                'customer_address_id',
                'amc_plan_id',
                'otp',
                'otp_expiry',
                'visit_date',
                'reschedule_date',
                'request_date',
                'request_source',
                'status',
                'payment_status',
                'payment_amount',
                'payment_currency',
                'paid_at',
                'created_by',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "AMC {$eventName}");
    }

    // Display versions of the contract dates (same rule as contractStart()/contractEnd(),
    // so the customer history and the AMC page show the same period).
    public function getStartDateAttribute()
    {
        return $this->contractStart()?->format('d M Y');
    }

    public function getEndDateAttribute()
    {
        return $this->contractEnd()?->format('d M Y');
    }

    /** Contract start: the request date, falling back to when the record was created. */
    public function contractStart(): ?Carbon
    {
        $start = $this->request_date ?: $this->created_at;

        return $start ? Carbon::parse($start)->startOfDay() : null;
    }

    /** Contract end = renewal date: start + plan duration (months). */
    public function contractEnd(): ?Carbon
    {
        $start = $this->contractStart();
        $months = (int) ($this->amcPlan?->duration ?? 0);

        return ($start && $months > 0) ? $start->copy()->addMonths($months)->subDay() : null;
    }

    /** Days left until renewal (negative once expired), or null when unknown. */
    public function daysToRenewal(): ?int
    {
        $end = $this->contractEnd();

        return $end ? (int) now()->startOfDay()->diffInDays($end, false) : null;
    }

    /** expired | renewal_due (within 30 days) | running | unknown */
    public function renewalState(): string
    {
        $days = $this->daysToRenewal();

        return match (true) {
            $days === null => 'unknown',
            $days < 0 => 'expired',
            $days <= 30 => 'renewal_due',
            default => 'running',
        };
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function customerAddress()
    {
        return $this->belongsTo(CustomerAddressDetail::class, 'customer_address_id');
    }

    public function amcPlan()
    {
        return $this->belongsTo(AmcPlan::class, 'amc_plan_id');
    }

    public function amcProducts()
    {
        return $this->hasMany(AmcProduct::class, 'amc_id');
    }

    public function changeLogs()
    {
        return $this->hasMany(AmcChangeLog::class)->latest();
    }

    public function renewedFrom()
    {
        return $this->belongsTo(Amc::class, 'renewed_from_id');
    }

    public function renewedTo()
    {
        return $this->belongsTo(Amc::class, 'renewed_to_id');
    }

    public function amcScheduleMeetings()
    {
        return $this->hasMany(AmcScheduleMeeting::class, 'amc_id');
    }

    public function amcTickets()
    {
        return $this->hasMany(AmcTicket::class, 'amc_id');
    }

    public function remoteAmcPayments()
    {
        return $this->hasMany(RemoteAmcPayment::class);
    }
}
