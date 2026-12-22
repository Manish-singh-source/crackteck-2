<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builds a daily / weekly / monthly CRM report: activity in the period,
 * compared with the previous period, plus a snapshot of open work right now.
 */
class CrmPeriodReportService
{
    public const PERIODS = ['daily', 'weekly', 'monthly'];

    public function __construct(
        private readonly ServiceCaseSlaService $sla,
        private readonly FollowUpAlertService $followUps,
    ) {
    }

    /** [from, to, previousFrom, previousTo, label] for the period containing $date. */
    public function range(string $period, ?string $date = null): array
    {
        $day = $date ? Carbon::parse($date) : now();

        [$from, $to] = match ($period) {
            'weekly' => [$day->copy()->startOfWeek(), $day->copy()->endOfWeek()],
            'monthly' => [$day->copy()->startOfMonth(), $day->copy()->endOfMonth()],
            default => [$day->copy()->startOfDay(), $day->copy()->endOfDay()],
        };

        [$prevFrom, $prevTo] = match ($period) {
            'weekly' => [$from->copy()->subWeek(), $to->copy()->subWeek()],
            'monthly' => [$from->copy()->subMonthNoOverflow()->startOfMonth(), $from->copy()->subMonthNoOverflow()->endOfMonth()],
            default => [$from->copy()->subDay(), $to->copy()->subDay()],
        };

        $label = match ($period) {
            'weekly' => 'Weekly Report: '.$from->format('d M').' – '.$to->format('d M Y'),
            'monthly' => 'Monthly Report: '.$from->format('F Y'),
            default => 'Daily Report: '.$from->format('d M Y'),
        };

        return [$from, $to, $prevFrom, $prevTo, $label];
    }

    public function build(string $period, ?string $date = null): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'daily';
        [$from, $to, $prevFrom, $prevTo, $label] = $this->range($period, $date);

        // Each row: label, count in period, count in previous period.
        $row = fn (string $label, callable $count) => $this->compare($label, $count($from, $to), $count($prevFrom, $prevTo));

        $activity = array_values(array_filter([
            $this->hasTable('customers') ? $row('New Customers', fn ($a, $b) => $this->created('customers', $a, $b)) : null,
            $this->hasTable('leads') ? $row('New Leads', fn ($a, $b) => $this->created('leads', $a, $b)) : null,
            $this->hasTable('quotations') ? $row('Quotations Created', fn ($a, $b) => $this->created('quotations', $a, $b)) : null,
            $this->hasTable('quotations') ? $row('Quotation Value (INR)', fn ($a, $b) => $this->sumCreated('quotations', 'total_amount', $a, $b)) : null,
            $this->hasTable('amcs') ? $row('New AMCs', fn ($a, $b) => $this->created('amcs', $a, $b)) : null,
            $this->hasTable('service_requests') ? $row('Service Cases Opened', fn ($a, $b) => $this->created('service_requests', $a, $b)) : null,
            $this->hasTable('service_requests') ? $row('Service Cases Completed', fn ($a, $b) => $this->completedServiceCases($a, $b)) : null,
            $this->hasTable('follow_ups') ? $row('Follow-ups Scheduled', fn ($a, $b) => $this->followUpsScheduled($a, $b)) : null,
            $this->hasTable('follow_ups') ? $row('Follow-ups Completed', fn ($a, $b) => $this->followUpsScheduled($a, $b, 'completed')) : null,
            $this->hasTable('amc_tickets') ? $row('Support Tickets Raised', fn ($a, $b) => $this->created('amc_tickets', $a, $b)) : null,
        ]));

