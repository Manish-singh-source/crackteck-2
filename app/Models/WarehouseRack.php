<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseRack extends Model
{
    //
    protected $fillable = [
        'warehouse_id',
        'rack_name',
        'zone_area',
        'rack_no',
        'level_no',
        'position_no',
        'floor',
        'quantity',
        'filled_quantity',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'warehouse_rack_id');
    }

    /** e.g. "Rack A · Zone 1 · L2-P3" */
    public function label(): string
    {
        return trim($this->rack_name.($this->zone_area ? ' · '.$this->zone_area : '').' · L'.($this->level_no ?? '-').'-P'.($this->position_no ?? '-'));
    }

    public function freeSpace(): int
    {
        return max(0, (int) $this->quantity - (int) $this->filled_quantity);
    }
}
