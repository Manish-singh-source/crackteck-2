<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EngineerStockLog extends Model
{
    protected $fillable = ['engineer_stock_id', 'type', 'status', 'quantity', 'serial_ids', 'service_request_id', 'service_request_product_id', 'warehouse_id', 'damaged_quantity', 'remarks', 'created_by', 'verified_by', 'verified_at'];

    protected $casts = ['serial_ids' => 'array', 'verified_at' => 'datetime'];

    public function stock()
    {
        return $this->belongsTo(EngineerStock::class, 'engineer_stock_id');
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function device()
    {
        return $this->belongsTo(ServiceRequestProduct::class, 'service_request_product_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }
}
