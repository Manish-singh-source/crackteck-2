<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A contact with a customer that is not a phone call (those are call logs): email, WhatsApp, visit ... */
class CustomerInteraction extends Model
{
    public const CHANNELS = ['email' => 'Email', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'meeting' => 'Meeting', 'visit' => 'Visit', 'note' => 'Internal Note'];

    public const DIRECTIONS = ['incoming' => 'From customer', 'outgoing' => 'To customer'];

    protected $fillable = ['customer_id', 'staff_id', 'channel', 'direction', 'subject', 'details', 'happened_at'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
