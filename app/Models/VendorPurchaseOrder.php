<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorPurchaseOrder extends Model
{
    //

    protected $fillable = [
        'vendor_id',
        'po_number',
        'invoice_number',
        'invoice_pdf',
        'purchase_date',
        'po_amount_due_date',
        'po_amount',
        'po_amount_paid',
        'po_amount_pending',
        'taxable_amount',
        'tax_amount',
        'vendor_gstin',
        'po_status',
        'remarks',
        'purchase_order_id',
        'warehouse_id',
    ];

    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items()
    {
        return $this->hasMany(VendorBillItem::class);
    }

    public function receipts()
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'vendor_purchase_order_id');
    }
}
