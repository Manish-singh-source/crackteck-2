<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerComplaintUpdate extends Model
{
    protected $fillable = ['customer_complaint_id', 'staff_id', 'type', 'from_status', 'to_status', 'note'];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(CustomerComplaint::class, 'customer_complaint_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
