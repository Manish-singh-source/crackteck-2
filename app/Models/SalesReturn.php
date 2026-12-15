<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturn extends Model
{
    protected $fillable = [
        'invoice_id', 'customer_id', 'return_number', 'return_date', 'reason',
        'refund_method', 'refund_amount', 'status', 'notes', 'created_by',
    ];

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function items() { return $this->hasMany(SalesReturnItem::class); }
}
