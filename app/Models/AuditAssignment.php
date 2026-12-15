<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AuditAssignment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'lead_id',
        'field_executive_id',
        'assigned_by',
        'scheduled_date',
        'location',
        'client_contact',
        'status',
        'notes',
        'submitted_at',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'submitted_at'   => 'datetime',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function fieldExecutive()
    {
        return $this->belongsTo(Staff::class, 'field_executive_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(Staff::class, 'assigned_by');
    }

    public function devices()
    {
        return $this->hasMany(AuditDevice::class);
    }

    public function quotation()
    {
        return $this->hasOne(Quotation::class);
    }
}
