@extends('crm/layouts/master')

@php
    $Log = \App\Http\Controllers\ActivityLogController::class;

    $eventBadge = fn ($e) => match ($e) {
        'created' => 'bg-success',
        'updated' => 'bg-primary',
        'deleted' => 'bg-danger',
        'login' => 'bg-info',
        'logout' => 'bg-secondary',
        'login_failed' => 'bg-warning text-dark',
        default => 'bg-dark',
    };
    $show = fn ($v) => is_null($v) ? '—' : (is_bool($v) ? ($v ? 'true' : 'false') : (is_scalar($v) ? (string) $v : json_encode($v)));
@endphp

@section('content')
    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Activity Logs</h4>
                    <p class="text-muted mb-0 small">Every create, update, delete, login and logout done by staff and users.</p>
                </div>
            </div>

            {{-- Filters --}}
            <div class="card">
                <div class="card-body">
                    <form method="GET" action="{{ route('activity-logs.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Search</label>
                            <input type="search" name="search" value="{{ request('search') }}" class="form-control"
                                placeholder="Name, email, record, value...">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">User</label>
                            <select name="user" class="form-select">
                                <option value="">All users</option>
                                <option value="system" @selected(request('user') === 'system')>System</option>
                                @foreach ($users as $value => $label)
                                    <option value="{{ $value }}" @selected(request('user') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Action</label>
                            <select name="event" class="form-select">
                                <option value="">All actions</option>
                                @foreach ($events as $event)
                                    <option value="{{ $event }}" @selected(request('event') === $event)>{{ \Illuminate\Support\Str::headline($event) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Module</label>
                            <select name="module" class="form-select">
                                <option value="">All modules</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module }}" @selected(request('module') === $module)>{{ \Illuminate\Support\Str::headline($module) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small mb-1">From</label>
                            <input type="date" name="from" value="{{ request('from') }}" class="form-control">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small mb-1">To</label>
                            <input type="date" name="to" value="{{ request('to') }}" class="form-control">
                        </div>
                        <div class="col-md-1 d-flex gap-1">
                            <button type="submit" class="btn btn-primary w-100" title="Apply filters"><i class="mdi mdi-filter"></i></button>
                            <a href="{{ route('activity-logs.index') }}" class="btn btn-light w-100" title="Reset"><i class="mdi mdi-close"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-muted small">
                            {{ number_format($activities->total()) }} entries
                            @if ($activities->total())
                                · showing {{ $activities->firstItem() }}–{{ $activities->lastItem() }}
                            @endif
                        </span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-nowrap">Date & Time</th>
                                    <th>User</th>
                                    <th>Action</th>
                                    <th>Module / Record</th>
                                    <th>Description</th>
                                    <th>Changes</th>
                                    <th class="text-nowrap">IP / Source</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($activities as $activity)
                                    @php
                                        $props = $activity->properties ?? collect();
                                        $new = (array) ($props['attributes'] ?? []);
                                        $old = (array) ($props['old'] ?? []);
                                        $keys = array_unique(array_merge(array_keys($new), array_keys($old)));
                                        $role = $Log::causerRole($activity->causer);
                                    @endphp
                                    <tr>
                                        <td class="text-nowrap">
                                            {{ $activity->created_at->format('d M Y') }}<br>
                                            <small class="text-muted">{{ $activity->created_at->format('h:i:s A') }}</small>
                                        </td>
                                        <td>
                                            <div class="fw-medium">{{ $Log::causerName($activity->causer) }}</div>
                                            @if ($role)
                                                <small class="text-muted">{{ $role }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $eventBadge($activity->event) }}">
                                                {{ $activity->event ? \Illuminate\Support\Str::headline($activity->event) : 'Action' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div>{{ \Illuminate\Support\Str::headline($activity->log_name ?? '') }}</div>
                                            <small class="text-muted">{{ $Log::subjectLabel($activity) }}</small>
                                        </td>
                                        <td style="max-width: 260px">{{ $activity->description }}</td>
                                        <td style="min-width: 220px">
                                            @if ($keys)
                                                @php $collapseId = 'chg-' . $activity->id; @endphp
                                                <a class="small" data-bs-toggle="collapse" href="#{{ $collapseId }}" role="button">
                                                    {{ count($keys) }} field{{ count($keys) > 1 ? 's' : '' }}
                                                    <i class="mdi mdi-chevron-down"></i>
                                                </a>
                                                <div class="collapse mt-1" id="{{ $collapseId }}">
                                                    <table class="table table-sm table-bordered mb-0 small">
                                                        <tr class="table-light">
                                                            <th>Field</th>
                                                            @if ($old)<th>Old</th>@endif
                                                            @if ($new)<th>New</th>@endif
                                                        </tr>
                                                        @foreach ($keys as $key)
                                                            <tr>
                                                                <td class="text-nowrap">{{ \Illuminate\Support\Str::headline($key) }}</td>
                                                                @if ($old)<td class="text-danger text-break">{{ $show($old[$key] ?? null) }}</td>@endif
                                                                @if ($new)<td class="text-success text-break">{{ $show($new[$key] ?? null) }}</td>@endif
                                                            </tr>
                                                        @endforeach
                                                    </table>
                                                </div>
                                            @elseif ($props->has('login'))
                                                <small class="text-muted">Login: {{ $props['login'] }}</small>
                                            @else
                                                <small class="text-muted">—</small>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            {{ $props['ip'] ?? '—' }}<br>
                                            <small class="text-muted" title="{{ $props['user_agent'] ?? '' }}">
                                                {{ ucfirst($props['source'] ?? '') }}
                                                @if (!empty($props['method']))
                                                    · {{ $props['method'] }}
                                                @endif
                                            </small>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No activity logs found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        {{ $activities->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
