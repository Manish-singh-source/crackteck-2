<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One issue of a product to an engineer, with what happened to it since. */
class EngineerStock extends Model
{
    protected $fillable = ['issue_number', 'engineer_id', 'product_id', 'warehouse_id', 'request_part_id', 'stock_transfer_id', 'issued_quantity', 'consumed_quantity', 'returned_quantity', 'transferred_quantity', 'issue_date', 'remarks', 'issued_by'];

    protected $casts = ['issue_date' => 'date'];

    /** What the engineer still holds. */
    public const HELD_SQL = '(CAST(issued_quantity AS SIGNED) - consumed_quantity - returned_quantity - transferred_quantity)';

    public function held(): int
    {
        return (int) $this->issued_quantity - (int) $this->consumed_quantity - (int) $this->returned_quantity - (int) $this->transferred_quantity;
    }

    /** Held and not already waiting for the warehouse to verify a return. */
    public function free(): int
    {
        return $this->held() - (int) $this->logs()->where('type', 'return')->where('status', 'pending')->sum('quantity');
    }

    public function scopeHolding($q)
    {
        return $q->whereRaw(self::HELD_SQL.' > 0');
    }

    public function engineer()
    {
        return $this->belongsTo(Staff::class, 'engineer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requestPart()
    {
        return $this->belongsTo(ServiceRequestProductRequestPart::class, 'request_part_id');
    }

    public function issuer()
    {
        return $this->belongsTo(Staff::class, 'issued_by');
    }

    public function logs()
    {
        return $this->hasMany(EngineerStockLog::class);
    }

    /** Serial-tracked units of this issue that are still with the engineer. */
    public function serials()
    {
        return $this->hasMany(ProductSerial::class)->where('status', 'with_engineer');
    }
}
