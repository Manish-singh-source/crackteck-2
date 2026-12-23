<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryUpdateLog extends Model
{
    protected $fillable = [
        'product_id',
        'ecommerce_order_id',
        'order_number',
        'old_quantity',
        'ordered_quantity',
        'new_quantity',
        'update_type',
        'notes',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'ecommerce_order_id');
    }
}
