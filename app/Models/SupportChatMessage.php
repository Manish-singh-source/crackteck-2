<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportChatMessage extends Model
{
    protected $fillable = ['support_chat_id', 'sender_type', 'sender_id', 'message', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];
}
