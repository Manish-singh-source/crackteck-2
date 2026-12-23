<?php

namespace App\Http\Controllers;

use App\Services\ServiceCaseSlaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operations reports: service completed, pending cases, delayed cases,
 * engineer performance, employee performance, spare usage, stock ageing
 * and damaged stock. One page, one date range; every table can be
 * downloaded as CSV with ?export=<report>.
 */
class OperationsReportController extends Controller
{
    public const REPORTS = [
        'completed' => 'Service Completed',
        'pending' => 'Pending Cases',
        'delayed' => 'Delayed Cases',
        'engineers' => 'Engineer Performance',
        'employees' => 'Employee Performance',
        'spares' => 'Spare Usage',
        'ageing' => 'Stock Ageing',
        'damaged' => 'Damaged Stock',
    ];

    public function __construct(private ServiceCaseSlaService $sla) {}

    public function index(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $tab = array_key_exists($request->input('tab'), self::REPORTS) ? $request->input('tab') : 'completed';

        if ($export = $request->input('export')) {
            abort_unless(array_key_exists($export, self::REPORTS), 404);

            return $this->csv($export, $this->build($export, $from, $to), $from, $to);
        }

        $data = [];
        foreach (array_keys(self::REPORTS) as $key) {
            $data[$key] = $this->build($key, $from, $to);
        }

        return view('crm.reports.operations', [
            'from' => $from,
            'to' => $to,
            'tab' => $tab,
            'reports' => self::REPORTS,
            'data' => $data,
        ]);
    }

    /** @return array{columns: array<string,string>, rows: Collection, summary: array<string,mixed>} */
    private function build(string $key, Carbon $from, Carbon $to): array
    {
        return match ($key) {
            'completed' => $this->completed($from, $to),
            'pending' => $this->pending(),
            'delayed' => $this->delayed(),
            'engineers' => $this->engineers($from, $to),
            'employees' => $this->employees($from, $to),
            'spares' => $this->spares($from, $to),
            'ageing' => $this->ageing(),
            'damaged' => $this->damaged($from, $to),
        };
    }

    // ------------------------------------------------------------------ service

    private function caseQuery()
    {
        return DB::table('service_requests as sr')
            ->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
            ->whereNull('sr.deleted_at')
            ->select('sr.id', 'sr.request_id', 'sr.service_type', 'sr.status', 'sr.created_at', 'sr.updated_at',
                DB::raw("TRIM(CONCAT(COALESCE(c.first_name,''),' ',COALESCE(c.last_name,''))) as customer"));
    }

    /** Engineer(s) currently on each case, keyed by service_request_id. */
    private function engineersByCase(Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        return DB::table('assigned_engineers as ae')
            ->join('staff as s', 's.id', '=', 'ae.engineer_id')
            ->whereIn('ae.service_request_id', $ids)
            ->whereNull('ae.deleted_at')
            ->select('ae.service_request_id', DB::raw("TRIM(CONCAT(s.first_name,' ',COALESCE(s.last_name,''))) as name"))
            ->get()
            ->groupBy('service_request_id')
            ->map(fn ($g) => $g->pluck('name')->unique()->implode(', '));
    }

    private function caseUrl(object $row): string
    {
        return $row->service_type === 'amc'
            ? route('service-request.view-amc-service-request', $row->id)
            : route('service-request.view-quick-service-request', $row->id);
    }

