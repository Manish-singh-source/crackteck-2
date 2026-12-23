<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use HasFactory;

    //
    protected $fillable = [
        'amc_id',
        'customer_id',
        'staff_id',
        'customer_address_id',
        'lead_number',
        'requirement_type',
        'budget_range',
        'urgency',
        'estimated_value',
        'status',
        'notes',

    ];

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function customerAddress()
    {
        return $this->belongsTo(CustomerAddressDetail::class, 'customer_address_id');
    }

    public function companyDetails()
    {
        // The company row belongs to the lead's customer (customer_company_details.customer_id);
        // the old belongsTo matched the company's own id against customer_id, i.e. the wrong company.
        return $this->hasOne(CustomerCompanyDetail::class, 'customer_id', 'customer_id');
    }

    public function quotation()
    {
        return $this->hasOne(Quotation::class, 'lead_id');
    }

    public function amcs()
    {
        return $this->belongsTo(Amc::class, 'amc_id');
    }

    public function auditAssignments()
    {
        return $this->hasMany(AuditAssignment::class, 'lead_id');
    }

    public function latestAuditAssignment()
    {
        return $this->hasOne(AuditAssignment::class, 'lead_id')->latestOfMany();
    }
}
