<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Installation of one sold unit. The engineer scans the unit, which must be the one sold on the invoice or order. */
class Installation extends Model
{
    public const STATUSES = ['assigned' => ['Assigned', 'warning'], 'scanned' => ['Unit checked', 'info'], 'completed' => ['Completed', 'success'], 'cancelled' => ['Cancelled', 'secondary']];

    protected $attributes = ['status' => 'assigned'];

    protected $fillable = ['installation_number', 'product_serial_id', 'invoice_id', 'order_id', 'service_request_id', 'customer_id', 'engineer_id', 'address', 'scheduled_date', 'status', 'scanned_at', 'completed_at', 'completed_by', 'remarks', 'photos', 'assigned_by'];

    protected $casts = ['scheduled_date' => 'date', 'scanned_at' => 'datetime', 'completed_at' => 'datetime', 'photos' => 'array'];

    public function serial()
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function engineer()
    {
        return $this->belongsTo(Staff::class, 'engineer_id');
    }

    public function saleReference(): string
    {
        return $this->invoice?->invoice_number ?? $this->order?->order_number ?? '—';
    }
}
