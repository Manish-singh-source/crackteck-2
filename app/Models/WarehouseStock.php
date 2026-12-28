<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quantity of one product held in one warehouse. products.stock_quantity is the total over all warehouses. */
class WarehouseStock extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'quantity', 'warehouse_rack_id', 'min_stock'];

    protected static function booted(): void
    {
        static::saved(function (WarehouseStock $row) {
            if ($row->warehouse_rack_id || $row->getOriginal('warehouse_rack_id')) {
                WarehouseRack::recount([$row->warehouse_rack_id, $row->getOriginal('warehouse_rack_id')]);
            }
        });
    }

    public function rack()
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
