<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id', 'warehouse_id', 'movement_type', 'quantity', 'stock_before', 'stock_after',
        'reference_type', 'reference_id', 'created_by', 'notes',
    ];

    public const TYPES = [
        'in' => 'Stock in', 'out' => 'Stock out', 'grn' => 'Goods received', 'issue' => 'Issued to engineer', 'engineer_return' => 'Returned by engineer',
        'transfer_in' => 'Transfer in', 'transfer_out' => 'Transfer out', 'transfer_loss' => 'Missing in transfer', 'transfer_damage' => 'Damaged in transfer',
        'adjustment' => 'Stock adjustment', 'damage' => 'Moved to damaged', 'damage_restored' => 'Damaged unit back in stock',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->movement_type] ?? ucfirst(str_replace('_', ' ', $this->movement_type));
    }
}
