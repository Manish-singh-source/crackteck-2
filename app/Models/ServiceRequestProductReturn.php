<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceRequestProductReturn extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'request_id',
        'product_id',
        'pickups_id',
        'assigned_person_type',
        'assigned_person_id',
        'reinstallation',
        'instructions',
        'status',
        'otp',
        'otp_expiry',
        'assigned_at',
        'accepted_at',
        'picked_at',
        'delivered_at',
        'installation_notes',
        'installed_at',
        'installed_by',
        'cancelled_at',
        'cancel_reason',
        'cancelled_by',
    ];

    protected $casts = [
        'reinstallation' => 'boolean',
        'assigned_at' => 'datetime',
        'accepted_at' => 'datetime',
        'picked_at' => 'datetime',
        'delivered_at' => 'datetime',
        'installed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'otp_expiry' => 'datetime',
    ];

    /** The device has not left the service centre yet. */
    public function canBeChanged(): bool
    {
        return in_array($this->status, ['pending', 'assigned', 'accepted'], true);
    }

    public function awaitingInstallation(): bool
    {
        return $this->reinstallation && $this->status === 'delivered' && ! $this->installed_at;
    }

    public function taskLabel(): string
    {
        return $this->reinstallation ? 'delivery and reinstallation' : 'delivery to the customer';
    }

    /**
     * Get the service request that owns this return.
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
     * Get the pickup record.
     */
    public function pickup()
    {
        return $this->belongsTo(ServiceRequestProductPickup::class, 'pickups_id');
    }

    /**
     * Get the assigned person (Delivery Man or Engineer).
     */
    public function assignedPerson()
    {
        return $this->belongsTo(Staff::class, 'assigned_person_id');
    }

    /**
     * Scope for pending returns.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for assigned returns.
     */
    public function scopeAssigned($query)
    {
        return $query->where('status', 'assigned');
    }
}
