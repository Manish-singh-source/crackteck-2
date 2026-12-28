<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Manual correction of stock. It changes stock only when someone else approves it. */
class StockAdjustment extends Model
{
    public const STATUSES = ['pending' => ['Awaiting approval', 'warning'], 'approved' => ['Approved', 'success'], 'rejected' => ['Rejected', 'danger']];

    public const REASONS = ['Stock count difference', 'Found extra stock', 'Lost or stolen', 'Wrong entry correction', 'Used internally', 'Other'];

    protected $fillable = ['adjustment_number', 'product_id', 'warehouse_id', 'type', 'quantity', 'reason', 'remarks', 'serials', 'stock_count_id', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['serials' => 'array', 'decided_at' => 'datetime'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requester()
    {
        return $this->belongsTo(Staff::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(Staff::class, 'decided_by');
    }
}
