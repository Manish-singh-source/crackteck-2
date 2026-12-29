<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerComplaint extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'on_hold' => 'On Hold',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
        'reopened' => 'Reopened',
    ];

    public const STATUS_COLORS = [
        'open' => 'danger', 'in_progress' => 'primary', 'on_hold' => 'secondary',
        'resolved' => 'success', 'closed' => 'dark', 'reopened' => 'warning',
    ];

    public const PRIORITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];

    public const PRIORITY_COLORS = ['low' => 'secondary', 'medium' => 'info', 'high' => 'warning', 'critical' => 'danger'];

    public const CATEGORIES = [
        'product' => 'Product', 'service' => 'Service', 'engineer_behaviour' => 'Engineer Behaviour',
        'billing' => 'Billing', 'delivery' => 'Delivery', 'other' => 'Other',
    ];

    public const SOURCES = [
        'phone' => 'Phone', 'email' => 'Email', 'walk_in' => 'Walk-in', 'app' => 'Mobile App',
        'website' => 'Website', 'feedback' => 'Customer Feedback', 'other' => 'Other',
    ];

    /** Statuses that still need work. */
    public const OPEN_STATUSES = ['open', 'in_progress', 'on_hold', 'reopened'];

    protected $fillable = [
        'complaint_no', 'customer_id', 'service_request_id', 'feedback_id', 'subject', 'description',
        'category', 'priority', 'status', 'source', 'assigned_to', 'resolution_details',
        'resolved_at', 'resolved_by', 'closed_at', 'created_by',
        'escalation_level', 'escalated_to', 'escalated_at', 'escalation_reason',
    ];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'closed_at' => 'datetime', 'escalated_at' => 'datetime', 'escalation_level' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $complaint) {
            $complaint->complaint_no ??= static::nextNumber();
        });
    }

    /** CMP-202612-0001 style number, sequential per month. */
    public static function nextNumber(): string
    {
        $prefix = 'CMP-'.now()->format('Ym').'-';
        $last = static::withTrashed()->where('complaint_no', 'like', $prefix.'%')->orderByDesc('complaint_no')->value('complaint_no');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function feedback(): BelongsTo
    {
        return $this->belongsTo(Feedback::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'resolved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    public function escalatedTo(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'escalated_to');
    }

    public const ESCALATION_LEVELS = [1 => 'Level 1 · Supervisor', 2 => 'Level 2 · Manager', 3 => 'Level 3 · Management'];

    /** Hours allowed to resolve this complaint at its priority. */
    public function resolutionHours(): int
    {
        return (int) (config('service_sla.complaint_resolution_hours')[$this->priority] ?? 48);
    }

    /** When the complaint is due before it escalates: counted from the last escalation or reopening, if any. */
    public function escalationDueAt(): \Illuminate\Support\Carbon
    {
        $reopened = $this->updates->where('to_status', 'reopened')->max('created_at');

        return collect([$this->created_at, $this->escalated_at, $reopened])->filter()->max()->copy()->addHours($this->resolutionHours());
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->escalationDueAt()->isPast();
    }

    /** Statuses that can be chosen now: finished complaints are reopened, unfinished ones are not. */
    public function nextStatuses(): array
    {
        $allowed = match ($this->status) {
            'resolved' => ['resolved', 'closed', 'reopened'],
            'closed' => ['closed', 'reopened'],
            'reopened' => ['reopened', 'in_progress', 'on_hold', 'resolved', 'closed'],
            default => ['open', 'in_progress', 'on_hold', 'resolved', 'closed'],
        };

        return array_intersect_key(self::STATUSES, array_flip($allowed));
    }

    /** Active staff who may open complaints, so can handle one. */
    public static function handlers(): \Illuminate\Support\Collection
    {
        return Staff::with(['roles.permissions', 'permissions'])->where('status', 'active')->orderBy('first_name')->get()
            ->filter(fn (Staff $s) => \App\Support\PanelPermission::allows($s, 'Complaints View'))->values();
    }

    public function updates(): HasMany
    {
        return $this->hasMany(CustomerComplaintUpdate::class)->latest()->latest('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}
