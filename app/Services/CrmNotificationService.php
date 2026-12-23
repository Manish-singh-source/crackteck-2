<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Customer;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CrmNotificationService
{
    /**
     * Publishes one CRM action to the in-app database inbox and every registered
     * staff app/browser token. The event is intentionally generic so every CRM
     * sidebar module gets consistent notifications without duplicated controller code.
     */
    public function publish(string $routeName, ?Model $actor = null, ?string $url = null): void
    {
        $label = $this->labelFor($routeName);
        $actorName = trim(($actor?->first_name ?? '').' '.($actor?->last_name ?? ''))
            ?: ($actor?->name ?? 'A CRM user');
        $staffRecipients = Staff::query()
            ->where(function ($query) {
                $query->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']);
            })
            ->get();

        $customerRecipients = $actor instanceof Customer ? collect([$actor]) : collect();

        if ($staffRecipients->isEmpty() && $customerRecipients->isEmpty()) {
            return;
        }

        $payload = [
            'title' => $label,
            'message' => $actorName.' '.$this->verbFor($routeName).' '.$label.'.',
            'category' => 'crm',
            'route_name' => $routeName,
            'url' => $url,
            'actor_id' => $actor?->getKey(),
            'created_at' => now()->toIso8601String(),
        ];

        $staffRecipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification($payload)));
        $customerRecipients->each(fn (Customer $customer) => $customer->notify(new CrmActivityNotification($payload)));

        SendFcmNotification::dispatch(
            $staffRecipients->pluck('id')->all(),
            $payload['title'],
            $payload['message'],
            ['category' => 'crm', 'url' => $url ?? '', 'route_name' => $routeName],
            $customerRecipients->pluck('id')->all(),
        );
    }

    private function labelFor(string $routeName): string
    {
        // Unnamed mobile API routes arrive as api.<controller>.<method>: describe the method, not the
        // class ("Quick Service Request" instead of "All Services Controller Submit Quick Service Request").
        if ($api = $this->apiAction($routeName)) {
            return $api[1];
        }

        $module = Str::of($routeName)
            ->replaceMatches('/\.(store|update|delete|bulk-delete|destroy|status|approve|assign|mark-received)$/', '')
            ->replace(['-', '_', '.'], ' ')
            ->replace('api ', '')
            ->trim();

        return $module->isNotEmpty() ? Str::headline((string) $module) : 'CRM record';
    }

    private function verbFor(string $routeName): string
    {
        if ($api = $this->apiAction($routeName)) {
            return $api[0];
        }

        $action = Str::afterLast($routeName, '.');

        if (in_array($action, ['delete', 'destroy', 'remove', 'bulk-delete', 'bulk-destroy'], true)) {
            return 'deleted';
        }

        if (in_array($action, ['store', 'create', 'submit', 'add', 'buy_product', 'request_product'], true)) {
            return 'created';
        }

        return 'updated';
    }

    /**
     * For api.<controller>.<method> names: [verb, subject], e.g.
     * submit_quick_service_request -> ["submitted", "Quick Service Request"].
     *
     * @return array{0: string, 1: string}|null
     */
    private function apiAction(string $routeName): ?array
    {
        $context = null;
        if (preg_match('/^api\.[a-z0-9_]+_controller\.([a-z0-9_]+)$/', $routeName, $m)) {
            $action = $m[1];
        } elseif (preg_match('/^([a-z0-9_.-]+)\.([a-z0-9]+(?:[-_][a-z0-9]+|[A-Z][a-z0-9]*)+)$/', $routeName, $m)) {
            // Web routes like service-request.record-part-usage or assigned-jobs.startDiagnose:
            // "recorded Part Usage on Service Request", "started Diagnose on Assigned Jobs".
            $context = Str::headline(str_replace('.', ' ', $m[1]));
            $action = Str::snake(str_replace('-', '_', $m[2]));
        } else {
            return null;
        }

        $verbs = [
            'submit' => 'submitted', 'create' => 'created', 'store' => 'created', 'add' => 'added', 'give' => 'gave',
            'make' => 'made', 'request' => 'requested', 'book' => 'booked', 'buy' => 'bought',
            'update' => 'updated', 'edit' => 'updated', 'change' => 'changed', 'upload' => 'uploaded',
            'delete' => 'deleted', 'remove' => 'removed', 'destroy' => 'deleted',
            'approve' => 'approved', 'accept' => 'accepted', 'reject' => 'rejected', 'cancel' => 'cancelled',
            'verify' => 'verified', 'send' => 'sent', 'start' => 'started', 'complete' => 'completed',
            'assign' => 'assigned', 'pay' => 'paid', 'reschedule' => 'rescheduled', 'mark' => 'marked',
            'record' => 'recorded', 'save' => 'saved', 'close' => 'closed', 'transfer' => 'transferred',
            'resolve' => 'resolved', 'convert' => 'converted', 'release' => 'released',
        ];

        $words = explode('_', $action);
        if (isset($verbs[$words[0]]) && count($words) > 1) {
            $subject = Str::headline(implode(' ', array_slice($words, 1)));

            return [$verbs[$words[0]], $context ? "{$subject} on {$context}" : $subject];
        }

        // Web route whose action doesn't start with a verb: keep the older generic wording.
        return $context ? null : ['updated', Str::headline($action)];
    }
}
