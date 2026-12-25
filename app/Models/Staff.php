<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\CausesActivity;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Tymon\JWTAuth\Contracts\JWTSubject;

class Staff extends Authenticatable implements JWTSubject
{
    use AuthenticationLoggable, HasFactory, HasRoles, Notifiable, LogsActivity, CausesActivity;

    /**
     * Web-panel access roles (Spatie) share the "web" guard with the Roles / Permission screens.
     * This is separate from `staff_role`, which is the job type (engineer, delivery_man, ...).
     */
    protected $guard_name = 'web';

    /** Staff with one of these statuses may not use the panel or the staff app. */
    public const NO_ACCESS_STATUSES = ['inactive', 'resigned', 'terminated', 'blocked', 'suspended'];

    public const NO_ACCESS_MESSAGE = 'Your staff account is not active. Please contact the administrator.';

    public function canSignIn(): bool
    {
        return ! in_array($this->status, self::NO_ACCESS_STATUSES, true);
    }

    protected $fillable = [
        'staff_code',
        'staff_role',
        'commission_percent',
        'first_name',
        'last_name',
        'phone',
        'email',
        'dob',
        'gender',
        'marital_status',
        'employment_type',
        'joining_date',
        'assigned_area',
        'otp',
        'otp_expiry',
        'status',
        'deleted_at',
        'created_at',
        'updated_at',
        'kyc_status',
        'email_verified_at',
        'password',
        'remember_token',
        'provider',
        'provider_id',
        'avatar',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'staff_code',
                'staff_role',
                'first_name',
                'last_name',
                'phone',
                'email',
                'dob',
                'gender',
                'marital_status',
                'employment_type',
                'joining_date',
                'assigned_area',
                'status',
                'kyc_status',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "User {$eventName}");
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    // Get Role
    public function role()
    {
        return $this->belongsTo(Role::class, 'staff_role');
    }

    public function address()
    {
        return $this->hasOne(StaffAddress::class);
    }

    public function bankDetails()
    {
        return $this->hasOne(StaffBankDetail::class);
    }

    public function workSkills()
    {
        return $this->hasOne(StaffWorkSkill::class);
    }

    public function aadharDetails()
    {
        return $this->hasOne(StaffAadharDetail::class);
    }

    public function panDetails()
    {
        return $this->hasOne(StaffPanCardDetail::class);
    }

    public function vehicleDetails()
    {
        return $this->hasOne(StaffVehicleDetail::class);
    }

    public function policeVerification()
    {
        return $this->hasOne(StaffPoliceVerification::class);
    }

    public function devices()
    {
        return $this->hasMany(DeviceTokens::class, 'user_id')->whereIn('role_id', [1, 2, 3]);
    }
}
