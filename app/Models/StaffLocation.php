<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffLocation extends Model
{
    protected $fillable = ['staff_id', 'latitude', 'longitude', 'accuracy', 'speed', 'battery', 'activity', 'recorded_at'];

    protected $casts = ['recorded_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float'];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }
}
