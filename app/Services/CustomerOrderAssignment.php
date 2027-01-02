<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Staff;

/**
 * Confirms a Customer App order and gives it to a delivery person on its own: an engineer when the
 * order needs installation, else a delivery man. The office can still change the person on the delivery board.
 */
class CustomerOrderAssignment
{
    /** Stages in which an order still counts as work in hand. */
    private const OPEN = ['assigned_delivery_man', 'order_accepted', 'product_taken'];

    public function confirm(Order $order): void
    {
        $order->refresh();
        if (! config('customer_app.auto_assign') || $order->source_platform !== 'mobile_app' || $order->status !== 'pending') {
            return;
        }

        try {
            $order->status = 'admin_approved';
            $order->confirmed_at = now();
            $order->expected_delivery_date ??= now()->addDays((int) config('customer_app.delivery_days'))->toDateString();
            $order->save();

            $person = $this->pick($order->orderItems()->where('installation', 'yes')->exists());
            if ($person) {
                app(OrderDeliveryService::class)->assign($order, $person->id, 'Assigned automatically');
            } else {
                StaffAlert::send('Order waiting for a delivery person', "Order {$order->order_number} has nobody to be assigned to.", 'delivery', 'delivery.order', ['stage' => 'admin_approved']);
            }

            CustomerNotifier::send($order->customer_id, 'Order '.$order->order_number, 'Your order is confirmed. Expected delivery: '.$order->expected_delivery_date->format('d M Y').'.', 'order_status', ['order_id' => $order->id]);
        } catch (\Throwable $e) {
            report($e); // the order is placed either way; the office assigns it by hand
        }
    }

    /** The active person with the fewest open orders. */
    private function pick(bool $installation): ?Staff
    {
        foreach ($installation ? ['engineer'] : ['delivery_man', 'engineer'] as $role) {
            $staff = Staff::where('staff_role', $role)->where('status', 'active')->orderBy('id')->get();
            if ($staff->isNotEmpty()) {
                $open = Order::whereIn('status', self::OPEN)->whereIn('assigned_person_id', $staff->pluck('id'))
                    ->selectRaw('assigned_person_id, count(*) as total')->groupBy('assigned_person_id')->pluck('total', 'assigned_person_id');

                return $staff->sortBy(fn ($s) => $open[$s->id] ?? 0)->first();
            }
        }

        return null;
    }
}
