<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Estimate for repairing one picked-up device in-house, and the repair that follows it.
 */
class RepairEstimate extends Model
{
    use LogsActivity;

    protected $fillable = [
        'estimate_number',
        'service_request_id',
        'service_request_product_id',
        'pickup_id',
        'items',
        'parts_total',
        'labour_total',
        'tax_percent',
        'tax_amount',
        'grand_total',
        'notes',
        'valid_until',
        'status',
        'sent_at',
        'responded_at',
        'responded_via',
        'responded_by_staff_id',
        'response_note',
        'repair_status',
        'repair_started_at',
        'repair_completed_at',
        'repair_completed_by',
        'repair_notes',
        'parts_deducted_at',
        'qc_status',
        'qc_checklist',
        'qc_notes',
        'qc_by',
        'qc_at',
        'qc_failed_count',
        'qc_history',
        'created_by',
    ];

    /** Testing / quality checks done on a repaired device before it goes back to the customer. */
    public const QC_CHECKS = [
        'powers_on' => 'Device powers on and boots normally',
        'fault_fixed' => 'Reported fault no longer occurs',
        'stress_test' => 'Load / stress test passed (no overheating, no restarts)',
        'ports_io' => 'Ports, display, keys and I/O work',
        'physical' => 'No physical damage, screws and covers refitted',
        'cleaned' => 'Device cleaned, customer data intact',
    ];

    protected $casts = [
        'items' => 'array',
        'valid_until' => 'date',
        'sent_at' => 'datetime',
        'responded_at' => 'datetime',
        'repair_started_at' => 'datetime',
        'repair_completed_at' => 'datetime',
        'parts_deducted_at' => 'datetime',
        'qc_checklist' => 'array',
        'qc_history' => 'array',
        'qc_at' => 'datetime',
        'parts_total' => 'decimal:2',
        'labour_total' => 'decimal:2',
        'tax_percent' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    public const STATUS_LABELS = [
        'draft' => ['Draft', 'secondary'],
        'sent' => ['Awaiting Customer Approval', 'warning'],
        'approved' => ['Approved by Customer', 'success'],
        'rejected' => ['Rejected by Customer', 'danger'],
        'cancelled' => ['Cancelled', 'dark'],
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['estimate_number', 'status', 'grand_total', 'responded_via', 'response_note', 'repair_status', 'repair_notes'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "Repair estimate {$eventName}");
    }

    public static function nextNumber(): string
    {
        $next = (int) (self::max('id') ?? 0) + 1;

        return 'RE-'.now()->format('Ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function product()
    {
        return $this->belongsTo(ServiceRequestProduct::class, 'service_request_product_id');
    }

    public function pickup()
    {
        return $this->belongsTo(ServiceRequestProductPickup::class, 'pickup_id');
    }

    public function creator()
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    public function respondedBy()
    {
        return $this->belongsTo(Staff::class, 'responded_by_staff_id');
    }

    public function completedBy()
    {
        return $this->belongsTo(Staff::class, 'repair_completed_by');
    }

    public function qcBy()
    {
        return $this->belongsTo(Staff::class, 'qc_by');
    }

    /**
     * Every quality check attempt, oldest first. Repairs checked before attempts were
     * kept have only their latest result.
     */
    public function qcAttempts(): array
    {
        if ($this->qc_history) {
            return $this->qc_history;
        }

        return $this->qc_at ? [[
            // A rework keeps the failed attempt's notes until it is checked again.
            'result' => $this->qc_status === 'pending' ? 'failed' : $this->qc_status,
            'checklist' => $this->qc_checklist,
            'notes' => $this->qc_notes,
            'by' => $this->qc_by,
            'at' => $this->qc_at->toDateTimeString(),
        ]] : [];
    }

    public function partLines(): array
    {
        return array_values(array_filter($this->items ?? [], fn ($item) => ($item['type'] ?? null) === 'part'));
    }

    /** True while the customer can still answer it. */
    public function awaitingCustomer(): bool
    {
        return $this->status === 'sent';
    }

    /** API-friendly shape for the customer app. */
    public function toCustomerArray(): array
    {
        return [
            'id' => $this->id,
            'estimate_number' => $this->estimate_number,
            'service_request_id' => $this->service_request_id,
            'request_id' => $this->serviceRequest?->request_id,
            'device' => [
                'id' => $this->service_request_product_id,
                'name' => $this->product?->name,
                'model_no' => $this->product?->model_no,
                'brand' => $this->product?->brand,
            ],
            'items' => collect($this->items ?? [])->map(fn ($item) => [
                'type' => $item['type'],
                'description' => $item['description'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
                'amount' => (float) $item['amount'],
            ])->values(),
            'parts_total' => (float) $this->parts_total,
            'labour_total' => (float) $this->labour_total,
            'tax_percent' => (float) $this->tax_percent,
            'tax_amount' => (float) $this->tax_amount,
            'grand_total' => (float) $this->grand_total,
            'notes' => $this->notes,
            'valid_until' => $this->valid_until?->toDateString(),
            'status' => $this->status,
            'status_label' => self::STATUS_LABELS[$this->status][0] ?? $this->status,
            'can_respond' => $this->awaitingCustomer(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'response_note' => $this->response_note,
            'repair_status' => $this->repair_status,
            'repair_completed_at' => $this->repair_completed_at?->toIso8601String(),
            'repair_notes' => $this->repair_completed_at ? $this->repair_notes : null,
        ];
    }
}
