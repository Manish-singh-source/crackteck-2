<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Goods that came back from a customer. They stay in quarantine until they are inspected. */
class StockReturn extends Model
{
    public const STATUSES = ['pending' => ['Returned, inspection pending', 'warning'], 'restocked' => ['Good, back in stock', 'success'], 'repair' => ['Sent for repair', 'primary'], 'warranty_claim' => ['Warranty claim', 'info'], 'scrap' => ['Marked for scrap', 'danger']];

    protected $attributes = ['status' => 'pending'];

    protected $fillable = ['return_number', 'product_id', 'product_serial_id', 'quantity', 'warehouse_id', 'invoice_id', 'sales_return_id', 'order_id', 'return_order_id', 'service_request_id', 'customer_id', 'engineer_id', 'return_date', 'reason', 'remarks', 'photos', 'received_by',
        'status', 'inspection_notes', 'inspection_photos', 'inspected_by', 'inspected_at', 'warehouse_rack_id', 'damaged_stock_id'];

    protected $casts = ['photos' => 'array', 'inspection_photos' => 'array', 'return_date' => 'date', 'inspected_at' => 'datetime'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function serial()
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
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

    public function receiver()
    {
        return $this->belongsTo(Staff::class, 'received_by');
    }

    public function inspector()
    {
        return $this->belongsTo(Staff::class, 'inspected_by');
    }

    public function rack()
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }

    public function damaged()
    {
        return $this->belongsTo(DamagedStock::class, 'damaged_stock_id');
    }

    public function reference(): string
    {
        return $this->invoice?->invoice_number ?? $this->order?->order_number ?? $this->serviceRequest?->request_id ?? '—';
    }
}
