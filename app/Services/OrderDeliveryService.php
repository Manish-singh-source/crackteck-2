<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\CashReceived;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderStatusLog;
use App\Notifications\CrmActivityNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivery of e-commerce orders from the web panel: status changes, tracking and COD.
 *
 * Flow: pending → admin_approved → assigned_delivery_man → order_accepted → product_taken → delivered.
 * Assignment and warehouse pickup keep their own forms on the order page; this service handles the
 * other steps, logs every change (also those made from the app) and the cash collected on delivery.
 */
class OrderDeliveryService
{
    public const STAGES = [
        'pending' => 'New',
        'admin_approved' => 'To assign',
        'assigned_delivery_man' => 'Assigned',
        'order_accepted' => 'Accepted',
        'product_taken' => 'Out for delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'returned' => 'Returned',
    ];

    /** Note set by the web action, picked up by the model hook that writes the log row. */
    private static ?string $pendingNote = null;

    /** Status changes the office may make from the web panel, by current status. */
    public function transitions(Order $order): array
    {
        return match ($order->status) {
            'pending' => ['admin_approved' => 'Approve order', 'cancelled' => 'Cancel order'],
            'admin_approved' => ['cancelled' => 'Cancel order'],
            'assigned_delivery_man' => ['order_accepted' => 'Accepted by delivery person', 'admin_approved' => 'Unassign (back to To assign)', 'cancelled' => 'Cancel order'],
            'order_accepted' => ['cancelled' => 'Cancel order'],
            'product_taken' => ['delivered' => 'Delivered (confirmed by office)'],
            default => [],
        };
    }

    public function changeStatus(Order $order, string $status, ?string $note, ?string $expectedDate): void
    {
        $allowed = $this->transitions($order);
        if ($status !== $order->status && ! isset($allowed[$status])) {
            throw ValidationException::withMessages(['status' => 'An order that is '.(self::STAGES[$order->status] ?? $order->status).' cannot be moved to '.(self::STAGES[$status] ?? $status).' from here.']);
        }
        if (in_array($status, ['cancelled', 'delivered', 'admin_approved'], true) && $order->status !== 'pending' && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Add a note: why the order is '.($status === 'delivered' ? 'marked delivered without the customer OTP' : ($status === 'cancelled' ? 'cancelled' : 'unassigned')).'.']);
        }

        DB::transaction(function () use ($order, $status, $note, $expectedDate) {
            $userNote = $note;
            if ($expectedDate) {
                $order->expected_delivery_date = $expectedDate;
            }

            if ($status !== $order->status) {
                $order->status = $status;
                match ($status) {
                    'admin_approved' => $order->confirmed_at ??= now(),
                    'order_accepted' => $order->accepted_at = now(),
                    'delivered' => $order->delivered_at = now(),
                    'cancelled' => $order->cancelled_at = now(),
                    default => null,
                };
                if ($status === 'admin_approved' && $order->assigned_person_id) {
                    // Unassigned: the order goes back to the To assign queue.
                    $order->assigned_person_id = null;
                    $order->assigned_at = null;
                }
            }

            if ($order->isDirty('expected_delivery_date') && $order->expected_delivery_date) {
                $note = trim($note.' (Expected delivery: '.$order->expected_delivery_date->format('d M Y').')');
            }
            self::$pendingNote = $note;
            $order->save();
            self::$pendingNote = null;

            if ($order->wasChanged('status')) {
                if ($status === 'delivered') {
                    $order->orderItems()->update(['item_status' => 'delivered']);
                } elseif ($status === 'cancelled') {
                    $order->orderItems()->whereNotIn('item_status', ['delivered', 'returned'])->update(['item_status' => 'cancelled']);
                }
            } elseif ($order->wasChanged('expected_delivery_date')) {
                OrderStatusLog::create([
                    'order_id' => $order->id, 'from_status' => $order->status, 'to_status' => $order->status,
                    'note' => 'Expected delivery set to '.$order->expected_delivery_date->format('d M Y').($userNote ? ' — '.$userNote : ''),
                    'staff_id' => auth('staff_web')->id(), 'source' => 'web',
                ]);
            }
        });

        if ($order->wasChanged('status') || $order->wasChanged('expected_delivery_date')) {
            $this->notifyCustomer($order);
        }
    }

