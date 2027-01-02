<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerEnquiry extends Model
{
    public const TYPES = [
        'consultation' => 'IT consultation',
        'assessment' => 'On-site infrastructure assessment',
        'site_visit' => 'Site visit',
        'project_pricing' => 'Project pricing',
        'requirement' => 'Requirement submission',
        'amc_custom' => 'Custom AMC quotation',
    ];

    public const STATUSES = ['new' => 'New', 'in_review' => 'In review', 'quoted' => 'Quoted', 'converted' => 'Converted', 'closed' => 'Closed'];

    protected $fillable = ['enquiry_number', 'customer_id', 'lead_id', 'customer_address_id', 'type', 'subject', 'details', 'budget', 'preferred_date', 'preferred_time', 'duration_months', 'device_count', 'attachments', 'status', 'converted_type', 'converted_id', 'staff_note'];

    protected $casts = ['attachments' => 'array', 'preferred_date' => 'date'];

    protected static function booted(): void
    {
        static::creating(fn (self $e) => $e->enquiry_number ??= 'ENQ-'.now()->format('ymd').'-'.strtoupper(\Illuminate\Support\Str::random(5)));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }
}
