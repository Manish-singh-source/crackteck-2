<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One product of a stock count. system_quantity is the stock at the moment the count was entered. */
class StockCountItem extends Model
{
    protected $fillable = ['stock_count_id', 'product_id', 'system_quantity', 'counted_quantity', 'serials', 'missing_serials', 'new_serials', 'note'];

    protected $casts = ['serials' => 'array', 'missing_serials' => 'array', 'new_serials' => 'array', 'system_quantity' => 'integer', 'counted_quantity' => 'integer'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /** Counted minus system, or null when not counted yet. */
    public function difference(): ?int
    {
        return $this->counted_quantity === null ? null : $this->counted_quantity - $this->system_quantity;
    }

    /** A unit can be missing while another turned up, so equal numbers can still need a correction. */
    public function needsCorrection(): bool
    {
        return $this->counted_quantity !== null && ($this->difference() !== 0 || $this->missing_serials || $this->new_serials);
    }
}
