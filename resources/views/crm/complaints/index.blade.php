@extends('crm.layouts.master')

@section('content')
@use('App\Models\CustomerComplaint', 'C')
@php
    $active = collect(C::OPEN_STATUSES)->sum(fn ($s) => $counts[$s] ?? 0);
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Customer Complaints</h4>
            </div>
            <div>
                <a href="{{ route('complaints.create') }}" class="btn btn-primary"><i class="las la-plus"></i> New Complaint</a>
            </div>
        </div>

        {{-- Summary --}}
        <div class="row g-3 mb-3">
            @foreach ([
                ['Active', $active, 'danger', 'active'],
                ['Open', ($counts['open'] ?? 0) + ($counts['reopened'] ?? 0), 'warning', 'open'],
                ['In Progress', $counts['in_progress'] ?? 0, 'primary', 'in_progress'],
                ['On Hold', $counts['on_hold'] ?? 0, 'secondary', 'on_hold'],
                ['Resolved', $counts['resolved'] ?? 0, 'success', 'resolved'],
                ['Closed', $counts['closed'] ?? 0, 'dark', 'closed'],
            ] as [$label, $value, $tone, $key])
                <div class="col-6 col-md-4 col-xl-2">
                    <a href="{{ route('complaints.index', ['status' => $key]) }}" class="text-decoration-none">
                        <div class="card mb-0 h-100 {{ ($filters['status'] ?? null) === $key ? 'border border-'.$tone : '' }}">
                            <div class="card-body py-3">
                                <div class="text-muted small">{{ $label }}</div>
                                <div class="fs-22 fw-bold text-{{ $tone }}">{{ $value }}</div>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
        @if ($avgResolutionHours !== null)
            <div class="small text-muted mb-3"><i class="las la-clock"></i> Average resolution time: <strong>{{ $avgResolutionHours >= 24 ? round($avgResolutionHours / 24, 1).' days' : $avgResolutionHours.' hours' }}</strong></div>
        @endif

        <div class="card">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end mb-3">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Search</label>
                        <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Complaint no, subject, customer, phone">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active (not resolved)</option>
                            @foreach (C::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Priority</label>
                        <select name="priority" class="form-select">
                            <option value="">All</option>
                            @foreach (C::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected(($filters['priority'] ?? '') === $k)>{{ $v }}</option>@endforeach
                        </select>
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="escalated" value="1" id="escalatedOnly" @checked($filters['escalated'] ?? false)><label class="form-check-label small" for="escalatedOnly">Escalated only</label></div>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Category</label>
                        <select name="category" class="form-select">
                            <option value="">All</option>
                            @foreach (C::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Assigned To</label>
                        <select name="assigned_to" class="form-select">
                            <option value="">Anyone</option>
                            <option value="none" @selected(($filters['assigned_to'] ?? '') === 'none')>Unassigned</option>
                            @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(($filters['assigned_to'] ?? '') == $s->id)>{{ trim($s->first_name.' '.$s->last_name) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-1 d-flex gap-1">
                        <button class="btn btn-primary w-100" title="Apply filters"><i class="las la-filter"></i></button>
                        @if (array_filter($filters))<a href="{{ route('complaints.index') }}" class="btn btn-light" title="Clear"><i class="las la-times"></i></a>@endif
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Complaint No</th>
                                <th>Customer</th>
                                <th>Subject</th>
                                <th>Category</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Assigned To</th>
                                <th>Raised</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($complaints as $c)
                                <tr>
                                    <td class="fw-semibold"><a href="{{ route('complaints.show', $c) }}">{{ $c->complaint_no }}</a></td>
                                    <td>
                                        {{ trim(($c->customer->first_name ?? '').' '.($c->customer->last_name ?? '')) ?: 'Unknown' }}
                                        <div class="small text-muted">{{ $c->customer->phone ?? '' }}</div>
                                    </td>
                                    <td style="max-width: 260px;">{{ \Illuminate\Support\Str::limit($c->subject, 60) }}</td>
                                    <td>{{ C::CATEGORIES[$c->category] ?? $c->category }}</td>
                                    <td><span class="badge bg-{{ C::PRIORITY_COLORS[$c->priority] ?? 'secondary' }}">{{ C::PRIORITIES[$c->priority] ?? $c->priority }}</span>@if ($c->escalation_level) <span class="badge bg-danger" title="Escalated">L{{ $c->escalation_level }}</span>@endif</td>
                                    <td><span class="badge bg-{{ C::STATUS_COLORS[$c->status] ?? 'secondary' }}">{{ C::STATUSES[$c->status] ?? $c->status }}</span>@if ($c->isOverdue()) <span class="badge bg-danger-subtle text-danger" title="Past the time allowed for its priority">Overdue</span>@endif</td>
                                    <td>{{ $c->assignee ? trim($c->assignee->first_name.' '.$c->assignee->last_name) : '—' }}</td>
                                    <td class="small">{{ $c->created_at->format('d M Y') }}<div class="text-muted">{{ $c->created_at->diffForHumans() }}</div></td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('complaints.show', $c) }}" class="btn btn-sm btn-light" title="View"><i class="las la-eye"></i></a>
                                        <a href="{{ route('complaints.edit', $c) }}" class="btn btn-sm btn-light" title="Edit"><i class="las la-pen"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">No complaints found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $complaints->links() }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