        $snapshot = [];
        if ($this->hasTable('service_requests') && $this->hasColumn('service_requests', 'status')) {
            $open = DB::table('service_requests')->whereNull('deleted_at');
            $snapshot[] = ['label' => 'Pending Service Cases', 'value' => (clone $open)->whereIn('status', ['pending', 'engineer_not_approved'])->count()];
            $snapshot[] = ['label' => 'In-Progress Service Cases', 'value' => (clone $open)->whereNotIn('status', ['pending', 'engineer_not_approved', ...config('service_sla.closed_statuses', ['completed'])])->count()];
            $snapshot[] = ['label' => 'Overdue Service Cases', 'value' => $this->sla->overdueCount()];
        }
        if ($this->hasColumn('follow_ups', 'due_alerted_at')) {
            $f = $this->followUps->counts();
            $snapshot[] = ['label' => 'Follow-ups Overdue', 'value' => $f['overdue']];
            $snapshot[] = ['label' => 'Follow-ups Due Today', 'value' => $f['due_today']];
            $snapshot[] = ['label' => 'Follow-ups Pending', 'value' => $f['pending']];
        }

        $overdueCases = $this->hasColumn('service_requests', 'overdue_alerted_at')
            ? $this->sla->overdueCases([], 15)->map(fn ($c) => [
                'request_id' => $c->request_id,
                'service_type' => ucwords(str_replace('_', ' ', (string) $c->service_type)),
                'customer' => $c->customer_name,
                'status' => ucwords(str_replace('_', ' ', (string) $c->status)),
                'overdue' => $c->overdue_label,
            ])->all()
            : [];

        return [
            'period' => $period,
            'title' => $label,
            'from' => $from->format('d M Y'),
            'to' => $to->format('d M Y'),
            'date' => $from->toDateString(),
            'compare_label' => 'Previous '.['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month'][$period],
            'generated_at' => now()->format('d M Y, h:i A'),
            'activity' => $activity,
            'snapshot' => $snapshot,
            'overdue_cases' => $overdueCases,
        ];
    }

    /** Flat rows for CSV export. */
    public function csvRows(array $report): array
    {
        $rows = [];
        foreach ($report['activity'] as $r) {
            $rows[] = ['Section' => 'Activity', 'Metric' => $r['label'], 'This Period' => $r['current'], $report['compare_label'] => $r['previous'], 'Change %' => $r['change']];
        }
        foreach ($report['snapshot'] as $r) {
            $rows[] = ['Section' => 'Open Work (now)', 'Metric' => $r['label'], 'This Period' => $r['value'], $report['compare_label'] => '', 'Change %' => ''];
        }

        return $rows;
    }

    private function compare(string $label, float|int $current, float|int $previous): array
    {
        $change = $previous == 0 ? ($current > 0 ? 100 : 0) : round(($current - $previous) * 100 / $previous, 1);

        return ['label' => $label, 'current' => $current, 'previous' => $previous, 'change' => $change];
    }

    private function created(string $table, Carbon $from, Carbon $to): int
    {
        return $this->scoped($table)->whereBetween("{$table}.created_at", [$from, $to])->count();
    }

    private function sumCreated(string $table, string $column, Carbon $from, Carbon $to): float
    {
        if (! $this->hasColumn($table, $column)) {
            return 0;
        }

        return round((float) $this->scoped($table)->whereBetween("{$table}.created_at", [$from, $to])->sum($column), 2);
    }

    /** Completed cases, using the last update time as the completion time. */
    private function completedServiceCases(Carbon $from, Carbon $to): int
    {
        return $this->scoped('service_requests')->where('status', 'completed')->whereBetween('updated_at', [$from, $to])->count();
    }

    private function followUpsScheduled(Carbon $from, Carbon $to, ?string $status = null): int
    {
        return $this->scoped('follow_ups')
            ->whereBetween('followup_date', [$from->toDateString(), $to->toDateString()])
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->count();
    }

    private function scoped(string $table)
    {
        return DB::table($table)->when($this->hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull("{$table}.deleted_at"));
    }

    private function hasTable(string $table): bool
    {
        static $cache = [];

        return $cache[$table] ??= Schema::hasTable($table);
    }

    private function hasColumn(string $table, string $column): bool
    {
        static $cache = [];

        return $cache["{$table}.{$column}"] ??= $this->hasTable($table) && Schema::hasColumn($table, $column);
    }
}
