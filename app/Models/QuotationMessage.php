<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'quotation_id',
        'sender_type',
        'sender_id',
        'sender_name',
        'message',
    ];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'id');
    }
}
