<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Customer;
use App\Notifications\CrmActivityNotification;

/** In-app (bell list) and push notification to a customer. */
class CustomerNotifier
{
    /** @param  array<string,int|string>  $data  extra keys the app uses to open the right screen */
    public static function send(Customer|int|null $customer, string $title, string $message, string $category, array $data = []): void
    {
        try {
            $customer = is_int($customer) ? Customer::find($customer) : $customer;
            if (! $customer) {
                return;
            }
            $customer->notify(new CrmActivityNotification($data + [
                'title' => $title,
                'message' => $message,
                'category' => $category,
                'type' => $category,
                'route_name' => $category,
                'url' => null,
                'created_at' => now()->toIso8601String(),
            ]));
            // FCM data values must be strings.
            SendFcmNotification::dispatch([], $title, $message, array_map('strval', $data + ['type' => $category]), [$customer->id]);
        } catch (\Throwable $e) {
            report($e); // a notification must never break the action that raised it
        }
    }
}
