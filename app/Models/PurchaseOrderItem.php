<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'product_id', 'quantity', 'rate', 'gst_rate', 'tax_amount', 'line_total'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
