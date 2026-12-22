<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finds service cases that are still open after their expected timeline
 * (config/service_sla.php). Used by the CRM dashboard and the overdue alert command.
 */
class ServiceCaseSlaService
{
    public function hoursFor(?string $serviceType): int
    {
        return (int) (config('service_sla.hours')[$serviceType] ?? config('service_sla.default_hours', 72));
    }

    /** Open service requests whose deadline (created_at + SLA hours) has passed. */
    public function overdueQuery(array $filters = []): Builder
    {
        $hours = config('service_sla.hours', []);
        $default = (int) config('service_sla.default_hours', 72);

        // SQL CASE that picks the SLA hours for each row's service type.
        $case = 'CASE service_requests.service_type';
        $bindings = [];
        foreach ($hours as $type => $h) {
            $case .= ' WHEN ? THEN ?';
            array_push($bindings, $type, (int) $h);
        }
        $case .= ' ELSE ? END';
        $bindings[] = $default;

        return DB::table('service_requests')
            ->leftJoin('customers', 'customers.id', '=', 'service_requests.customer_id')
            ->when(Schema::hasColumn('service_requests', 'deleted_at'), fn ($q) => $q->whereNull('service_requests.deleted_at'))
            ->whereNotIn('service_requests.status', config('service_sla.closed_statuses', ['completed']))
            ->whereRaw("TIMESTAMPADD(HOUR, {$case}, service_requests.created_at) < ?", [...$bindings, now()])
            ->when($filters['customer_type'] ?? null, fn ($q, $v) => $q->where('customers.customer_type', $v))
            ->when($filters['service_request_source'] ?? null, fn ($q, $v) => $q->where('service_requests.request_source', $v));
    }

    public function overdueCount(array $filters = []): int
    {
        return $this->overdueQuery($filters)->count();
    }

    /** Overdue cases with deadline details, most overdue first. */
    public function overdueCases(array $filters = [], ?int $limit = 10): Collection
    {
        return $this->overdueQuery($filters)
            ->select([
                'service_requests.id', 'service_requests.request_id', 'service_requests.service_type',
                'service_requests.status', 'service_requests.created_at', 'service_requests.overdue_alerted_at',
                'customers.first_name', 'customers.last_name',
            ])
            ->orderBy('service_requests.created_at')
            ->when($limit, fn ($q, $l) => $q->limit($l))
            ->get()
            ->map(function ($row) {
                $hours = $this->hoursFor($row->service_type);
                $deadline = Carbon::parse($row->created_at)->addHours($hours);

                $row->customer_name = trim(($row->first_name ?? '').' '.($row->last_name ?? '')) ?: 'Unknown';
                $row->sla_hours = $hours;
                $row->deadline = $deadline;
                $row->overdue_hours = (int) $deadline->diffInHours(now());
                $row->overdue_label = $this->humanHours($row->overdue_hours);

                return $row;
            });
    }

    public function humanHours(int $hours): string
    {
        if ($hours < 24) {
            return max($hours, 1).'h';
        }

        $days = intdiv($hours, 24);
        $rest = $hours % 24;

        return $days.'d'.($rest ? " {$rest}h" : '');
    }
}
