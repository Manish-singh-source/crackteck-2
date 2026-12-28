<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Order placed with a vendor. It never changes stock; goods come in through the GRN. */
class PurchaseOrder extends Model
{
    public const STATUSES = [
        'draft' => ['Draft', 'secondary'], 'submitted' => ['Submitted', 'info'], 'partial' => ['Partly received', 'warning'],
        'received' => ['Received', 'success'], 'closed' => ['Closed short', 'dark'], 'cancelled' => ['Cancelled', 'danger'],
    ];

    protected $fillable = ['po_number', 'vendor_id', 'warehouse_id', 'po_date', 'expected_date', 'payment_terms', 'status', 'subtotal', 'discount_amount', 'tax_amount', 'total_amount', 'remarks', 'close_reason', 'created_by', 'submitted_at'];

    protected $casts = ['po_date' => 'date', 'expected_date' => 'date', 'submitted_at' => 'datetime'];

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    /** Vendor invoices entered against this order. */
    public function bills()
    {
        return $this->hasMany(VendorPurchaseOrder::class)->whereNull('deleted_at');
    }

    public function receipts()
    {
        return $this->hasMany(StockReceipt::class);
    }
}
