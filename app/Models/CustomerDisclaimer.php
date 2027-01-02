<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerDisclaimer extends Model
{
    public $timestamps = false;

    protected $fillable = ['customer_id', 'type', 'context_id', 'version', 'ip', 'accepted_at'];

    protected $casts = ['accepted_at' => 'datetime'];
}
