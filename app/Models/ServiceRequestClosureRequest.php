<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceRequestClosureRequest extends Model
{
    public const STATUSES = [
        'pending' => 'Pending Approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
        'reversed' => 'Reopened',
    ];

    public const STATUS_COLORS = [
        'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'withdrawn' => 'secondary', 'reversed' => 'info',
    ];

    protected $fillable = [
        'service_request_id', 'type', 'reason_category', 'reason', 'previous_status', 'status',
        'requested_by', 'decided_by', 'decided_at', 'decision_remarks',
        'reversed_by', 'reversed_at', 'reversal_remarks',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'decided_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'reversed_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === 'cancel' ? 'Cancel' : 'Close';
    }

    public function getReasonLabelAttribute(): string
    {
        return config("case_closure.{$this->type}_reasons.{$this->reason_category}") ?? ucwords(str_replace('_', ' ', $this->reason_category));
    }

    /** Service request status the case gets when the request is approved. */
    public function getTargetStatusAttribute(): string
    {
        return $this->type === 'cancel' ? 'cancelled' : 'closed';
    }
}