    /** Called by the Order model hooks for every status change. */
    public static function logChange(Order $order, ?string $from): void
    {
        try {
            $web = auth('staff_web')->id();
            $note = self::$pendingNote;
            if ($from === null) {
                $note ??= 'Order placed';
            } elseif ($order->status === 'assigned_delivery_man' && $order->assigned_person_id) {
                $note ??= 'Assigned to '.(trim(($p = $order->assignedPerson()->first()) ? $p->first_name.' '.$p->last_name : 'staff #'.$order->assigned_person_id));
            }

            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => $from,
                'to_status' => $order->status,
                'note' => $note,
                'staff_id' => $web ?: (request()->is('api/*') ? request()->input('user_id') : null),
                'source' => $web ? 'web' : (request()->is('api/*') ? 'app' : 'system'),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------ COD

    /** The cash-on-delivery payment line of an order, if it has one. */
    public function codPayment(Order $order): ?OrderPayment
    {
        return $order->orderPayments->firstWhere('payment_method', 'cod');
    }

    /** awaiting (not delivered / not collected), collected (cash with staff), settled (cash with accounts). */
    public function codState(Order $order): string
    {
        $entry = $order->cashReceived->sortByDesc('id')->first();
        if ($entry) {
            return $entry->status === CashReceived::STATUS_RECEIVED ? 'settled' : 'collected';
        }

        return 'awaiting';
    }

    /** Record cash the delivery person collected (when it was not entered from the app). */
    public function recordCollection(Order $order, float $amount, int $staffId): CashReceived
    {
        $cod = $this->codPayment($order);
        if (! $cod) {
            throw ValidationException::withMessages(['amount' => 'This order is not cash on delivery.']);
        }
        if ($order->status !== 'delivered') {
            throw ValidationException::withMessages(['amount' => 'Cash is collected on delivery: mark the order delivered first.']);
        }
        if ($order->cashReceived()->exists()) {
            throw ValidationException::withMessages(['amount' => 'The collection for this order is already recorded.']);
        }
        if (round($amount, 2) !== round((float) $cod->amount, 2)) {
            throw ValidationException::withMessages(['amount' => 'The amount must equal the COD due: ₹'.number_format((float) $cod->amount, 2).'.']);
        }

        return DB::transaction(function () use ($order, $amount, $staffId) {
            $entry = CashReceived::create([
                'customer_id' => $order->customer_id,
                'staff_id' => $staffId,
                'order_id' => $order->id,
                'amount' => $amount,
                'status' => CashReceived::STATUS_CUSTOMER_PAID,
            ]);
            // Same as the app: the customer has paid, the cash still has to reach accounts.
            $order->update(['payment_status' => 'completed']);

            return $entry;
        });
    }

    /** Settle every unsettled collection of one staff member at once. */
    public function settleStaff(int $staffId): array
    {
        $entries = CashReceived::where('staff_id', $staffId)->where('status', CashReceived::STATUS_CUSTOMER_PAID)->get();

        DB::transaction(function () use ($entries) {
            foreach ($entries as $entry) {
                $entry->update(['status' => CashReceived::STATUS_RECEIVED]);
                if ($entry->order_id) {
                    // COD money arrives when the customer pays the delivery person, not when the order
                    // was placed: date the payment by the collection so revenue and statements book it then.
                    OrderPayment::where('order_id', $entry->order_id)->where('payment_method', 'cod')
                        ->update(['status' => 'completed', 'processed_at' => $entry->created_at ?? now()]);
                } elseif ($entry->service_request_id) {
                    \App\Models\ServiceRequestPayment::where('service_request_id', $entry->service_request_id)->update(['payment_status' => 'completed']);
                }
            }
        });

        return [$entries->count(), (float) $entries->sum('amount')];
    }

    /** Cash each staff member holds (collected, not yet settled) and has settled. */
    public function cashInHand(): Collection
    {
        return CashReceived::with('staff')
            ->select('staff_id',
                DB::raw("SUM(CASE WHEN status = 'customer_paid' THEN amount ELSE 0 END) as in_hand"),
                DB::raw("SUM(CASE WHEN status = 'customer_paid' THEN 1 ELSE 0 END) as in_hand_count"),
                DB::raw("SUM(CASE WHEN status = 'received' THEN amount ELSE 0 END) as settled"),
                DB::raw('MIN(CASE WHEN status = \'customer_paid\' THEN created_at END) as oldest'))
            ->groupBy('staff_id')
            ->orderByDesc('in_hand')
            ->get();
    }

    private function notifyCustomer(Order $order): void
    {
        try {
            $customer = $order->customer;
            if (! $customer) {
                return;
            }
            $title = 'Order '.$order->order_number.': '.(self::STAGES[$order->status] ?? $order->status);
            $body = match ($order->status) {
                'admin_approved' => 'Your order is confirmed and will be dispatched soon.',
                'order_accepted' => 'A delivery person has picked up your delivery task.',
                'delivered' => 'Your order was delivered. Thank you for shopping with us.',
                'cancelled' => 'Your order was cancelled. Contact us if you have questions.',
                default => 'Your order status was updated.',
            };
            if ($order->expected_delivery_date && ! in_array($order->status, ['delivered', 'cancelled'], true)) {
                $body .= ' Expected delivery: '.$order->expected_delivery_date->format('d M Y').'.';
            }

            $customer->notify(new CrmActivityNotification([
                'title' => $title,
                'message' => $body,
                'category' => 'order',
                'route_name' => 'order_status',
                'url' => null,
                'created_at' => now()->toIso8601String(),
            ]));
            SendFcmNotification::dispatch([], $title, $body, ['type' => 'order_status', 'order_id' => (string) $order->id], [$customer->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
