<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quantity of one product held in one warehouse. products.stock_quantity is the total over all warehouses. */
class WarehouseStock extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'quantity'];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
