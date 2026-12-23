<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesCommissionPayout extends Model
{
    protected $fillable = ['payout_number', 'staff_id', 'amount', 'payment_mode', 'payment_reference', 'notes', 'paid_by', 'paid_at'];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'datetime'];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function paidBy()
    {
        return $this->belongsTo(Staff::class, 'paid_by');
    }
}
