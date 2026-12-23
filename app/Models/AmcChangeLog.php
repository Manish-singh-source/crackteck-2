<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AmcChangeLog extends Model
{
    public const ACTIONS = ['device_added' => 'Device added', 'upgraded' => 'Plan upgraded', 'renewed' => 'Renewed'];

    protected $fillable = ['amc_id', 'action', 'details', 'amount', 'staff_id'];

    protected $casts = ['amount' => 'decimal:2'];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }
}
