<?php

namespace App\Console\Commands;

use App\Jobs\SendFcmNotification;
use App\Mail\CrmPeriodReportMail;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use App\Services\CrmPeriodReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class CrmPeriodReportCommand extends Command
{
    protected $signature = 'crm:report {period : daily, weekly or monthly} {--date= : Any date inside the period (default: the period that just ended)} {--force : Send even if this period is disabled in config}';

    protected $description = 'Generate the daily / weekly / monthly CRM report and send it to CRM office staff (bell, app and email).';

    public function handle(CrmPeriodReportService $reports): int
    {
        $period = $this->argument('period');
        if (! in_array($period, CrmPeriodReportService::PERIODS, true)) {
            $this->error('Period must be daily, weekly or monthly.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! config("crm_reports.enabled.{$period}", true)) {
            $this->info("The {$period} report is disabled.");

            return self::SUCCESS;
        }

        // Default: the period that just ended.
        $date = $this->option('date') ?: match ($period) {
            'weekly' => now()->subWeek()->toDateString(),
            'monthly' => now()->subMonthNoOverflow()->toDateString(),
            default => now()->subDay()->toDateString(),
        };

        $report = $reports->build($period, $date);
        $url = Route::has('crm.dashboard.report')
            ? route('crm.dashboard.report', ['period' => $period, 'date' => $report['date'], 'format' => 'pdf'])
            : null;

        $recipients = Staff::query()
            ->whereNotIn('staff_role', config('service_sla.alert_excluded_roles', []))
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'blocked', 'suspended', 'terminated', 'resigned']))
            ->get();

        $highlights = collect($report['activity'])->take(4)->map(fn ($r) => "{$r['label']}: ".number_format($r['current'], is_float($r['current']) ? 2 : 0))->implode(', ');
        $message = "{$report['title']} is ready. {$highlights}.";

        $payload = [
            'title' => ucfirst($period).' CRM Report',
            'message' => $message,
            'category' => 'crm_report',
            'route_name' => 'crm.dashboard.report',
            'url' => $url,
            'created_at' => now()->toIso8601String(),
        ];
        $recipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification($payload)));

        if ($recipients->isNotEmpty()) {
            SendFcmNotification::dispatch($recipients->pluck('id')->all(), $payload['title'], $message, ['category' => 'crm_report', 'url' => $url ?? '']);
        }

        $emails = $recipients->pluck('email')->filter()->concat(config('crm_reports.extra_emails', []))->unique()->values();
        if (config('crm_reports.email', true) && $emails->isNotEmpty()) {
            $pdfPath = storage_path('app/reports/crm-'.$period.'-report-'.$report['date'].'.pdf');
            if (! is_dir(dirname($pdfPath))) {
                mkdir(dirname($pdfPath), 0755, true);
            }
            Pdf::loadView('pdf.crm-period-report', ['report' => $report])->save($pdfPath);

            foreach ($emails as $email) {
                try {
                    Mail::to($email)->send(new CrmPeriodReportMail($report, $pdfPath, $url));
                } catch (\Throwable $e) {
                    $this->warn("Email to {$email} failed: ".$e->getMessage());
                }
            }
        }

        $this->info("{$report['title']} sent to {$recipients->count()} staff (bell/app) and {$emails->count()} email address(es).");

        return self::SUCCESS;
    }
}
