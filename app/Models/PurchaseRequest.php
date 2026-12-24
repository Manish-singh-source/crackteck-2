<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Row 95: request to buy stock that is not available (escalated from a spare-part request or raised by the warehouse). */
class PurchaseRequest extends Model
{
    public const STATUSES = [
        'open' => ['Open – to order', 'warning'],
        'ordered' => ['Ordered from vendor', 'info'],
        'received' => ['Received', 'success'],
        'cancelled' => ['Cancelled', 'secondary'],
    ];

    protected $fillable = [
        'pr_number', 'product_id', 'quantity', 'request_part_id', 'warehouse_id', 'priority', 'status', 'reason', 'vendor_id',
        'vendor_purchase_order_id', 'expected_date', 'notes', 'requested_by', 'handled_by', 'ordered_at', 'received_at',
    ];

    protected $casts = ['expected_date' => 'date', 'ordered_at' => 'datetime', 'received_at' => 'datetime'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function requestPart()
    {
        return $this->belongsTo(ServiceRequestProductRequestPart::class, 'request_part_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorBill()
    {
        return $this->belongsTo(VendorPurchaseOrder::class, 'vendor_purchase_order_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requester()
    {
        return $this->belongsTo(Staff::class, 'requested_by');
    }

    public function handler()
    {
        return $this->belongsTo(Staff::class, 'handled_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['open', 'ordered']) && $this->expected_date && $this->expected_date->endOfDay()->isPast();
    }
}
