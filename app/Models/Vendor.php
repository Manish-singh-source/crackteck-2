<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vendor extends Model
{
    //
    protected $fillable = [
        'vendor_code',
        'company_name',
        'first_name',
        'last_name',
        'phone',
        'email',
        'address1',
        'address2',
        'city',
        'state',
        'country',
        'pincode',
        'pan_no',
        'gst_no',
        'remarks',
        'status',
        'created_by',
    ];

    /** Company name, else the contact person. */
    public function displayName(): string
    {
        return $this->company_name ?: trim($this->first_name.' '.$this->last_name);
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'vendor_id');
    }
}
