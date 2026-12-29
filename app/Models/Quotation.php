<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    use HasFactory;

    //
    protected $fillable = [
        'lead_id',
        'audit_assignment_id',
        'service_request_id', // row 172: quotation raised from a service / remote-support case
        'staff_id',
        'quote_id',
        'quote_number',
        'quote_date',
        'expiry_date',
        'total_items',
        'currency',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'status',
        'terms_conditions',
        'notes',
        'sent_at',
        'accepted_at',
        'quote_document_path',
        'customer_po_number',
        'customer_po_path',
        'customer_po_uploaded_at',
    ];

    protected $casts = [
        'customer_po_uploaded_at' => 'datetime',
    ];

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function leadDetails()
    {
        return $this->belongsTo(Lead::class, 'lead_id', 'id');
    }

    public function auditAssignment()
    {
        return $this->belongsTo(AuditAssignment::class, 'audit_assignment_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(QuotationProduct::class, 'quotation_id', 'id');
    }

    public function amcDetail()
    {
        return $this->hasMany(QuotationAmcDetail::class, 'quotation_id', 'id');
    }

    public function amcData()
    {
        return $this->hasOne(QuotationAmcDetail::class, 'quotation_id', 'id');
    }

    public function messages()
    {
        return $this->hasMany(QuotationMessage::class, 'quotation_id', 'id')->orderBy('created_at', 'asc');
    }
}
