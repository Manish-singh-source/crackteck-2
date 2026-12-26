<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorBillItem extends Model
{
    protected $fillable = ['vendor_purchase_order_id', 'product_id', 'description', 'quantity', 'unit_price', 'discount_amount', 'tax_rate', 'tax_amount', 'line_total'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
