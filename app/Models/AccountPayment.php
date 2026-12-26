<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Money received / paid that has no payment table of its own (invoices, vendor bills, expenses). */
class AccountPayment extends Model
{
    protected $fillable = ['txn_number', 'direction', 'record_type', 'record_id', 'amount', 'mode', 'reference', 'paid_on', 'employee_id', 'remarks', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            $payment->txn_number ??= 'TXN-'.Str::ulid();
            $payment->created_by ??= auth('staff_web')->id();
        });
    }
}
