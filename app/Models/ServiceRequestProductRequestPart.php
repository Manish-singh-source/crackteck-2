<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceRequestProductRequestPart extends Model
{
    //
    use SoftDeletes;

    protected $table = 'service_request_product_request_parts';

    protected $fillable = [
        'request_id',
        'product_id',
        'engineer_id',
        'part_id',
        'requested_quantity',
        'used_quantity',
        'reason',
        'request_type',

        'assigned_person_type',
        'assigned_person_id',

        'status',

        'otp',
        'otp_expiry',

        'admin_approved_at',
        'admin_rejected_at',
        'assigned_at',
        'assigned_approved_at',
        'assigned_rejected_at',
        'warehouse_approved_at',
        'warehouse_rejected_at',
        'customer_approved_at',
        'customer_rejected_at',
        'picked_at',
        'in_transit_at',
        'delivered_at',
        'used_at',
        'cancelled_at',

        // quotation / approval / payment / issuance
        'unit_price',
        'tax_percent',
        'quoted_amount',
        'quote_note',
        'quote_sent_at',
        'customer_decision_via',
        'customer_decision_note',
        'payment_status',
        'payment_mode',
        'payment_reference',
        'paid_amount',
        'paid_at',
        'payment_confirmed_by',
        'issued_serials',
        'issued_at',
        'issued_by',
        // Round 5: rows 90, 91, 130
        'justification',
        'request_photos',
        'warehouse_id',
        'required_date',
        'rejection_reason',
    ];

    /** Serial numbers being recorded as used by the current save. Not stored on this table. */
    public array $usedSerialCodes = [];

    /** Set by screens where a person can pick the serial numbers, so they are never guessed. */
    public bool $serialChoiceRequired = false;

    /** Usage recorded on the case (web panel or engineer app) comes off the engineer's stock. */
    protected static function booted(): void
    {
        static::updated(function (self $part) {
            $delta = (int) $part->used_quantity - (int) $part->getOriginal('used_quantity');
            if ($part->wasChanged('used_quantity') && $delta > 0) {
                app(\App\Services\Warehouse\EngineerStockService::class)->consumeForPart($part, $delta, $part->usedSerialCodes, $part->serialChoiceRequired);
                $part->usedSerialCodes = [];
            }
        });
    }

    protected $casts = [
        'requested_quantity' => 'integer',
        'used_quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'tax_percent' => 'decimal:2',
        'quoted_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'quote_sent_at' => 'datetime',
        'paid_at' => 'datetime',
        'request_photos' => 'array',
        'required_date' => 'date',
        'issued_at' => 'datetime',
        'issued_serials' => 'array',
        'customer_approved_at' => 'datetime',
        'customer_rejected_at' => 'datetime',
    ];

    public const PAYMENT_MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque'];

    /** True while the customer can approve or reject it. */
    public function awaitingCustomer(): bool
    {
        if (in_array($this->status, ['admin_approved', 'warehouse_approved'], true)) {
            return true;
        }

        // A quotation can be sent while the request is still pending review.
        return $this->status === 'pending' && $this->quote_sent_at !== null;
    }

    /** Parts taken from warehouse stock (not ones the engineer already holds) are issued with stock deduction. */
    /**
     * A part quoted to the customer on its own (quote -> approval -> payment) is billed
     * and paid through that quote, so it must not be charged again on the case invoice.
     */
    public function isBilledSeparately(): bool
    {
        return (float) $this->quoted_amount > 0;
    }

    public function needsIssuance(): bool
    {
        return $this->request_type !== 'stock_in_hand';
    }

    public function issuedBy()
    {
        return $this->belongsTo(Staff::class, 'issued_by');
    }

    public function paymentConfirmedBy()
    {
        return $this->belongsTo(Staff::class, 'payment_confirmed_by');
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    public function serviceRequestProduct()
    {
        return $this->belongsTo(ServiceRequestProduct::class, 'product_id');
    }

    public function engineer()
    {
        return $this->belongsTo(Staff::class, 'engineer_id');
    }

    public function assignedEngineer()
    {
        return $this->belongsTo(Staff::class, 'assigned_person_id');
    }

    public function requestedPart()
    {
        return $this->belongsTo(ProductSerial::class, 'part_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'part_id');
    }
}
