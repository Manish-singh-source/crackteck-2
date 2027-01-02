<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ServiceRequest extends Model
{
    /** An engineer is assigned but work has not started, so the case can still be given to someone else. */
    public const REASSIGNABLE_STATUSES = ['assigned_engineer', 'engineer_approved'];

    //
    use LogsActivity;

    protected $casts = [
        // 'request_date' => 'date',
        'job_sheet_at' => 'datetime',
    ];

    /** One job sheet per case, so its number follows the case ID. */
    public function jobSheetNumber(): string
    {
        return 'JS-'.$this->request_id;
    }

    protected $fillable = [
        'request_id',
        // 'item_code_id',
        'service_type',
        'customer_id',
        'customer_address_id',
        'request_date',
        'request_source',
        'visit_date',
        'reschedule_date',
        'created_by',
        'is_engineer_assigned',
        'status',
        'amc_plan_id',
        'otp',
        'otp_expiry',
        'preferred_start_date',
        'preferred_time',
        'visit_mode',
        'additional_notes',
    ];


    /**
     * Configure activity logging options.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'request_id',
                // 'item_code_id',
                'service_type',
                'customer_id',
                'customer_address_id',
                'request_date',
                'request_source',
                'visit_date',
                'reschedule_date',
                'created_by',
                'is_engineer_assigned',
                'status',
                'amc_plan_id',
                'otp',
                'otp_expiry',
                'preferred_start_date',
                'additional_notes',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "Service Request {$eventName}");
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /** Authorised cancel / close requests raised for this case. */
    public function closureRequests()
    {
        return $this->hasMany(ServiceRequestClosureRequest::class)->latest();
    }

    public function customerAddress()
    {
        return $this->belongsTo(CustomerAddressDetail::class, 'customer_id', 'customer_id');
    }

    public function addressDetail()
    {
        return $this->belongsTo(CustomerAddressDetail::class, 'customer_address_id');
    }

    public function customerCompany()
    {
        return $this->belongsTo(CustomerCompanyDetail::class, 'customer_id', 'customer_id');
    }

    public function customerPan()
    {
        return $this->belongsTo(CustomerPanCardDetail::class, 'customer_id', 'customer_id');
    }

    public function products()
    {
        return $this->hasMany(ServiceRequestProduct::class, 'service_requests_id');
    }

    public function parentCategorie()
    {
        return $this->belongsTo(ParentCategory::class, 'parent_category_id');
    }

    public function parentCategory()
    {
        return $this->belongsTo(ParentCategory::class, 'type');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'brand');
    }

    public function quickService()
    {
        return $this->belongsTo(CoveredItem::class, 'item_code_id');
    }

    public function amcPlan()
    {
        return $this->belongsTo(AmcPlan::class, 'amc_plan_id');
    }

    public function assignedEngineers()
    {
        return $this->hasMany(AssignedEngineer::class);
    }

    public function activeAssignment()
    {
        return $this->hasOne(AssignedEngineer::class)->where('status', 'active')->latest();
    }

    public function inactiveAssignments()
    {
        return $this->hasMany(AssignedEngineer::class)->where('status', 'inactive')->orderBy('created_at', 'desc');
    }

    public function quotations()
    {
        return $this->hasMany(ServiceRequestQuotation::class, 'request_id');
    }

    public function repairEstimates()
    {
        return $this->hasMany(RepairEstimate::class);
    }

    /**
     * Get the product returns for this service request.
     */
    public function productReturns()
    {
        return $this->hasMany(ServiceRequestProductReturn::class, 'request_id');
    }

    //
    public function amcScheduleMeetings()
    {
        return $this->hasMany(AmcScheduleMeeting::class, 'service_request_id')->orderBy('visits_count', 'asc');
    }

    // Remote Jobs 
    public function remoteSupportJob() {
        return $this->hasOne(RemoteSupportJob::class, 'service_request_id');
    }
    
}
