<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Support\PanelPermission;

/**
 * Bell + push notification to the active staff who may open a given page.
 */
class StaffAlert
{
    /**
     * @param  string  $routeName  page the alert links to; only staff allowed to open it are told
     * @param  array<int,int>|null  $staffIds  limit to these people (still permission-checked)
     */
    public static function send(string $title, string $message, string $category, string $routeName, array $routeParams = [], ?array $staffIds = null, bool $push = true): int
    {
        try {
            $permission = PanelPermission::forRoute($routeName);
            $staff = Staff::query()
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted', 'pending']))
                ->when($staffIds !== null, fn ($q) => $q->whereIn('id', $staffIds ?: [0]))
                ->get()
                ->filter(fn (Staff $s) => PanelPermission::allows($s, $permission));

            if ($staff->isEmpty()) {
                return 0;
            }
            $url = route($routeName, $routeParams);
            $payload = [
                'title' => $title,
                'message' => $message,
                'category' => $category,
                'route_name' => $routeName,
                'url' => $url,
                'created_at' => now()->toIso8601String(),
            ];
            $staff->each(fn (Staff $s) => $s->notify(new CrmActivityNotification($payload)));
            if ($push) {
                SendFcmNotification::dispatch($staff->pluck('id')->values()->all(), $title, $message, ['category' => $category, 'url' => $url], []);
            }

            return $staff->count();
        } catch (\Throwable $e) {
            report($e); // an alert must never break the action that raised it

            return 0;
        }
    }
}
