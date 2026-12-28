<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockTransferItem extends Model
{
    protected $fillable = ['stock_transfer_id', 'product_id', 'quantity', 'received_quantity', 'damaged_quantity', 'missing_quantity', 'serial_ids', 'warehouse_rack_id'];

    protected $casts = ['serial_ids' => 'array'];

    /** Dispatched and not yet accounted for at the destination. */
    public function outstanding(): int
    {
        return (int) $this->quantity - (int) $this->received_quantity - (int) $this->damaged_quantity - (int) $this->missing_quantity;
    }

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    /** Where the units are put at the destination. */
    public function rack()
    {
        return $this->belongsTo(WarehouseRack::class, 'warehouse_rack_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