    private function completed(Carbon $from, Carbon $to): array
    {
        // There is no completed_at column: the case's last update is when it was closed.
        $cases = $this->caseQuery()->where('sr.status', 'completed')
            ->whereBetween('sr.updated_at', [$from, $to])->orderByDesc('sr.updated_at')->get();
        $engineers = $this->engineersByCase($cases->pluck('id'));

        $rows = $cases->map(function ($r) use ($engineers) {
            $hours = (int) Carbon::parse($r->created_at)->diffInHours(Carbon::parse($r->updated_at));
            $sla = $this->sla->hoursFor($r->service_type);

            return [
                'case' => $r->request_id, 'url' => $this->caseUrl($r),
                'type' => $this->typeLabel($r->service_type),
                'customer' => $r->customer ?: '—',
                'engineer' => $engineers[$r->id] ?? '—',
                'opened' => Carbon::parse($r->created_at)->format('d M Y H:i'),
                'completed' => Carbon::parse($r->updated_at)->format('d M Y H:i'),
                'tat' => $this->sla->humanHours($hours),
                'within_sla' => $hours <= $sla ? 'Yes' : 'No',
            ];
        });

        return [
            'columns' => ['case' => 'Case', 'type' => 'Type', 'customer' => 'Customer', 'engineer' => 'Engineer', 'opened' => 'Opened', 'completed' => 'Completed', 'tat' => 'Turnaround', 'within_sla' => 'Within SLA'],
            'rows' => $rows,
            'summary' => [
                'Completed' => $rows->count(),
                'Within SLA' => $rows->where('within_sla', 'Yes')->count(),
                'SLA met' => $rows->count() ? round($rows->where('within_sla', 'Yes')->count() / $rows->count() * 100).'%' : '—',
            ],
        ];
    }

    private function pending(): array
    {
        $closed = config('service_sla.closed_statuses', ['completed']);
        $cases = $this->caseQuery()->whereNotIn('sr.status', $closed)->orderBy('sr.created_at')->get();
        $engineers = $this->engineersByCase($cases->pluck('id'));

        $rows = $cases->map(function ($r) use ($engineers) {
            $age = (int) Carbon::parse($r->created_at)->diffInHours(now());
            $deadline = Carbon::parse($r->created_at)->addHours($this->sla->hoursFor($r->service_type));

            return [
                'case' => $r->request_id, 'url' => $this->caseUrl($r),
                'type' => $this->typeLabel($r->service_type),
                'customer' => $r->customer ?: '—',
                'status' => ucwords(str_replace('_', ' ', $r->status)),
                'engineer' => $engineers[$r->id] ?? 'Not assigned',
                'opened' => Carbon::parse($r->created_at)->format('d M Y H:i'),
                'age' => $this->sla->humanHours($age),
                'due' => $deadline->format('d M Y H:i'),
                'overdue' => $deadline->isPast() ? 'Yes' : 'No',
            ];
        });

        return [
            'columns' => ['case' => 'Case', 'type' => 'Type', 'customer' => 'Customer', 'status' => 'Status', 'engineer' => 'Engineer', 'opened' => 'Opened', 'age' => 'Age', 'due' => 'SLA due', 'overdue' => 'Overdue'],
            'rows' => $rows,
            'summary' => array_merge(['Open cases' => $rows->count()], $rows->countBy('status')->all()),
        ];
    }

    private function delayed(): array
    {
        $cases = $this->sla->overdueCases([], null);
        $engineers = $this->engineersByCase($cases->pluck('id'));

        $rows = $cases->map(fn ($r) => [
            'case' => $r->request_id, 'url' => $this->caseUrl($r),
            'type' => $this->typeLabel($r->service_type),
            'customer' => $r->customer_name,
            'status' => ucwords(str_replace('_', ' ', $r->status)),
            'engineer' => $engineers[$r->id] ?? 'Not assigned',
            'sla' => $this->sla->humanHours($r->sla_hours),
            'deadline' => $r->deadline->format('d M Y H:i'),
            'overdue_by' => $r->overdue_label,
            'alerted' => $r->overdue_alerted_at ? Carbon::parse($r->overdue_alerted_at)->format('d M Y H:i') : 'Not yet',
        ]);

        return [
            'columns' => ['case' => 'Case', 'type' => 'Type', 'customer' => 'Customer', 'status' => 'Status', 'engineer' => 'Engineer', 'sla' => 'SLA', 'deadline' => 'Deadline', 'overdue_by' => 'Overdue by', 'alerted' => 'Alert sent'],
            'rows' => $rows,
            'summary' => ['Delayed cases' => $rows->count(), 'Unassigned' => $rows->where('engineer', 'Not assigned')->count()],
        ];
    }

