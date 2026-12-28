@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-center justify-content-between gap-2">
            <div>
                <h4 class="fs-18 fw-semibold m-0">My Attendance</h4>
                <div class="text-muted small">{{ $today->format('l, d M Y') }}</div>
            </div>
            @canroute('attendance.index')
                <a href="{{ route('attendance.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="las la-users"></i> Staff Register
                </a>
            @endcanroute
        </div>

        @include('crm.partials.flash')

        <div class="row g-3 mb-3">
            <div class="col-lg-8">
                <div class="card h-100">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-start justify-content-between gap-3 mb-4">
                            <div>
                                <div class="text-muted small mb-1">Today’s attendance</div>
                                <h5 class="mb-1">{{ trim($staff->first_name.' '.$staff->last_name) }}</h5>
                                <div class="text-muted small">{{ ucwords(str_replace('_', ' ', (string) $staff->staff_role)) }}</div>
                            </div>
                            @if ($todayRecord)
                                <span class="badge bg-{{ $todayRecord->status === 'present' ? 'success' : ($todayRecord->status === 'half_day' ? 'warning text-dark' : 'secondary') }} px-3 py-2">
                                    {{ $todayRecord->status_label }}
                                </span>
                            @else
                                <span class="badge bg-light text-dark px-3 py-2">Not marked</span>
                            @endif
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-sm-4">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted small">Check in</div>
                                    <div class="fs-18 fw-semibold">{{ $todayRecord?->check_in?->format('h:i A') ?? '—' }}</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted small">Check out</div>
                                    <div class="fs-18 fw-semibold">{{ $todayRecord?->check_out?->format('h:i A') ?? '—' }}</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted small">Worked today</div>
                                    <div class="fs-18 fw-semibold">{{ $todayRecord?->working_label ?? '—' }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            @if (! $todayRecord || ! $todayRecord->session_started_at)
                                <form method="POST" action="{{ route('attendance.check-in') }}">
                                    @csrf
                                    <button class="btn btn-success px-4" type="submit">
                                        <i class="las la-sign-in-alt"></i> Check in
                                    </button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('attendance.check-out') }}">
                                    @csrf
                                    <button class="btn btn-danger px-4" type="submit">
                                        <i class="las la-sign-out-alt"></i> Check out
                                    </button>
                                </form>
                                <span class="align-self-center text-muted small">Your current session is open.</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-body p-4">
                        <h6 class="fw-semibold mb-2">How it works</h6>
                        <p class="text-muted small mb-0">Check in when you start work and check out when you finish. Multiple sessions in one day are combined automatically, while the first check-in and last check-out are retained.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h6 class="fw-semibold mb-3">Recent attendance</h6>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Date</th><th>Status</th><th>Check in</th><th>Check out</th><th>Worked</th><th>Source</th></tr>
                        </thead>
                        <tbody>
                        @forelse ($recent as $record)
                            <tr>
                                <td>{{ $record->attendance_date->format('d M Y') }}</td>
                                <td><span class="badge bg-light text-dark">{{ $record->status_label }}</span></td>
                                <td>{{ $record->check_in?->format('h:i A') ?? '—' }}</td>
                                <td>{{ $record->check_out?->format('h:i A') ?? '—' }}</td>
                                <td>{{ $record->working_label }}</td>
                                <td>{{ ucfirst((string) ($record->source ?: 'web')) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No attendance records yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
