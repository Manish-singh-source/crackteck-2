<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Units set aside for an engineer. They leave warehouse stock only after the engineer's OTP is confirmed. */
class EngineerHandover extends Model
{
    public const STATUSES = ['pending' => ['Waiting for engineer OTP', 'warning'], 'verified' => ['OTP confirmed', 'info'], 'issued' => ['Issued', 'success'], 'cancelled' => ['Cancelled', 'secondary']];

    public const OPEN = ['pending', 'verified'];

    protected $attributes = ['status' => 'pending'];

    protected $fillable = ['handover_number', 'engineer_id', 'product_id', 'warehouse_id', 'request_part_id', 'quantity', 'serial_ids', 'issue_date', 'remarks', 'status', 'otp', 'otp_expires_at', 'otp_attempts', 'verified_at', 'verified_via', 'engineer_stock_id', 'created_by'];

    protected $hidden = ['otp'];

    protected $casts = ['serial_ids' => 'array', 'issue_date' => 'date', 'otp_expires_at' => 'datetime', 'verified_at' => 'datetime'];

    public function engineer()
    {
        return $this->belongsTo(Staff::class, 'engineer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requestPart()
    {
        return $this->belongsTo(ServiceRequestProductRequestPart::class, 'request_part_id');
    }

    public function creator()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    public function serials()
    {
        return ProductSerial::whereIn('id', $this->serial_ids ?? [])->get();
    }
}
