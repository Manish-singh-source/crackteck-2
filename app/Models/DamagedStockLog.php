<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DamagedStockLog extends Model
{
    protected $fillable = ['damaged_stock_id', 'status', 'note', 'staff_id'];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }
}
