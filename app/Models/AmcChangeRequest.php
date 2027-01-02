<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer's request to add a device to, upgrade or extend an AMC. */
class AmcChangeRequest extends Model
{
    public const TYPES = ['add_device' => 'Add device', 'upgrade' => 'Upgrade plan', 'extension' => 'Extend contract'];

    public const STATUSES = ['requested' => 'Requested', 'quoted' => 'Quotation sent', 'applied' => 'Approved & applied', 'declined' => 'Declined by customer', 'rejected' => 'Rejected'];

    protected $fillable = ['request_number', 'customer_id', 'amc_id', 'type', 'amc_plan_id', 'device', 'customer_note', 'status', 'quoted_amount', 'staff_note', 'quoted_by', 'quoted_at', 'decided_at', 'result_amc_id'];

    protected $casts = ['device' => 'array', 'quoted_at' => 'datetime', 'decided_at' => 'datetime', 'quoted_amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(fn (self $r) => $r->request_number ??= 'AMCR-'.now()->format('ymd').'-'.strtoupper(\Illuminate\Support\Str::random(5)));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function amc()
    {
        return $this->belongsTo(Amc::class);
    }

    public function plan()
    {
        return $this->belongsTo(AmcPlan::class, 'amc_plan_id');
    }
}
