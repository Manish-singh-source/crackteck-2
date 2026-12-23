<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Product;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;

/**
 * Sends the low / out-of-stock alert to active staff (in-app bell + app push).
 */
class StockAlertService
{
    public static function notify(Product $product, int $quantity): void
    {
        try {
            $out = $quantity <= 0;
            $title = $out ? 'Out of stock' : 'Low stock alert';
            $message = "{$product->product_name}".($product->sku ? " ({$product->sku})" : '')
                .($out ? ' is out of stock.' : " is down to {$quantity} unit(s) (alert level ".Product::LOW_STOCK_THRESHOLD.').');

            $payload = [
                'title' => $title,
                'message' => $message,
                'category' => 'stock',
                'route_name' => 'warehouse.low-stock.index',
                'url' => route('warehouse.low-stock.index'),
                'created_at' => now()->toIso8601String(),
            ];

            $staff = Staff::query()
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']))
                ->get();

            if ($staff->isEmpty()) {
                return;
            }

            $staff->each(fn (Staff $member) => $member->notify(new CrmActivityNotification($payload)));
            SendFcmNotification::dispatch($staff->pluck('id')->all(), $title, $message, ['category' => 'stock', 'url' => $payload['url']], []);
        } catch (\Throwable $e) {
            report($e); // an alert must never block the stock movement itself
        }
    }
}
