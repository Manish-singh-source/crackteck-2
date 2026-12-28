<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockReceiptItem extends Model
{
    protected $fillable = ['stock_receipt_id', 'product_id', 'ordered_quantity', 'received_quantity', 'quantity', 'damaged_quantity', 'short_quantity', 'damaged_serials', 'auto_serials', 'damage_reason', 'unit_cost', 'warehouse_rack_id', 'serials'];

    protected $casts = ['serials' => 'array', 'damaged_serials' => 'array', 'auto_serials' => 'boolean', 'unit_cost' => 'decimal:2'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function receipt()
    {
        return $this->belongsTo(StockReceipt::class, 'stock_receipt_id');
    }

    /** The units this line brought in. */
    public function units()
    {
        return $this->hasMany(ProductSerial::class, 'stock_receipt_id', 'stock_receipt_id')->whereColumn('product_serials.product_id', 'stock_receipt_items.product_id');
    }

    public function rack()
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }
}
