<?php

namespace App\Console\Commands;

use App\Jobs\SendFcmNotification;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Services\ServiceCaseSlaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class ServiceOverdueAlertCommand extends Command
{
    protected $signature = 'service:overdue-alert';

    protected $description = 'Alert CRM staff about service cases that have exceeded their expected timeline.';

    public function handle(ServiceCaseSlaService $sla): int
    {
        // Only cases not alerted yet, so each overdue case triggers one alert.
        $cases = $sla->overdueCases([], null)->whereNull('overdue_alerted_at');

        if ($cases->isEmpty()) {
            $this->info('No new overdue service cases.');

            return self::SUCCESS;
        }

        $recipients = Staff::query()
            ->whereNotIn('staff_role', config('service_sla.alert_excluded_roles', []))
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'blocked', 'suspended', 'terminated', 'resigned']))
            ->get();

        foreach ($cases as $case) {
            $type = ucwords(str_replace('_', ' ', (string) $case->service_type));
            $title = 'Overdue Service Case';
            $message = "Case #{$case->request_id} ({$type}) for {$case->customer_name} is overdue by {$case->overdue_label}. "
                ."Expected within {$case->sla_hours}h, status: ".str_replace('_', ' ', (string) $case->status).'.';
            // Open the case itself, not just the list
            $url = $case->service_type === 'amc'
                ? route('service-request.view-amc-service-request', $case->id)
                : route('service-request.view-quick-service-request', $case->id);

            $payload = [
                'title' => $title,
                'message' => $message,
                'category' => 'service_overdue',
                'route_name' => 'service-request.overdue',
                'url' => $url,
                'service_request_id' => $case->id,
                'created_at' => now()->toIso8601String(),
            ];

            $recipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification($payload)));

            if ($recipients->isNotEmpty()) {
                SendFcmNotification::dispatch(
                    $recipients->pluck('id')->all(),
                    $title,
                    $message,
                    ['category' => 'service_overdue', 'url' => $url ?? '', 'service_request_id' => (string) $case->id],
                );
            }

            DB::table('service_requests')->where('id', $case->id)->update(['overdue_alerted_at' => now()]);
            $this->line($message);
        }

        $this->info("Alerted {$recipients->count()} staff about {$cases->count()} overdue case(s).");

        return self::SUCCESS;
    }
}
