@extends('crm.layouts.master')

@section('content')
@php
    $badge = ['present' => 'success', 'half_day' => 'warning', 'absent' => 'danger', 'leave' => 'info', 'holiday' => 'secondary'];
    $isToday = $date->isToday();
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Staff Attendance</h4>
                <div class="text-muted small">{{ $date->format('l, d M Y') }}{{ $isToday ? ' (today)' : '' }}</div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('attendance.report', ['month' => $date->format('Y-m')]) }}" class="btn btn-outline-primary"><i class="las la-calendar"></i> Monthly Report</a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        {{-- Summary --}}
        <div class="row g-3 mb-3">
            @foreach ([
                ['Total Staff', $summary['total'], 'primary', null],
                ['Present', $summary['present'], 'success', 'present'],
                ['Half Day', $summary['half_day'], 'warning', 'half_day'],
                ['Absent', $summary['absent'], 'danger', 'absent'],
                ['On Leave', $summary['leave'], 'info', 'leave'],
                ['Not Marked', $summary['not_marked'], 'dark', 'not_marked'],
            ] as [$label, $value, $tone, $filter])
                <div class="col-6 col-md-4 col-xl-2">
                    <a href="{{ route('attendance.index', array_filter(['date' => $date->toDateString(), 'role' => $role, 'status' => $filter])) }}" class="text-decoration-none">
                        <div class="card mb-0 h-100 {{ $statusFilter === $filter && $filter ? 'border border-'.$tone : '' }}">
                            <div class="card-body py-3">
                                <div class="text-muted small">{{ $label }}</div>
                                <div class="fs-22 fw-bold text-{{ $tone }}">{{ $value }}</div>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body">
                {{-- Filters --}}
                <form method="GET" action="{{ route('attendance.index') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small mb-1">Date</label>
                        <div class="input-group">
                            <a class="btn btn-light" href="{{ route('attendance.index', array_filter(['date' => $date->copy()->subDay()->toDateString(), 'role' => $role])) }}" title="Previous day"><i class="las la-angle-left"></i></a>
                            <input type="date" name="date" class="form-control" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()">
                            @unless ($isToday)
                                <a class="btn btn-light" href="{{ route('attendance.index', array_filter(['date' => $date->copy()->addDay()->toDateString(), 'role' => $role])) }}" title="Next day"><i class="las la-angle-right"></i></a>
                            @endunless
                        </div>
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
                    <div class="col-sm-6 col-md-3">
                        <label class="form-label small mb-1">Status</label>
                        <select name="status" class="form-select" onchange="this.form.submit()">
                            <option value="">All</option>
                            <option value="not_marked" @selected($statusFilter === 'not_marked')>Not marked</option>
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-3 text-md-end">
                        @if ($role || $statusFilter)
                            <a href="{{ route('attendance.index', ['date' => $date->toDateString()]) }}" class="btn btn-light">Clear filters</a>
                        @endif
                    </div>
                </form>

                {{-- Bulk marking --}}
                <form method="POST" action="{{ route('attendance.bulk') }}" id="bulkForm">
                    @csrf
                    <input type="hidden" name="attendance_date" value="{{ $date->toDateString() }}">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-3 p-2 rounded bg-light">
                        <span class="small fw-semibold">Mark selected as:</span>
                        <select name="status" class="form-select form-select-sm w-auto">
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-check form-check-inline small mb-0">
                            <input class="form-check-input" type="checkbox" name="overwrite" value="1" id="overwrite">
                            <label class="form-check-label" for="overwrite">Overwrite existing records</label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary" id="bulkBtn" disabled>Apply to <span id="selCount">0</span> staff</button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 32px;"><input type="checkbox" class="form-check-input" id="selectAll"></th>
                                    <th>Staff Code</th>
                                    <th>Name</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Check In</th>
                                    <th>Check Out</th>
                                    <th>Worked</th>
                                    <th>Source</th>
                                    <th>Remarks</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    @php($s = $row['staff'])
                                    @php($rec = $row['record'])
                                    <tr>
                                        <td><input type="checkbox" class="form-check-input row-check" name="staff_ids[]" value="{{ $s->id }}" form="bulkForm"></td>
                                        <td>{{ $s->staff_code }}</td>
                                        <td class="fw-semibold">{{ trim($s->first_name.' '.$s->last_name) }}</td>
                                        <td>{{ $s->staff_role ? ucwords(str_replace('_', ' ', $s->staff_role)) : 'N/A' }}</td>
                                        <td>
                                            @if ($rec)
                                                <span class="badge bg-{{ $badge[$rec->status] ?? 'secondary' }}">{{ $rec->status_label }}</span>
                                                @if ($rec->session_started_at)
                                                    <span class="badge bg-success-subtle text-success" title="Checked in on the app, not checked out yet">On duty</span>
                                                @endif
                                            @else
                                                <span class="badge bg-light text-muted">Not marked</span>
                                            @endif
                                        </td>
                                        <td>
                                            {{ $rec?->check_in?->format('h:i A') ?? '—' }}
                                            @if ($rec?->check_in_latitude !== null)
                                                <a class="d-block small" href="https://maps.google.com/?q={{ $rec->check_in_latitude }},{{ $rec->check_in_longitude }}" target="_blank" rel="noopener">Location</a>
                                            @endif
                                            @if ($rec?->check_in_photo)
                                                <a class="d-block small" href="{{ \App\Support\ApiMediaUrl::make($rec->check_in_photo) }}" target="_blank" rel="noopener">Photo</a>
                                            @endif
                                        </td>
                                        <td>
                                            {{ $rec?->check_out?->format('h:i A') ?? '—' }}
                                            @if ($rec?->check_out_latitude !== null)
                                                <a class="d-block small" href="https://maps.google.com/?q={{ $rec->check_out_latitude }},{{ $rec->check_out_longitude }}" target="_blank" rel="noopener">Location</a>
                                            @endif
                                            @if ($rec?->check_out_photo)
                                                <a class="d-block small" href="{{ \App\Support\ApiMediaUrl::make($rec->check_out_photo) }}" target="_blank" rel="noopener">Photo</a>
                                            @endif
                                        </td>
                                        <td>{{ $rec?->working_label ?? '—' }}</td>
                                        <td>
                                            @if ($rec)
                                                <span class="small text-muted" title="{{ $rec->markedBy ? 'Last edited by '.trim($rec->markedBy->first_name.' '.$rec->markedBy->last_name) : '' }}">{{ $rec->source === 'app' ? 'Mobile app' : 'Web panel' }}</span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="small text-muted" style="max-width: 200px;">{{ \Illuminate\Support\Str::limit((string) $rec?->remarks, 60) ?: '—' }}</td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-light edit-btn"
                                                data-staff-id="{{ $s->id }}"
                                                data-staff-name="{{ trim($s->first_name.' '.$s->last_name) }}"
                                                data-status="{{ $rec->status ?? 'present' }}"
                                                data-check-in="{{ $rec?->check_in?->format('H:i') }}"
                                                data-check-out="{{ $rec?->check_out?->format('H:i') }}"
                                                data-remarks="{{ $rec?->remarks }}"
                                                title="{{ $rec ? 'Edit' : 'Mark' }} attendance">
                                                <i class="las la-{{ $rec ? 'pen' : 'plus' }}"></i> {{ $rec ? 'Edit' : 'Mark' }}
                                            </button>
                                            @if ($rec)
                                                <button type="button" class="btn btn-sm btn-light text-danger delete-btn" data-url="{{ route('attendance.destroy', $rec->id) }}" title="Remove record"><i class="las la-trash"></i></button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="11" class="text-center text-muted py-4">No staff found for these filters.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- Mark / edit modal --}}