    // ------------------------------------------------------------------ people

    private function engineers(Carbon $from, Carbon $to): array
    {
        $staff = DB::table('staff')->where('staff_role', 'engineer')->whereNull('deleted_at')->get();

        $rows = $staff->map(function ($s) use ($from, $to) {
            $caseIds = DB::table('assigned_engineers')->where('engineer_id', $s->id)->whereNull('deleted_at')
                ->whereNotNull('service_request_id')->whereBetween('assigned_at', [$from, $to])
                ->distinct()->pluck('service_request_id');
            $cases = DB::table('service_requests')->whereIn('id', $caseIds)->whereNull('deleted_at')->get();
            $done = $cases->where('status', 'completed');
            $avgHours = $done->isEmpty() ? null : (int) round($done->avg(fn ($c) => Carbon::parse($c->created_at)->diffInHours(Carbon::parse($c->updated_at))));
            $onTime = $done->filter(fn ($c) => Carbon::parse($c->created_at)->diffInHours(Carbon::parse($c->updated_at)) <= $this->sla->hoursFor($c->service_type))->count();
            $rating = DB::table('feedback')->whereIn('service_id', $caseIds)->avg('rating');
            $parts = (int) DB::table('service_request_product_request_parts')->where('engineer_id', $s->id)
                ->whereNull('deleted_at')->whereBetween('used_at', [$from, $to])->sum('used_quantity');

            return [
                'engineer' => trim($s->first_name.' '.$s->last_name), 'code' => $s->staff_code ?? '',
                'assigned' => $cases->count(),
                'completed' => $done->count(),
                'open' => $cases->count() - $done->count(),
                'completion' => $cases->count() ? round($done->count() / $cases->count() * 100).'%' : '—',
                'avg_tat' => $avgHours === null ? '—' : $this->sla->humanHours($avgHours),
                'on_time' => $done->count() ? round($onTime / $done->count() * 100).'%' : '—',
                'rating' => $rating ? number_format($rating, 1).' / 5' : '—',
                'parts' => $parts,
            ];
        })->sortByDesc('completed')->values();

        return [
            'columns' => ['engineer' => 'Engineer', 'assigned' => 'Assigned', 'completed' => 'Completed', 'open' => 'Open', 'completion' => 'Completion', 'avg_tat' => 'Avg turnaround', 'on_time' => 'On time (SLA)', 'rating' => 'Avg rating', 'parts' => 'Parts used'],
            'rows' => $rows,
            'summary' => ['Engineers' => $rows->count(), 'Cases assigned' => $rows->sum('assigned'), 'Cases completed' => $rows->sum('completed')],
        ];
    }

