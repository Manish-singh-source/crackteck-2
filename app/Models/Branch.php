<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = ['code', 'name', 'city', 'state', 'address', 'phone', 'manager_staff_id', 'status'];

    public function warehouses()
    {
        return $this->hasMany(Warehouse::class);
    }

    public function manager()
    {
        return $this->belongsTo(Staff::class, 'manager_staff_id');
    }
}
