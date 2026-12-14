<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturnItem extends Model
{
    protected $fillable = [
        'sales_return_id', 'invoice_item_id', 'product_id', 'quantity',
        'unit_price', 'condition', 'line_total',
    ];

    public function salesReturn() { return $this->belongsTo(SalesReturn::class); }
    public function invoiceItem() { return $this->belongsTo(InvoiceItem::class); }
    public function product() { return $this->belongsTo(Product::class); }
}
