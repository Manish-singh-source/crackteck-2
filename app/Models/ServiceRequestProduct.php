<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequestProduct extends Model
{
    //
    protected $fillable = [
        'service_requests_id',
        'name',
        'type',
        'model_no',
        'mac_address',
        'sku',
        'hsn',
        'purchase_date',
        'brand',
        'images',
        'description',
        'item_code_id',
        'service_charge',
        'service_type',
        'status',
        'work_performed',
        'work_performed_by',
        'work_performed_at',
    ];

    protected $casts = [
        'images' => 'array',
    ];

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_requests_id');
    }

    public function amcPlan()
    {
        return $this->hasOne(AmcPlan::class, 'service_request_product_id');
    }

    public function itemCode()
    {
        return $this->belongsTo(CoveredItem::class, 'item_code_id');
    }

    public function diagnosisDetails()
    {
        return $this->hasMany(EngineerDiagnosisDetail::class, 'service_request_product_id');
    }

    /**
     * Get the pickups for this service request product.
     */
    public function pickups()
    {
        return $this->hasMany(ServiceRequestProductPickup::class, 'product_id');
    }

    /**
     * Get the request parts for this service request product.
     */
    public function requestParts()
    {
        return $this->hasMany(ServiceRequestProductRequestPart::class, 'product_id');
    }

    public function requestedParts()
    {
        return $this->hasMany(ServiceRequestProductRequestPart::class, 'product_id');
    }

    public function productDiagnose() {
        // return DeviceSpecificDiagnosis::where('id', '=', $this->type)->first();
        return $this->hasOne(DeviceSpecificDiagnosis::class, 'id', 'type');
    }

    public function remoteSupportDiagnose() {
        return $this->hasOne(RemoteSupportDiagnosis::class, 'service_request_product_id');
    }

    public function productType() {
        return $this->belongsTo(DeviceSpecificDiagnosis::class, 'type');
    }
}
