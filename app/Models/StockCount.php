<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Physical count of one warehouse. Differences change stock only when someone else approves the count. */
class StockCount extends Model
{
    public const STATUSES = ['draft' => ['Counting', 'info'], 'pending' => ['Awaiting approval', 'warning'], 'approved' => ['Approved', 'success'], 'cancelled' => ['Cancelled', 'secondary']];

    public const OPEN = ['draft', 'pending'];

    protected $fillable = ['count_number', 'warehouse_id', 'scope', 'status', 'remarks', 'created_by', 'submitted_by', 'submitted_at', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['submitted_at' => 'datetime', 'decided_at' => 'datetime'];

    public function items()
    {
        return $this->hasMany(StockCountItem::class);
    }

    public function adjustments()
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    public function submitter()
    {
        return $this->belongsTo(Staff::class, 'submitted_by');
    }

    public function decider()
    {
        return $this->belongsTo(Staff::class, 'decided_by');
    }
}
