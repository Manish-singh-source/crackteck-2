<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Row 196: a credit period (days + limit) proposed for a customer, approved or rejected by a second person. */
class CustomerCreditRequest extends Model
{
    protected $fillable = ['customer_id', 'credit_days', 'credit_limit', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['decided_at' => 'datetime', 'credit_limit' => 'decimal:2'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function requester()
    {
        return $this->belongsTo(Staff::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(Staff::class, 'decided_by');
    }
}
