<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    //
    protected $fillable = [
        'branch_id',
        'warehouse_code',
        'name',
        'type',
        'address1',
        'address2',
        'city',
        'state',
        'country',
        'pincode',
        'contact_person_name',
        'phone_number',
        'alternate_phone_number',
        'email',
        'working_hours',
        'working_days',
        'max_store_capacity',
        'supported_operations',
        'zone_conf',
        'gst_no',
        'licence_no',
        'licence_doc',
        'default_warehouse',
        'verification_status',
        'status',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function racks(): HasMany
    {
        return $this->hasMany(WarehouseRack::class, 'warehouse_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'warehouse_id');
    }
}