<div class="modal fade" id="attendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('attendance.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="staff_id" id="m_staff_id">
            <input type="hidden" name="attendance_date" value="{{ $date->toDateString() }}">
            <input type="hidden" name="role" value="{{ $role }}">
            <div class="modal-header">
                <h5 class="modal-title">Attendance: <span id="m_staff_name"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-muted small mb-3">{{ $date->format('l, d M Y') }}</div>
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" id="m_status" class="form-select" required>
                        @foreach ($statuses as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="row g-2 mb-3" id="m_times">
                    <div class="col-6">
                        <label class="form-label">Check In</label>
                        <input type="time" name="check_in" id="m_check_in" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label">Check Out</label>
                        <input type="time" name="check_out" id="m_check_out" class="form-control">
                    </div>
                    <div class="col-12 small text-muted">Worked hours are calculated from these times.</div>
                </div>
                <div>
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" id="m_remarks" class="form-control" rows="2" maxlength="1000" placeholder="e.g. Sick leave, field visit, late arrival"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="deleteForm" class="d-none">@csrf @method('DELETE')</form>
@endsection

@section('scripts')
<script>
(() => {
    const checks = () => [...document.querySelectorAll('.row-check')];
    const sync = () => {
        const n = checks().filter((c) => c.checked).length;
        document.getElementById('selCount').textContent = n;
        document.getElementById('bulkBtn').disabled = n === 0;
    };
    document.getElementById('selectAll').addEventListener('change', (e) => { checks().forEach((c) => c.checked = e.target.checked); sync(); });
    checks().forEach((c) => c.addEventListener('change', sync));

    const modalEl = document.getElementById('attendanceModal');
    const modal = new bootstrap.Modal(modalEl);
    const status = document.getElementById('m_status');
    const toggleTimes = () => document.getElementById('m_times').classList.toggle('d-none', !['present', 'half_day'].includes(status.value));
    status.addEventListener('change', toggleTimes);

    document.querySelectorAll('.edit-btn').forEach((btn) => btn.addEventListener('click', () => {
        document.getElementById('m_staff_id').value = btn.dataset.staffId;
        document.getElementById('m_staff_name').textContent = btn.dataset.staffName;
        status.value = btn.dataset.status || 'present';
        document.getElementById('m_check_in').value = btn.dataset.checkIn || '';
        document.getElementById('m_check_out').value = btn.dataset.checkOut || '';
        document.getElementById('m_remarks').value = btn.dataset.remarks || '';
        toggleTimes();
        modal.show();
    }));

    document.querySelectorAll('.delete-btn').forEach((btn) => btn.addEventListener('click', () => {
        if (!confirm('Remove this attendance record?')) return;
        const form = document.getElementById('deleteForm');
        form.action = btn.dataset.url;
        form.submit();
    }));
})();
</script>
@endsection
