<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Razorpay order for a service bill or quotation invoice paid in the Customer App (amount in paise). */
class BillGatewayPayment extends Model
{
    protected $fillable = [
        'record_type', 'record_id', 'customer_id', 'gateway_order_id', 'gateway_payment_id', 'amount', 'currency',
        'status', 'method', 'app_payment_id', 'gateway_payload', 'paid_at',
    ];

    protected $casts = ['amount' => 'integer', 'gateway_payload' => 'array', 'paid_at' => 'datetime'];
}
