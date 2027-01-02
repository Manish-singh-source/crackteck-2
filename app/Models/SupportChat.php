<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportChat extends Model
{
    protected $fillable = ['customer_id', 'type', 'service_request_id', 'subject', 'status', 'last_message_at'];

    protected $casts = ['last_message_at' => 'datetime'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function messages()
    {
        return $this->hasMany(SupportChatMessage::class)->orderBy('id');
    }
}
