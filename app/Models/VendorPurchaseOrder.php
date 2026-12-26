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
    ];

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
