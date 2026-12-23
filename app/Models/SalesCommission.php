<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesCommission extends Model
{
    protected $fillable = ['staff_id', 'quotation_id', 'lead_id', 'deal_value', 'rate', 'commission_amount', 'collected_ratio', 'earned_amount', 'paid_amount', 'status', 'closed_at'];

    protected $casts = [
        'deal_value' => 'decimal:2', 'rate' => 'decimal:2', 'commission_amount' => 'decimal:2',
        'collected_ratio' => 'decimal:4', 'earned_amount' => 'decimal:2', 'paid_amount' => 'decimal:2', 'closed_at' => 'datetime',
    ];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    /** Earned and not yet paid out. */
    public function dueAmount(): float
    {
        return max(0, round((float) $this->earned_amount - (float) $this->paid_amount, 2));
    }
}
