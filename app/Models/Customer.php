<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class Customer extends Authenticatable implements JWTSubject
{
    //
    use Notifiable;

    protected $fillable = [
        'customer_code',
        'credit_days',
        'credit_limit',
        'first_name',
        'last_name',
        'phone',
        'email',    
        'dob',
        'gender',
        'customer_type',
        'source_type',
        'password',
        'status',
        'created_by',
        'is_lead',
        'provider',
        'provider_id',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /**
     * Next free number after the highest CUST<number> code. Codes such as CUST-TGA98Z
     * (customers made from leads) have no number and must not restart the count.
     */
    public static function nextCustomerCode(int $digits = 4): string
    {
        $lastNumber = (int) static::where('customer_code', 'REGEXP', '^CUST[0-9]+$')
            ->selectRaw('MAX(CAST(SUBSTRING(customer_code, 5) AS UNSIGNED)) as last_number')
            ->value('last_number');

        return 'CUST' . str_pad($lastNumber + 1, $digits, '0', STR_PAD_LEFT);
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function branches()
    {
        return $this->hasMany(CustomerAddressDetail::class);
    }

    public function aadharDetails()
    {
        return $this->hasOne(CustomerAadharDetail::class);
    }

    public function panCardDetails()
    {
        return $this->hasOne(CustomerPanCardDetail::class);
    }

    public function companyDetails()
    {
        return $this->hasOne(CustomerCompanyDetail::class);
    }

    // addressDetails
    public function addressDetails()
    {
        return $this->hasMany(CustomerAddressDetail::class);
    }

    // primary address only
    public function primaryAddress()
    {
        return $this->hasOne(CustomerAddressDetail::class)->where('is_primary', 'yes');
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function serviceRequests()
    {
        return $this->hasMany(ServiceRequest::class);
    }

    public function amcs()
    {
        return $this->hasMany(Amc::class);
    }

    public function callLogs()
    {
        return $this->hasMany(CallLog::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function devices()
    {
        return $this->hasMany(DeviceTokens::class, 'user_id');
    }
}
