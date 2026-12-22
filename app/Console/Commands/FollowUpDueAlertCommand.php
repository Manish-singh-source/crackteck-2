<?php

namespace App\Console\Commands;

use App\Jobs\SendFcmNotification;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Services\FollowUpAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class FollowUpDueAlertCommand extends Command
{
    protected $signature = 'followup:due-alert';

    protected $description = 'Alert the assigned sales person and CRM office staff about follow-ups due today or overdue.';

    public function handle(FollowUpAlertService $service): int
    {
        // Each follow-up gets at most one "due today" alert and one "overdue" alert.
        $items = $service->items([], null)->filter(fn ($f) => $f->alert === 'overdue'
            ? $f->overdue_alerted_at === null
            : $f->due_alerted_at === null);

        if ($items->isEmpty()) {
            $this->info('No new due or overdue follow-ups.');

            return self::SUCCESS;
        }

        // CRM office/admin staff (everyone except field roles), same as service case alerts.
        $officeStaff = Staff::query()
            ->whereNotIn('staff_role', config('service_sla.alert_excluded_roles', []))
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'blocked', 'suspended', 'terminated', 'resigned']))
            ->get();
        $assigned = Staff::whereIn('id', $items->pluck('staff_id')->filter()->unique())->get()->keyBy('id');

        foreach ($items as $f) {
            $overdue = $f->alert === 'overdue';
            $when = $f->has_time ? $f->due_at->format('d M Y, h:i A') : $f->due_at->format('d M Y');
            $type = ucfirst((string) $f->followup_type);
            $lead = $f->lead_number ? "lead {$f->lead_number}" : "lead #{$f->lead_id}";

            $title = $overdue ? 'Follow-up Overdue' : 'Follow-up Due Today';
            $message = $overdue
                ? "{$type} follow-up with {$f->customer_name} ({$lead}) was due {$when} and is overdue by {$f->overdue_label}. Assigned to {$f->staff_name}."
                : "{$type} follow-up with {$f->customer_name} ({$lead}) is due ".($f->has_time ? 'at '.$f->due_at->format('h:i A') : 'today').". Assigned to {$f->staff_name}.";
            $url = Route::has('follow-up.view-page') ? route('follow-up.view-page', $f->id) : null;

            /** @var Collection $recipients */
            $recipients = $officeStaff->concat(array_filter([$assigned[$f->staff_id] ?? null]))->unique('id');

            $payload = [
                'title' => $title,
                'message' => $message,
                'category' => $overdue ? 'followup_overdue' : 'followup_due',
                'route_name' => 'follow-up.alert',
                'url' => $url,
                'follow_up_id' => $f->id,
                'created_at' => now()->toIso8601String(),
            ];

            $recipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification($payload)));

            if ($recipients->isNotEmpty()) {
                SendFcmNotification::dispatch(
                    $recipients->pluck('id')->all(),
                    $title,
                    $message,
                    ['category' => $payload['category'], 'url' => $url ?? '', 'follow_up_id' => (string) $f->id],
                );
            }

            // An overdue alert also counts as the "due" alert, so a late first run doesn't send both.
            DB::table('follow_ups')->where('id', $f->id)->update($overdue
                ? ['overdue_alerted_at' => now(), 'due_alerted_at' => DB::raw('COALESCE(due_alerted_at, NOW())')]
                : ['due_alerted_at' => now()]);

            $this->line($message);
        }

        $this->info("Sent {$items->count()} follow-up alert(s).");

        return self::SUCCESS;
    }
}
