<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer refund or a purchase return that needs approval. */
class AccountAdjustment extends Model
{
    protected $fillable = ['kind', 'record_type', 'record_id', 'amount', 'reason', 'status', 'mode', 'reference', 'paid_on', 'requested_by', 'decided_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    public function requester()
    {
        return $this->belongsTo(Staff::class, 'requested_by');
    }
}
