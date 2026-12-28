<?php

namespace App\Http\Controllers;

use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Services\StaffAttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class StaffAttendanceController extends Controller
{
    private const INACTIVE_STAFF = ['inactive', 'Inactive', 'blocked', 'suspended', 'terminated', 'resigned'];

    /** Self-service attendance page for the currently signed-in web-panel staff member. */
    public function mine()
    {
        $staff = auth('staff_web')->user();
        $today = today();
        $todayRecord = StaffAttendance::where('staff_id', $staff->id)
            ->whereDate('attendance_date', $today)
            ->first();
        $recent = StaffAttendance::where('staff_id', $staff->id)
            ->latest('attendance_date')
            ->latest('id')
            ->limit(14)
            ->get();

        return view('crm.access-control.attendance.mine', compact('staff', 'today', 'todayRecord', 'recent'));
    }

    /** Start or resume today's attendance session. */
    public function checkIn(StaffAttendanceService $attendance)
    {
        $staff = auth('staff_web')->user();
        $todayRecord = StaffAttendance::where('staff_id', $staff->id)
            ->whereDate('attendance_date', today())
            ->first();

        if ($todayRecord && in_array($todayRecord->status, ['leave', 'holiday'], true)) {
            return redirect()->route('attendance.mine')
                ->with('error', 'You cannot check in while today is marked as '.$todayRecord->status_label.'.');
        }

        $attendance->checkIn($staff);

        return redirect()->route('attendance.mine')->with('success', 'Attendance check-in recorded.');
    }

    /** Close the currently open attendance session. */
    public function checkOut(StaffAttendanceService $attendance)
    {
        $record = $attendance->checkOut(auth('staff_web')->user());

        return redirect()->route('attendance.mine')->with(
            $record ? 'success' : 'error',
            $record ? 'Attendance check-out recorded.' : 'There is no open attendance session to check out.'
        );
    }

    /** Daily register: every active staff member with their record for the chosen day. */
    public function index(Request $request)
    {
        $date = $this->date($request->input('date'));
        $role = $request->input('role');
        $statusFilter = $request->input('status');

        $staff = $this->activeStaff($role);
        $records = StaffAttendance::with('markedBy')
            ->whereDate('attendance_date', $date)
            ->whereIn('staff_id', $staff->pluck('id'))
            ->get()
            ->keyBy('staff_id');

        $rows = $staff->map(fn (Staff $s) => ['staff' => $s, 'record' => $records->get($s->id)]);

        $summary = ['total' => $rows->count(), 'not_marked' => $rows->whereNull('record')->count()];
        foreach (array_keys(StaffAttendance::STATUSES) as $status) {
            $summary[$status] = $records->where('status', $status)->count();
        }

        if ($statusFilter === 'not_marked') {
            $rows = $rows->whereNull('record');
        } elseif ($statusFilter) {
            $rows = $rows->filter(fn ($r) => $r['record']?->status === $statusFilter);
        }

        return view('crm.access-control.attendance.index', [
            'date' => $date,
            'rows' => $rows->values(),
            'summary' => $summary,
            'roles' => $this->roles(),
            'role' => $role,
            'statusFilter' => $statusFilter,
            'statuses' => StaffAttendance::STATUSES,
        ]);
    }

    /** Create or update one staff member's attendance for a day. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'exists:staff,id'],
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(array_keys(StaffAttendance::STATUSES))],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $day = Carbon::parse($data['attendance_date'])->toDateString();
        $record = StaffAttendance::firstOrNew(['staff_id' => $data['staff_id'], 'attendance_date' => $day]);

        $record->fill([
            'status' => $data['status'],
            'remarks' => $data['remarks'] ?? null,
            'marked_by' => auth('staff_web')->id(),
        ]);
        if (! $record->exists) {
            $record->source = 'web';
        }

        // Times only make sense for present / half day.
        if (in_array($data['status'], ['present', 'half_day'], true)) {
            $record->check_in = ! empty($data['check_in']) ? Carbon::parse("{$day} {$data['check_in']}") : $record->check_in;
            $record->check_out = ! empty($data['check_out']) ? Carbon::parse("{$day} {$data['check_out']}") : $record->check_out;
            if (! empty($data['check_in']) && ! empty($data['check_out'])) {
                $record->working_minutes = (int) $record->check_in->diffInMinutes($record->check_out);
                $record->session_started_at = null;
            }
        } else {
            $record->fill(['check_in' => null, 'check_out' => null, 'session_started_at' => null, 'working_minutes' => 0]);
        }

        $record->save();

        return redirect()->route('attendance.index', ['date' => $day] + $request->only('role', 'status_filter'))
            ->with('success', 'Attendance saved for '.trim($record->staff->first_name.' '.$record->staff->last_name).'.');
    }

    /** Mark several staff at once (only staff with no record that day, unless overwrite is ticked). */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(array_keys(StaffAttendance::STATUSES))],
            'staff_ids' => ['required', 'array', 'min:1'],
            'staff_ids.*' => ['integer', 'exists:staff,id'],
            'overwrite' => ['nullable', 'boolean'],
        ]);

        $day = Carbon::parse($data['attendance_date'])->toDateString();
        $count = 0;

        foreach ($data['staff_ids'] as $staffId) {
            $record = StaffAttendance::firstOrNew(['staff_id' => $staffId, 'attendance_date' => $day]);
            if ($record->exists && empty($data['overwrite'])) {
                continue;
            }
            if (! $record->exists) {
                $record->source = 'web';
            }
            $record->status = $data['status'];
            $record->marked_by = auth('staff_web')->id();
            if (! in_array($data['status'], ['present', 'half_day'], true)) {
                $record->fill(['check_in' => null, 'check_out' => null, 'session_started_at' => null, 'working_minutes' => 0]);
            }
            $record->save();
            $count++;
        }

        return redirect()->route('attendance.index', ['date' => $day])
            ->with('success', "Marked {$count} staff as ".StaffAttendance::STATUSES[$data['status']].'.');
    }

    public function destroy(StaffAttendance $attendance)
    {
        $day = $attendance->attendance_date->toDateString();
        $attendance->delete();

        return redirect()->route('attendance.index', ['date' => $day])->with('success', 'Attendance record removed.');
    }

    /** Monthly register: staff × days grid with totals. ?export=csv downloads it. */
    public function report(Request $request)
    {
        $month = \App\Support\RequestDate::get($request, 'month', 'Y-m')?->startOfMonth() ?? now()->startOfMonth();
        $role = $request->input('role');
        $days = collect(range(1, $month->daysInMonth))->map(fn ($d) => $month->copy()->day($d));
        $staff = $this->activeStaff($role);

        $records = StaffAttendance::whereBetween('attendance_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->whereIn('staff_id', $staff->pluck('id'))
            ->get()
            ->groupBy('staff_id')
            ->map(fn ($r) => $r->keyBy(fn ($x) => $x->attendance_date->day));

        $rows = $staff->map(function (Staff $s) use ($records) {
            $mine = $records->get($s->id, collect());
            $totals = ['present' => 0, 'half_day' => 0, 'absent' => 0, 'leave' => 0, 'holiday' => 0];
            foreach ($mine as $rec) {
                $totals[$rec->status] = ($totals[$rec->status] ?? 0) + 1;
            }

            return [
                'staff' => $s,
                'days' => $mine,
                'totals' => $totals,
                'worked_days' => $totals['present'] + $totals['half_day'] * 0.5,
                'hours' => round($mine->sum('working_minutes') / 60, 1),
            ];
        });

        if ($request->input('export') === 'csv') {
            return $this->reportCsv($month, $days, $rows);
        }

        return view('crm.access-control.attendance.report', [
            'month' => $month,
            'days' => $days,
            'rows' => $rows,
            'roles' => $this->roles(),
            'role' => $role,
        ]);
    }

    private function reportCsv(Carbon $month, Collection $days, Collection $rows)
    {
        $codes = ['present' => 'P', 'absent' => 'A', 'half_day' => 'HD', 'leave' => 'L', 'holiday' => 'H'];

        return response()->streamDownload(function () use ($days, $rows, $codes) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Staff Code', 'Name', 'Role', ...$days->map(fn ($d) => $d->format('d')), 'Present', 'Half Day', 'Absent', 'Leave', 'Holiday', 'Worked Days', 'Hours'], escape: '');
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['staff']->staff_code,
                    trim($r['staff']->first_name.' '.$r['staff']->last_name),
                    ucwords(str_replace('_', ' ', (string) $r['staff']->staff_role)),
                    ...$days->map(fn ($d) => $codes[$r['days']->get($d->day)?->status ?? ''] ?? ''),
                    $r['totals']['present'], $r['totals']['half_day'], $r['totals']['absent'], $r['totals']['leave'], $r['totals']['holiday'],
                    $r['worked_days'], $r['hours'],
                ], escape: '');
            }
            fclose($out);
        }, 'staff-attendance-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function activeStaff(?string $role): Collection
    {
        return Staff::query()
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', self::INACTIVE_STAFF))
            ->when($role, fn ($q, $r) => $q->where('staff_role', $r))
            ->orderBy('first_name')
            ->get(['id', 'staff_code', 'first_name', 'last_name', 'staff_role']);
    }

    private function roles(): Collection
    {
        return Staff::query()->whereNotNull('staff_role')->distinct()->orderBy('staff_role')->pluck('staff_role');
    }

    private function date(?string $value): Carbon
    {
        try {
            $date = $value ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable) {
            $date = today();
        }

        return $date->isFuture() ? today() : $date;
    }
}
