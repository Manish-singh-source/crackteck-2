<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Delivery of a sales invoice: units are scanned when they leave the warehouse and again at the customer. */
class StockDelivery extends Model
{
    public const STATUSES = ['assigned' => ['To dispatch', 'warning'], 'dispatched' => ['Out for delivery', 'primary'], 'delivered' => ['Delivered', 'success'], 'returned' => ['Not delivered, back in warehouse', 'dark'], 'cancelled' => ['Cancelled', 'secondary']];

    public const PAYMENTS = ['prepaid' => 'Prepaid', 'cod' => 'Cash / UPI on delivery', 'credit' => 'Credit (pay later)'];

    protected $attributes = ['status' => 'assigned'];

    protected $fillable = ['delivery_number', 'invoice_id', 'customer_id', 'delivery_person_id', 'address', 'scheduled_date', 'payment_type', 'status', 'otp', 'otp_expires_at', 'otp_attempts', 'dispatched_at', 'dispatched_by', 'delivered_at', 'delivered_by',
        'confirmation', 'confirmation_note', 'received_by_name', 'photos', 'close_reason', 'remarks', 'assigned_by'];

    protected $hidden = ['otp'];

    protected $casts = ['scheduled_date' => 'date', 'otp_expires_at' => 'datetime', 'dispatched_at' => 'datetime', 'delivered_at' => 'datetime', 'photos' => 'array'];

    public function items()
    {
        return $this->hasMany(StockDeliveryItem::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function person()
    {
        return $this->belongsTo(Staff::class, 'delivery_person_id');
    }

    public function dispatcher()
    {
        return $this->belongsTo(Staff::class, 'dispatched_by');
    }

    public function completer()
    {
        return $this->belongsTo(Staff::class, 'delivered_by');
    }
}
