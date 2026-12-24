<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockTransfer extends Model
{
    public const STATUSES = [
        'requested' => ['Awaiting approval', 'warning'],
        'approved' => ['Approved, to dispatch', 'info'],
        'dispatched' => ['In transit', 'primary'],
        'received' => ['Received', 'success'],
        'rejected' => ['Rejected', 'danger'],
        'cancelled' => ['Cancelled', 'secondary'],
    ];

    protected $fillable = [
        'transfer_number', 'from_warehouse_id', 'to_warehouse_id', 'transfer_type', 'status', 'notes',
        'requested_by', 'approved_by', 'approved_at', 'decision_note', 'dispatched_by', 'dispatched_at', 'received_by', 'received_at',
    ];

    protected $casts = ['approved_at' => 'datetime', 'dispatched_at' => 'datetime', 'received_at' => 'datetime'];

    public function items()
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function fromWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function requester()
    {
        return $this->belongsTo(Staff::class, 'requested_by');
    }

    public function approver()
    {
        return $this->belongsTo(Staff::class, 'approved_by');
    }

    public function dispatcher()
    {
        return $this->belongsTo(Staff::class, 'dispatched_by');
    }

    public function receiver()
    {
        return $this->belongsTo(Staff::class, 'received_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }
}
