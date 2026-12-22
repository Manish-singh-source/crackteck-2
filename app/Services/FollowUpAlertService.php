<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Open follow-ups (pending / rescheduled) that are due today or already overdue.
 * A follow-up without a time is treated as due at the end of its day.
 * Used by the CRM dashboard and the follow-up alert command.
 */
class FollowUpAlertService
{
    public const OPEN_STATUSES = ['pending', 'rescheduled'];

    /** SQL for the moment a follow-up is due. */
    private const DUE_AT_SQL = "TIMESTAMP(follow_ups.followup_date, COALESCE(follow_ups.followup_time, '23:59:59'))";

    private function base(array $filters = []): Builder
    {
        return DB::table('follow_ups')
            ->leftJoin('leads', 'leads.id', '=', 'follow_ups.lead_id')
            ->leftJoin('customers', 'customers.id', '=', 'leads.customer_id')
            ->leftJoin('staff', 'staff.id', '=', 'follow_ups.staff_id')
            ->whereNull('follow_ups.deleted_at')
            ->whereIn('follow_ups.status', self::OPEN_STATUSES)
            ->when($filters['customer_type'] ?? null, fn ($q, $v) => $q->where('customers.customer_type', $v));
    }

    /** Due time has passed. */
    public function overdueQuery(array $filters = []): Builder
    {
        return $this->base($filters)->whereRaw(self::DUE_AT_SQL.' < ?', [now()]);
    }

    /** Due later today (not yet overdue). */
    public function dueTodayQuery(array $filters = []): Builder
    {
        return $this->base($filters)
            ->whereDate('follow_ups.followup_date', today())
            ->whereRaw(self::DUE_AT_SQL.' >= ?', [now()]);
    }

    public function counts(array $filters = []): array
    {
        return [
            'overdue' => $this->overdueQuery($filters)->count(),
            'due_today' => $this->dueTodayQuery($filters)->count(),
            'pending' => $this->base($filters)->count(),
        ];
    }

    /** Overdue first (most overdue on top), then due today (soonest first). */
    public function items(array $filters = [], ?int $limit = 10): Collection
    {
        $columns = [
            'follow_ups.id', 'follow_ups.lead_id', 'follow_ups.staff_id', 'follow_ups.followup_date', 'follow_ups.followup_time',
            'follow_ups.followup_type', 'follow_ups.status', 'follow_ups.remarks',
            'follow_ups.due_alerted_at', 'follow_ups.overdue_alerted_at',
            'leads.lead_number', 'customers.first_name as customer_first', 'customers.last_name as customer_last',
            'staff.first_name as staff_first', 'staff.last_name as staff_last',
        ];

        $overdue = $this->overdueQuery($filters)->select($columns)
            ->orderBy('follow_ups.followup_date')->orderBy('follow_ups.followup_time')
            ->when($limit, fn ($q, $l) => $q->limit($l))->get()
            ->each(fn ($r) => $r->alert = 'overdue');

        $remaining = $limit ? max($limit - $overdue->count(), 0) : null;
        $dueToday = $remaining === 0 ? collect() : $this->dueTodayQuery($filters)->select($columns)
            ->orderBy('follow_ups.followup_time')
            ->when($remaining, fn ($q, $l) => $q->limit($l))->get()
            ->each(fn ($r) => $r->alert = 'due_today');

        return $overdue->concat($dueToday)->map(function ($r) {
            $dueAt = Carbon::parse($r->followup_date.' '.($r->followup_time ?? '23:59:59'));

            $r->due_at = $dueAt;
            $r->has_time = $r->followup_time !== null;
            $r->customer_name = trim(($r->customer_first ?? '').' '.($r->customer_last ?? '')) ?: 'Unknown';
            $r->staff_name = trim(($r->staff_first ?? '').' '.($r->staff_last ?? '')) ?: 'Unassigned';
            $r->overdue_label = $r->alert === 'overdue' ? $this->humanDiff($dueAt) : null;

            return $r;
        })->values();
    }

    private function humanDiff(Carbon $dueAt): string
    {
        $hours = (int) $dueAt->diffInHours(now());
        if ($hours < 24) {
            return max($hours, 1).'h';
        }

        return intdiv($hours, 24).'d'.($hours % 24 ? ' '.($hours % 24).'h' : '');
    }
}
