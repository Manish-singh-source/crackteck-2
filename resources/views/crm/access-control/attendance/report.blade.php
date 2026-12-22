@extends('crm.layouts.master')

@section('content')
@php
    $codes = ['present' => ['P', 'success'], 'half_day' => ['HD', 'warning'], 'absent' => ['A', 'danger'], 'leave' => ['L', 'info'], 'holiday' => ['H', 'secondary']];
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Attendance Report: {{ $month->format('F Y') }}</h4>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('attendance.index') }}" class="btn btn-outline-primary"><i class="las la-user-check"></i> Daily Attendance</a>
                <a href="{{ route('attendance.report', array_filter(['month' => $month->format('Y-m'), 'role' => $role, 'export' => 'csv'])) }}" class="btn btn-success"><i class="las la-file-csv"></i> Export CSV</a>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="GET" action="{{ route('attendance.report') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small mb-1">Month</label>
                        <input type="month" name="month" class="form-control" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" onchange="this.form.submit()">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small mb-1">Role</label>
                        <select name="role" class="form-select" onchange="this.form.submit()">
                            <option value="">All roles</option>
                            @foreach ($roles as $r)
                                <option value="{{ $r }}" @selected($role === $r)>{{ ucwords(str_replace('_', ' ', $r)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 small text-md-end">
                        @foreach ($codes as $status => [$code, $tone])
                            <span class="badge bg-{{ $tone }} me-1">{{ $code }}</span>{{ \App\Models\StaffAttendance::STATUSES[$status] }}&nbsp;&nbsp;
                        @endforeach
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle text-center mb-0" style="font-size: .8rem;">
                        <thead class="table-light">
                            <tr>
                                <th class="text-start" style="min-width: 160px;">Staff</th>
                                @foreach ($days as $d)
                                    <th class="{{ $d->isSunday() ? 'text-danger' : '' }}" title="{{ $d->format('l, d M') }}">
                                        {{ $d->format('d') }}<div class="fw-normal text-muted" style="font-size: .65rem;">{{ $d->format('D')[0] }}</div>
                                    </th>
                                @endforeach
                                <th class="text-success">P</th>
                                <th class="text-warning">HD</th>
                                <th class="text-danger">A</th>
                                <th class="text-info">L</th>
                                <th>Worked Days</th>
                                <th>Hours</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $r)
                                <tr>
                                    <td class="text-start">
                                        <div class="fw-semibold">{{ trim($r['staff']->first_name.' '.$r['staff']->last_name) }}</div>
                                        <div class="text-muted" style="font-size: .7rem;">{{ $r['staff']->staff_code }} · {{ ucwords(str_replace('_', ' ', (string) $r['staff']->staff_role)) }}</div>
                                    </td>
                                    @foreach ($days as $d)
                                        @php($rec = $r['days']->get($d->day))
                                        <td class="p-1">
                                            @if ($rec)
                                                <a href="{{ route('attendance.index', ['date' => $d->toDateString()]) }}" class="badge bg-{{ $codes[$rec->status][1] ?? 'secondary' }} text-decoration-none" title="{{ $rec->status_label }}{{ $rec->working_minutes ? ' · '.$rec->working_label : '' }}{{ $rec->remarks ? ' · '.$rec->remarks : '' }}">{{ $codes[$rec->status][0] ?? '?' }}</a>
                                            @elseif ($d->isFuture())
                                                <span class="text-muted">·</span>
                                            @else
                                                <a href="{{ route('attendance.index', ['date' => $d->toDateString()]) }}" class="text-muted text-decoration-none" title="Not marked">–</a>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="fw-semibold text-success">{{ $r['totals']['present'] }}</td>
                                    <td class="fw-semibold text-warning">{{ $r['totals']['half_day'] }}</td>
                                    <td class="fw-semibold text-danger">{{ $r['totals']['absent'] }}</td>
                                    <td class="fw-semibold text-info">{{ $r['totals']['leave'] }}</td>
                                    <td class="fw-bold">{{ rtrim(rtrim(number_format($r['worked_days'], 1), '0'), '.') }}</td>
                                    <td>{{ $r['hours'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $days->count() + 7 }}" class="text-muted py-4">No staff found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="small text-muted mt-2">Click any day to open and edit that day's attendance.</div>
            </div>
        </div>
    </div>
</div>
@endsection
