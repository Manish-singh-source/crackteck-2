@extends('crm/layouts/master')

@section('content')
    @php
        $statusMeta = [
            'scheduled' => ['Scheduled', 'warning'],
            'in_progress' => ['In Progress', 'info'],
            'completed' => ['Completed', 'success'],
            'missed' => ['Missed', 'danger'],
        ];
        $active = request('status');
    @endphp
    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">AMC Visit Schedule</h4>
                    <p class="text-muted mb-0 small">Every planned maintenance visit of every AMC contract: who is assigned, whether it is done, and its maintenance report.</p>
                </div>
            </div>

            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            {{-- Summary tiles: each opens the board filtered to that group --}}
            <div class="row g-3 mb-3">
                @foreach ([
                    'this_quarter' => ['This Quarter', 'primary', ['from' => now()->startOfQuarter()->toDateString(), 'to' => now()->endOfQuarter()->toDateString()]],
                    'scheduled' => ['Scheduled', 'warning', ['status' => 'scheduled']],
                    'in_progress' => ['In Progress', 'info', ['status' => 'in_progress']],
                    'completed' => ['Completed', 'success', ['status' => 'completed']],
                    'overdue' => ['Overdue', 'danger', ['status' => 'overdue']],
                ] as $key => [$label, $color, $params])
                    <div class="col">
                        <a href="{{ route('amc-services.index', $params) }}" class="card mb-0 text-decoration-none h-100">
                            <div class="card-body py-3">
                                <div class="text-muted small">{{ $label }}</div>
                                <div class="fs-22 fw-semibold text-{{ $color }}">{{ $counts[$key] }}</div>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="card">
                <div class="card-body">
                    <form method="GET" action="{{ route('amc-services.index') }}" class="row g-2 align-items-end mb-3">
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Search</label>
                            <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="AMC ID, customer or phone">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Status</label>
                            <select name="status" class="form-select">
                                <option value="">All</option>
                                @foreach ($statusMeta as $value => [$label])
                                    <option value="{{ $value }}" @selected($active === $value)>{{ $label }}</option>
                                @endforeach
                                <option value="overdue" @selected($active === 'overdue')>Overdue</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Engineer</label>
                            <select name="engineer_id" class="form-select">
                                <option value="">All</option>
                                @foreach ($engineers as $engineer)
                                    <option value="{{ $engineer->id }}" @selected(request('engineer_id') == $engineer->id)>{{ $engineer->first_name }} {{ $engineer->last_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">From</label>
                            <input type="date" name="from" value="{{ request('from') }}" class="form-control">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">To</label>
                            <input type="date" name="to" value="{{ request('to') }}" class="form-control">
                        </div>
                        <div class="col-md-1 d-flex gap-1">
                            <button class="btn btn-primary w-100" type="submit">Filter</button>
                        </div>
                        @if (request()->query())
                            <div class="col-12"><a href="{{ route('amc-services.index') }}" class="small">Clear filters</a></div>
                        @endif
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Scheduled</th>
                                    <th>AMC / Customer</th>
                                    <th>Plan</th>
                                    <th>Visit</th>
                                    <th>Engineer</th>
                                    <th>Status</th>
                                    <th>Maintenance Report</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($visits as $visit)
                                    @php
                                        $amc = $visit->amc;
                                        $engineer = $visit->activeAssignment?->engineer ?? $visit->remoteSupportJob?->engineer;
                                        $isOverdue = in_array($visit->status, ['scheduled', 'in_progress']) && $visit->scheduled_at && \Carbon\Carbon::parse($visit->scheduled_at)->lt(today());
                                        [$statusLabel, $statusColor] = $statusMeta[$visit->status] ?? [ucfirst((string) $visit->status), 'secondary'];
                                    @endphp
                                    <tr>
                                        <td>
                                            {{ $visit->scheduled_at ? \Carbon\Carbon::parse($visit->scheduled_at)->format('d M Y') : 'N/A' }}
                                            @if ($isOverdue)
                                                <div><span class="badge bg-danger-subtle text-danger">Overdue</span></div>
                                            @endif
                                            @if ($visit->rescheduled_at)
                                                <div class="text-muted small">was {{ \Carbon\Carbon::parse($visit->rescheduled_at)->format('d M Y') }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('amcs-request.view', $amc->id) }}" class="fw-semibold">{{ $amc->request_id }}</a>
                                            <div class="small">{{ $amc->customer?->first_name }} {{ $amc->customer?->last_name }}</div>
                                            <div class="text-muted small">{{ $amc->customer?->phone }}</div>
                                        </td>
                                        <td>
                                            {{ $amc->amcPlan?->plan_name ?? 'N/A' }}
                                            <div class="text-muted small">{{ ucfirst($amc->amc_type ?? 'onsite') }}</div>
                                        </td>
                                        <td>{{ $visit->visits_count }} of {{ $amc->amcPlan?->total_visits ?? '?' }}</td>
                                        <td>
                                            @if ($engineer)
                                                {{ $engineer->first_name }} {{ $engineer->last_name }}
                                                <div class="text-muted small">{{ $visit->remoteSupportJob && ! $visit->activeAssignment ? 'Remote' : 'Onsite' }}</div>
                                            @else
                                                <span class="text-muted">Not assigned</span>
                                            @endif
                                        </td>
                                        <td><span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }}">{{ $statusLabel }}</span>
                                            @if ($visit->completed_at)
                                                <div class="text-muted small">{{ \Carbon\Carbon::parse($visit->completed_at)->format('d M Y') }}</div>
                                            @endif
                                        </td>
                                        <td style="max-width: 260px; white-space: normal;">
                                            @if ($visit->report)
                                                <span class="small">{{ \Illuminate\Support\Str::limit($visit->report, 90) }}</span>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('amcs-request.view', $amc->id) }}#amc-visits" class="btn btn-sm btn-outline-primary">Manage</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">No AMC visits match these filters.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $visits->links() }}
                </div>
            </div>
        </div>
    </div>
@endsection
