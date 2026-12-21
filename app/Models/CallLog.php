<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CallLog extends Model
{
    public const DIRECTIONS = ['incoming' => 'Incoming', 'outgoing' => 'Outgoing'];

    public const STATUSES = ['open' => 'Open', 'follow_up' => 'Follow Up', 'resolved' => 'Resolved', 'not_answered' => 'Not Answered'];

    protected $fillable = [
        'customer_id', 'staff_id', 'service_request_id', 'direction', 'status',
        'subject', 'notes', 'duration_minutes', 'called_at', 'follow_up_at',
    ];

    protected $casts = [
        'called_at' => 'datetime',
        'follow_up_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }
}
