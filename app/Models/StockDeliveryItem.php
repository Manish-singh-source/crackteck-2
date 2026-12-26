<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockDeliveryItem extends Model
{
    protected $fillable = ['stock_delivery_id', 'invoice_item_id', 'product_id', 'warehouse_id', 'quantity', 'serial_ids', 'dispatch_scans', 'delivery_scans'];

    protected $casts = ['serial_ids' => 'array', 'dispatch_scans' => 'array', 'delivery_scans' => 'array'];

    public function delivery()
    {
        return $this->belongsTo(StockDelivery::class, 'stock_delivery_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
