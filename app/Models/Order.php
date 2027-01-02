<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    const STATUS_PENDING = 'pending';

    const STATUS_ADMIN_APPROVED = 'admin_approved';

    const STATUS_ASSIGNED_DELIVERY_MAN = 'assigned_delivery_man';

    const STATUS_ORDER_ACCEPTED = 'order_accepted';

    const STATUS_PRODUCT_TAKEN = 'product_taken';

    const STATUS_DELIVERED = 'delivered';

    const STATUS_CANCELLED = 'cancelled';

    const STATUS_RETURNED = 'returned';

    const STATUS_OPTIONS = [
        self::STATUS_PENDING,
        self::STATUS_ADMIN_APPROVED,
        self::STATUS_ASSIGNED_DELIVERY_MAN,
        self::STATUS_ORDER_ACCEPTED,
        self::STATUS_PRODUCT_TAKEN,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
        self::STATUS_RETURNED,
    ];

    const STATUS_OPTIONS_EDIT = [
        self::STATUS_PENDING,
        self::STATUS_ADMIN_APPROVED,
    ];

    protected $fillable = [
        'customer_id',
        'order_number',
        'total_items',
        'subtotal',
        'discount_amount',
        'coupon_code',
        'tax_amount',
        'shipping_charges', 'installation_charges',
        'packaging_charges',
        'total_amount',
        'billing_address_id',
        'shipping_address_id',
        'billing_same_as_shipping',
        'order_status',
        'payment_status',
        'delivery_status',
        'status',
        'confirmed_at',
        'assigned_at',
        'accepted_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
        'cancellation_reason',
        'expected_delivery_date',
        'otp',
        'otp_expiry',
        'otp_verified_at',
        // Round 5 delivery proof (rows 135-137)
        'delivery_photos',
        'delivery_signature',
        'received_by_name',
        'delivery_confirmation',
        'customer_notes',
        'admin_notes',
        'source_platform',
        'tracking_number',
        'tracking_url',
        'is_returnable',
        'return_days',
        'return_status',
        'replacement_status',
        'refund_amount',
        'refund_status',
        'is_priority',
        'requires_signature',
        'is_gift',
        'assigned_person_type',
        'assigned_person_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'expected_delivery_date' => 'date',
        'confirmed_at' => 'datetime',
        'assigned_at' => 'datetime',
        'accepted_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'otp_expiry' => 'datetime',
        'otp_verified_at' => 'datetime',
        'delivery_photos' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($order) {
            if (empty($order->order_number)) {
                $order->order_number = self::generateOrderNumber();
            }
        });

        // Delivery tracking: keep a log of every status change, from the web panel or the app.
        static::created(function ($order) {
            \App\Services\OrderDeliveryService::logChange($order, null);
        });
        static::updated(function ($order) {
            if ($order->wasChanged('status')) {
                \App\Services\OrderDeliveryService::logChange($order, $order->getOriginal('status'));
                // Web panel changes notify the customer from OrderDeliveryService; this covers the delivery app.
                $byStaffApp = request()->is('api/*') && (int) request()->input('role_id') !== 4;
                $message = [
                    'order_accepted' => 'A delivery person has accepted your order.',
                    'product_taken' => 'Your order is out for delivery.',
                    'delivered' => 'Your order was delivered. Thank you for shopping with us.',
                ][$order->status] ?? null;
                if ($byStaffApp && $message) {
                    \App\Services\CustomerNotifier::send($order->customer_id, 'Order '.$order->order_number, $message, 'order_status', ['order_id' => $order->id]);
                }
                if ($order->status === self::STATUS_CANCELLED) {
                    \App\Services\OrderStock::cancelled($order, $order->getOriginal('status'));
                }
            }
        });

        static::deleting(fn ($order) => \App\Services\OrderStock::deleting($order));

        // Warranty Master: register warranties for the delivered units.
        static::saved(function ($order) {
            if ($order->status === self::STATUS_DELIVERED && $order->wasChanged('status')) {
                $order->loadMissing('orderItems');
                ProductSerial::whereIn('id', $order->orderItems->flatMap(fn ($i) => $i->serialIds())->all() ?: [0])->whereIn('status', ['sold', 'dispatched'])->get()->each(fn ($s) => $s->update(['status' => 'delivered']));
                app(\App\Services\WarrantyService::class)->createFromOrderSafely($order);
            }
        });
    }

    public static function generateOrderNumber()
    {
        $prefix = 'ORD';
        $date = date('Ymd');
        $random = strtoupper(substr(md5(uniqid()), 0, 6));

        return $prefix . '-' . $date . '-' . $random;
    }

    public function getStatusDisplayNameAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_ADMIN_APPROVED => 'Admin Approved',
            self::STATUS_ASSIGNED_DELIVERY_MAN => 'Assigned to Delivery Man',
            self::STATUS_ORDER_ACCEPTED => 'Order Accepted',
            self::STATUS_PRODUCT_TAKEN => 'Product Taken',
            self::STATUS_DELIVERED => 'Delivered',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_RETURNED => 'Returned',
            default => 'Unknown',
        };
    }

    public function getStatusBadgeColorAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'warning',
            self::STATUS_ADMIN_APPROVED => 'info',
            self::STATUS_ASSIGNED_DELIVERY_MAN => 'primary',
            self::STATUS_ORDER_ACCEPTED => 'primary',
            self::STATUS_PRODUCT_TAKEN => 'primary',
            self::STATUS_DELIVERED => 'success',
            self::STATUS_CANCELLED => 'danger',
            self::STATUS_RETURNED => 'warning',
            default => 'secondary',
        };
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function billingAddress()
    {
        return $this->belongsTo(CustomerAddressDetail::class, 'billing_address_id');
    }

    public function shippingAddress()
    {
        return $this->belongsTo(CustomerAddressDetail::class, 'shipping_address_id');
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function orderPayments()
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** Cash on delivery orders have an invoice from the start, online orders once they are paid; cancelled ones never. */
    public function hasInvoice(): bool
    {
        return $this->status !== self::STATUS_CANCELLED
            && (in_array($this->payment_status, ['completed', 'refunded'], true) || $this->orderPayments()->where('payment_method', 'cod')->exists());
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function returnOrders()
    {
        return $this->hasMany(ReturnOrder::class, 'order_number', 'order_number');
    }

    public function replacementRequests()
    {
        return $this->hasMany(ReplacementRequest::class);
    }

    public function refundBankDetails()
    {
        return $this->hasMany(RefundBankDetail::class);
    }

    public function getPayableAmountPaiseAttribute(): int
    {
        return (int) round(((float) $this->total_amount) * 100);
    }

    public function deliveryMan()
    {
        return $this->belongsTo(Staff::class, 'delivery_man_id');
    }

    public function statusLogs()
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function assignedPerson()
    {
        return $this->belongsTo(Staff::class, 'assigned_person_id');
    }

    public function cashReceived()
    {
        return $this->hasMany(CashReceived::class);
    }

    public function reward()
    {
        return $this->hasOne(Reward::class);
    }

    public function canAssignDeliveryMan(): bool
    {
        return in_array($this->status, [self::STATUS_ADMIN_APPROVED]);
    }

    public function isInDeliveryProcess(): bool
    {
        return in_array($this->status, [
            self::STATUS_ASSIGNED_DELIVERY_MAN,
            self::STATUS_ORDER_ACCEPTED,
            self::STATUS_PRODUCT_TAKEN,
        ]);
    }
}


