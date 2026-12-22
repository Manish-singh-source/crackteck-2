<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feedback extends Model
{
    //
    protected $table = 'feedback';

    protected $fillable = [
        'customer_id',
        'service_id',
        'service_type',
        'rating',
        'comments',
        'source',
        'review_status',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    // Internal staff fields: never sent to the customer app (API responses serialize this model).
    protected $hidden = ['admin_notes', 'reviewed_by'];

    public const REVIEW_STATUSES = ['new' => 'New', 'reviewed' => 'Reviewed', 'actioned' => 'Actioned'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'rating' => 'integer'];
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_id', 'id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(Staff::class, 'reviewed_by');
    }

    public function complaints()
    {
        return $this->hasMany(CustomerComplaint::class);
    }

    /** positive (4-5), neutral (3), negative (1-2) */
    public function getSentimentAttribute(): string
    {
        return $this->rating >= 4 ? 'positive' : ($this->rating == 3 ? 'neutral' : 'negative');
    }
}
