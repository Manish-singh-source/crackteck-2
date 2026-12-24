<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id', 'warehouse_id', 'movement_type', 'quantity', 'stock_before', 'stock_after',
        'reference_type', 'reference_id', 'created_by', 'notes',
    ];
}
