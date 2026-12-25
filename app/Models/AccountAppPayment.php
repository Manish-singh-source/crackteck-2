<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A payment reported by the Customer App, waiting for (or after) confirmation by Accounts. */
class AccountAppPayment extends Model
{
    protected $fillable = ['record_type', 'record_id', 'customer_id', 'amount', 'reference', 'status', 'reject_reason', 'decided_by'];

    protected $casts = ['amount' => 'decimal:2'];
}