    private function employees(Carbon $from, Carbon $to): array
    {
        $staff = DB::table('staff')->whereNull('deleted_at')->get();
        $workingDays = 0;
        for ($d = $from->copy(); $d->lte($to) && $d->lte(now()); $d->addDay()) {
            $workingDays += $d->isSunday() ? 0 : 1;
        }

        $rows = $staff->map(function ($s) use ($from, $to, $workingDays) {
            $att = DB::table('staff_attendances')->where('staff_id', $s->id)
                ->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()])->get();
            $present = $att->whereIn('status', ['present', 'late', 'half_day'])->count();
            $minutes = (int) $att->sum('working_minutes');
            $tasks = DB::table('assigned_engineers')->where('engineer_id', $s->id)->whereNull('deleted_at')
                ->whereBetween('assigned_at', [$from, $to])->count();
            $followUps = DB::table('follow_ups')->where('staff_id', $s->id)->whereNull('deleted_at')
                ->whereBetween('followup_date', [$from->toDateString(), $to->toDateString()]);
            $leads = Schema::hasColumn('leads', 'staff_id')
                ? DB::table('leads')->where('staff_id', $s->id)->whereBetween('created_at', [$from, $to])->count() : 0;

            return [
                'employee' => trim($s->first_name.' '.$s->last_name),
                'role' => ucwords(str_replace('_', ' ', $s->staff_role ?? '')),
                'present' => $present.' / '.$workingDays,
                'attendance' => $workingDays ? round($present / $workingDays * 100).'%' : '—',
                'hours' => round($minutes / 60, 1),
                'tasks' => $tasks,
                'followups' => (clone $followUps)->where('status', 'completed')->count().' / '.(clone $followUps)->count(),
                'leads' => $leads,
            ];
        });

        return [
            'columns' => ['employee' => 'Employee', 'role' => 'Role', 'present' => 'Days present', 'attendance' => 'Attendance', 'hours' => 'Hours worked', 'tasks' => 'Service tasks', 'followups' => 'Follow-ups done', 'leads' => 'Leads'],
            'rows' => $rows,
            'summary' => ['Employees' => $rows->count(), 'Working days in range' => $workingDays, 'Hours worked' => $rows->sum('hours')],
        ];
    }

    // ------------------------------------------------------------------ stock

    private function spares(Carbon $from, Carbon $to): array
    {
        $parts = DB::table('service_request_product_request_parts as rp')
            ->leftJoin('products as p', 'p.id', '=', 'rp.part_id')
            ->leftJoin('service_requests as sr', 'sr.id', '=', 'rp.request_id')
            ->leftJoin('staff as s', 's.id', '=', 'rp.engineer_id')
            ->whereNull('rp.deleted_at')
            ->whereBetween('rp.created_at', [$from, $to])
            ->select('rp.*', 'p.product_name', 'p.sku', 'p.cost_price', 'p.final_price', 'sr.request_id as case_no', 'sr.service_type', 'sr.id as sr_id',
                DB::raw("TRIM(CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,''))) as engineer"))
            ->orderByDesc('rp.created_at')->get();

        $rows = $parts->map(fn ($r) => [
            'date' => Carbon::parse($r->created_at)->format('d M Y'),
            'case' => $r->case_no ?? '—',
            'url' => $r->sr_id ? $this->caseUrl((object) ['id' => $r->sr_id, 'service_type' => $r->service_type]) : null,
            'part' => trim(($r->product_name ?? 'Part #'.$r->part_id).($r->sku ? ' ('.$r->sku.')' : '')),
            'engineer' => $r->engineer ?: '—',
            'requested' => (int) $r->requested_quantity,
            'used' => (int) $r->used_quantity,
            'status' => ucwords(str_replace('_', ' ', $r->status)),
            'value' => round((float) ($r->final_price ?: $r->cost_price) * (int) $r->used_quantity, 2),
        ]);

        $byPart = $rows->groupBy('part')->map(fn ($g) => $g->sum('used'))->sortDesc();

        return [
            'columns' => ['date' => 'Requested', 'case' => 'Case', 'part' => 'Part', 'engineer' => 'Engineer', 'requested' => 'Qty requested', 'used' => 'Qty used', 'status' => 'Status', 'value' => 'Value used (₹)'],
            'rows' => $rows,
            'summary' => [
                'Requests' => $rows->count(),
                'Units used' => $rows->sum('used'),
                'Value used' => '₹'.number_format($rows->sum('value'), 2),
                'Most used part' => $byPart->keys()->first() ?? '—',
            ],
        ];
    }

    private function ageing(): array
    {
        $buckets = ['0-30 days' => [0, 30], '31-60 days' => [31, 60], '61-90 days' => [61, 90], '91-180 days' => [91, 180], '180+ days' => [181, PHP_INT_MAX]];

        // Each serial in stock carries its own receipt date and cost; that is the ageing unit.
        $serials = DB::table('product_serials as ps')
            ->join('products as p', 'p.id', '=', 'ps.product_id')
            ->whereNull('ps.deleted_at')->whereNull('p.deleted_at')
            ->where('ps.status', 'active')
            ->select('p.id', 'p.product_name', 'p.sku', 'ps.created_at', DB::raw('COALESCE(NULLIF(ps.cost_price,0), p.cost_price, 0) as cost'))
            ->get();

        $rows = $serials->groupBy('id')->map(function ($g) use ($buckets) {
            $row = ['product' => $g->first()->product_name, 'sku' => $g->first()->sku ?? '', 'in_stock' => $g->count()];
            foreach ($buckets as $label => [$min, $max]) {
                $row[$label] = $g->filter(function ($s) use ($min, $max) {
                    $days = (int) Carbon::parse($s->created_at)->diffInDays(now());

                    return $days >= $min && $days <= $max;
                })->count();
            }
            $row['oldest'] = (int) Carbon::parse($g->min('created_at'))->diffInDays(now()).' days';
            $row['value'] = round($g->sum('cost'), 2);

            return $row;
        })->sortByDesc('value')->values();

        return [
            'columns' => ['product' => 'Product', 'sku' => 'SKU', 'in_stock' => 'Units'] + array_combine(array_keys($buckets), array_keys($buckets)) + ['oldest' => 'Oldest unit', 'value' => 'Stock value (₹)'],
            'rows' => $rows,
            'summary' => [
                'Products' => $rows->count(),
                'Units' => $rows->sum('in_stock'),
                'Stock value' => '₹'.number_format($rows->sum('value'), 2),
                'Units over 90 days' => $rows->sum('91-180 days') + $rows->sum('180+ days'),
            ],
        ];
    }

    private function damaged(Carbon $from, Carbon $to): array
    {
        $items = DB::table('scrap_items as si')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->leftJoin('staff as s', 's.id', '=', 'si.scrapped_by')
            ->whereNull('si.deleted_at')
            ->whereBetween(DB::raw('COALESCE(si.scrapped_at, si.created_at)'), [$from, $to])
            ->select('si.*', 'p.cost_price', DB::raw("TRIM(CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,''))) as by_name"))
            ->orderByDesc('si.created_at')->get();

        $rows = $items->map(fn ($r) => [
            'date' => Carbon::parse($r->scrapped_at ?? $r->created_at)->format('d M Y'),
            'product' => $r->product_name ?: 'Product #'.$r->product_id,
            'sku' => $r->product_sku ?? '',
            'serial' => $r->serial_number ?: '—',
            'qty' => (int) $r->quantity_scrapped,
            'reason' => $r->reason_for_scrap ?: '—',
            'by' => $r->by_name ?: '—',
            'loss' => round((float) $r->cost_price * (int) $r->quantity_scrapped, 2),
        ]);

        return [
            'columns' => ['date' => 'Date', 'product' => 'Product', 'sku' => 'SKU', 'serial' => 'Serial', 'qty' => 'Qty', 'reason' => 'Reason', 'by' => 'Recorded by', 'loss' => 'Loss at cost (₹)'],
            'rows' => $rows,
            'summary' => array_merge(
                ['Damaged / scrapped units' => $rows->sum('qty'), 'Loss at cost' => '₹'.number_format($rows->sum('loss'), 2)],
                $rows->groupBy('reason')->map(fn ($g) => $g->sum('qty'))->sortDesc()->take(3)->all()
            ),
        ];
    }

    // ------------------------------------------------------------------ helpers

    private function typeLabel(?string $type): string
    {
        return ucwords(str_replace('_', ' ', $type ?? ''));
    }

    private function csv(string $key, array $report, Carbon $from, Carbon $to)
    {
        $name = str_replace(' ', '-', strtolower(self::REPORTS[$key])).'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_values($report['columns']));
            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(fn ($c) => $row[$c] ?? '', array_keys($report['columns'])));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
