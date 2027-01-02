<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceRequestProductPickup extends Model
{
    //
    use SoftDeletes;

    /** Statuses in which the device has been collected: photos can be added and a slip printed. */
    public const COLLECTED = ['picked', 'received', 'completed', 'returned'];

    protected $fillable = [
        'request_id',
        'product_id',
        'engineer_id',
        'reason',
        'assigned_person_type',
        'assigned_person_id',
        'status',
        'otp',
        'otp_expiry',
        'admin_approved_at',
        'customer_approved_at',
        'customer_rejected_at',
        'assigned_at',
        'approved_at',
        'picked_at',
        'received_at',
        'cancelled_at',
        'returned_at',
        // Round 5: intake record (rows 75, 76, 78)
        'pickup_photos',
        'condition_notes',
        'accessories',
        'walk_in',
        'slip_number',
        'handed_over_at',
        'handover_note',
    ];

    /** The OTP goes to the customer by SMS only; never serialise it. */
    protected $hidden = ['otp'];

    protected $casts = [
        'assigned_at' => 'datetime',
        'approved_at' => 'datetime',
        'picked_at' => 'datetime',
        'received_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'returned_at' => 'datetime',
        'otp_expiry' => 'datetime',
        'admin_approved_at' => 'datetime',
        'customer_approved_at' => 'datetime',
        'customer_rejected_at' => 'datetime',
        'pickup_photos' => 'array',
        'walk_in' => 'boolean',
        'handed_over_at' => 'datetime',
    ];

    public static function nextSlipNumber(): string
    {
        $prefix = 'PS-'.now()->format('Ym').'-';
        $last = static::where('slip_number', 'like', $prefix.'%')->orderByDesc('slip_number')->value('slip_number');

        return $prefix.str_pad(((int) substr((string) $last, -4)) + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get the service request that owns this pickup.
     */
    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    /**
     * Get the service request product.
     */
    public function serviceRequestProduct()
    {
        return $this->belongsTo(ServiceRequestProduct::class, 'product_id');
    }

    /**
     * Get the assigned engineer from assigned_engineers table.
     */
    public function assignedEngineer()
    {
        return $this->belongsTo(AssignedEngineer::class, 'engineer_id');
    }

    /**
     * Get the assigned person (Delivery Man or Engineer).
     */
    public function assignedPerson()
    {
        return $this->belongsTo(Staff::class, 'assigned_person_id');
    }

    /**
     * Scope for pending pickups.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for assigned pickups.
     */
    public function scopeAssigned($query)
    {
        return $query->where('status', 'assigned');
    }
}
