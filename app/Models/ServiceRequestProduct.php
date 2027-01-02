<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequestProduct extends Model
{
    /** What the engineer advises for the device. */
    public const RECOMMENDATIONS = [
        'repair' => 'Repair',
        'replace_part' => 'Replace Part',
        'replace_device' => 'Replace Device',
        'take_amc' => 'Take AMC',
        'no_action' => 'No Action Needed',
        'other' => 'Other',
    ];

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
        'videos',
        'description',
        'item_code_id',
        'service_charge',
        'service_type',
        'status',
        'work_performed',
        'work_performed_by',
        'work_performed_at',
        'recommendation_type',
        'recommendation',
        'recommendation_by',
        'recommendation_at',
        'workshop_engineer_id',
        'workshop_assigned_at',
    ];

    protected $casts = [
        'images' => 'array',
        'videos' => 'array',
        'workshop_assigned_at' => 'datetime',
        'recommendation_at' => 'datetime',
    ];

    /** Staff member who recorded the engineer recommendation. */
    public function recommendedBy()
    {
        return $this->belongsTo(Staff::class, 'recommendation_by');
    }

    public function recommendationLabel(): ?string
    {
        return $this->recommendation_type
            ? (self::RECOMMENDATIONS[$this->recommendation_type] ?? $this->recommendation_type)
            : null;
    }

    /**
     * Earlier service / repair records of the same physical device for this customer,
     * matched on MAC address, SKU / serial or model number (or name + brand when none is set).
     */
    public function repairHistory(): \Illuminate\Support\Collection
    {
        $customerId = $this->serviceRequest?->customer_id;
        if (! $customerId) {
            return collect();
        }

        $query = static::query()
            ->whereKeyNot($this->id)
            ->whereHas('serviceRequest', fn ($q) => $q->where('customer_id', $customerId))
            ->with(['serviceRequest:id,request_id,service_type,status,created_at', 'workshopEngineer:id,first_name,last_name']);

        $keys = array_filter(['mac_address' => $this->mac_address, 'sku' => $this->sku, 'model_no' => $this->model_no], fn ($v) => trim((string) $v) !== '');
        if ($keys) {
            $query->where(function ($q) use ($keys) {
                foreach ($keys as $col => $val) {
                    $q->orWhere($col, $val);
                }
            });
        } else {
            $query->where('name', $this->name)->where('brand', $this->brand);
        }

        $items = $query->latest()->limit(20)->get();
        $estimates = RepairEstimate::whereIn('service_request_product_id', $items->pluck('id'))->where('status', 'approved')->get()->groupBy('service_request_product_id');
        $parts = ServiceRequestProductRequestPart::whereIn('product_id', $items->pluck('id'))->whereNotNull('used_at')->with('product:id,product_name')->get()->groupBy('product_id');

        return $items->map(function ($p) use ($estimates, $parts) {
            $p->history_estimates = $estimates->get($p->id, collect());
            $p->history_parts = $parts->get($p->id, collect());

            return $p;
        });
    }

    /** In-house (workshop) engineer repairing this device. */
    public function workshopEngineer()
    {
        return $this->belongsTo(Staff::class, 'workshop_engineer_id');
    }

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

    /** In-house repair estimates for this device, newest first. */
    public function repairEstimates()
    {
        return $this->hasMany(RepairEstimate::class, 'service_request_product_id')->latest('id');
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

    /**
     * Checklist for diagnosing this device. `type` is a device_specific_diagnoses id when the
     * customer app raised the case, but free text ("Desktop", "Router") from the CRM form, so
     * text is matched to the closest device group. Falls back to a general checklist.
     */
    public function diagnosisChecklist(): array
    {
        $type = trim((string) $this->type);
        $active = DeviceSpecificDiagnosis::where('status', 'active');
        $match = ctype_digit($type) ? (clone $active)->find((int) $type) : null;

        if (! $match && $type !== '') {
            $groups = [
                'computers' => ['laptop', 'desktop', 'computer', 'pc', 'notebook', 'tablet', 'mobile', 'phone', 'server', 'monitor', 'all-in-one', 'mac'],
                'printers' => ['printer', 'copier', 'xerox', 'plotter'],
                'scanners' => ['scanner'],
                'biometrics' => ['biometric', 'fingerprint', 'attendance', 'face'],
                'cctv' => ['cctv', 'camera', 'dvr', 'nvr'],
                'network' => ['router', 'switch', 'network', 'wifi', 'wi-fi', 'modem', 'access point', 'firewall'],
            ];
            $needle = strtolower($type);
            foreach ($groups as $deviceType => $words) {
                if (str_contains($needle, rtrim($deviceType, 's')) || collect($words)->contains(fn ($w) => str_contains($needle, $w))) {
                    $match = (clone $active)->where('device_type', $deviceType)->first();
                    break;
                }
            }
        }

        $list = $match?->diagnosis_list;
        $list = is_string($list) ? json_decode($list, true) : $list;

        return is_array($list) && $list
            ? array_values($list)
            : ['General inspection', 'Power check', 'Hardware check', 'Software check', 'Connectivity check'];
    }

    public function remoteSupportDiagnose() {
        return $this->hasOne(RemoteSupportDiagnosis::class, 'service_request_product_id');
    }

    public function productType() {
        return $this->belongsTo(DeviceSpecificDiagnosis::class, 'type');
    }

    /** Device type name: `type` may hold a device_specific_diagnoses id or free text. */
    public function typeLabel(): string
    {
        $type = trim((string) $this->type);
        if ($type !== '' && ctype_digit($type)) {
            return DeviceSpecificDiagnosis::whereKey((int) $type)->value('device_type') ?: $type;
        }

        return $type !== '' ? $type : 'N/A';
    }

    /** Brand name: `brand` may hold a brands.id or free text. */
    public function brandLabel(): string
    {
        $brand = trim((string) $this->brand);
        if ($brand !== '' && ctype_digit($brand)) {
            return \Illuminate\Support\Facades\DB::table('brands')->where('id', (int) $brand)->value('name') ?: $brand;
        }

        return $brand !== '' ? $brand : 'N/A';
    }
}
