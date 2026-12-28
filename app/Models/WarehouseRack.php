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
        'status',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Units standing in these racks: serialized units by their serial, other products by their warehouse quantity. */
    public static function recount(array $ids): void
    {
        foreach (array_unique(array_filter($ids)) as $id) {
            $units = ProductSerial::where('warehouse_rack_id', $id)->whereNull('deleted_at')->count()
                + (int) WarehouseStock::where('warehouse_rack_id', $id)->whereHas('product', fn ($q) => $q->where('product_type', '!=', 'serialized'))->sum('quantity');
            static::whereKey($id)->update(['filled_quantity' => max(0, $units)]);
        }
    }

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
        return trim($this->rack_name.($this->rack_no && $this->rack_no !== $this->rack_name ? ' ('.$this->rack_no.')' : '').($this->zone_area ? ' · Row '.$this->zone_area : '').($this->level_no ? ' · Shelf '.$this->level_no : '').($this->position_no ? ' · Bin '.$this->position_no : ''));
    }

    public function freeSpace(): int
    {
        return max(0, (int) $this->quantity - (int) $this->filled_quantity);
    }
}
