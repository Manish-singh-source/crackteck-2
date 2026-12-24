@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Access Restrictions by Role</h4>
            <p class="text-muted mb-0 fs-13">What each role can open, who has the role, and every attempt to open something the role does not allow. Change access on <a href="{{ route('roles.index') }}">Roles</a>.</p>
        </div>
    </div>

    <div class="row">
        @foreach ($roles as $role)
            <div class="col-md-2 col-sm-4"><div class="card mb-2"><div class="card-body py-2">
                <div class="fw-semibold">{{ $role->name }}</div>
                <div class="small text-muted">{{ $role->name === $superAdmin ? 'Everything (bypasses checks)' : $role->permissions->count().' permission(s)' }}</div>
                <div class="small">@forelse ($staffByRole[$role->id] ?? [] as $s)<span class="badge bg-light text-dark border">{{ $s->first_name }} {{ $s->last_name }}</span> @empty<span class="text-muted">No staff</span>@endforelse</div>
            </div></div></div>
        @endforeach
    </div>

    <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="card-title mb-0">Module access</h5>
            <div class="btn-group btn-group-sm">@foreach (array_keys($grouped) as $p)<a href="{{ route('access-restrictions.index', ['panel' => $p]) }}" class="btn {{ $panel === $p ? 'btn-primary' : 'btn-outline-primary' }}">{{ $p }}</a>@endforeach</div>
        </div>
        <div class="table-responsive" style="max-height:520px">
        <table class="table table-sm table-bordered align-middle small">
            <thead class="table-light" style="position:sticky;top:0"><tr><th>Module</th>@foreach ($roles as $role)<th class="text-center">{{ $role->name }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($matrix as $module => $byRole)
                <tr><td class="fw-semibold">{{ $module }}</td>
                    @foreach ($roles as $role)
                        @php $c = $byRole[$role->id]; @endphp
                        <td class="text-center {{ $c['all'] ? 'table-success' : ($c['actions'] ? 'table-warning' : 'text-muted') }}" title="{{ implode(', ', $c['actions']) }}">
                            {{ $c['all'] ? 'Full' : ($c['actions'] ? implode(', ', $c['actions']) : 'No access') }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <small class="text-muted">Green = every action of the module; yellow = some actions; grey = blocked (the menu item is hidden and the page returns "403 not allowed").</small>
    </div></div>

    <div class="card"><div class="card-body">
        <form class="row g-2 align-items-end mb-3" method="GET">
            <input type="hidden" name="panel" value="{{ $panel }}">
            <div class="col-md-3"><label class="form-label">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary">Apply</button></div>
        </form>
        <h5 class="card-title">Refused attempts ({{ $denials->count() }})</h5>
        @if ($topDenied->isNotEmpty())<div class="mb-2 small">Most refused: @foreach ($topDenied as $perm => $n)<span class="badge bg-danger-subtle text-danger">{{ $perm ?? '—' }} × {{ $n }}</span> @endforeach</div>@endif
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>When</th><th>Staff</th><th>Role(s)</th><th>Needed permission</th><th>Page / action</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($denials as $d)
                <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($d->created_at)->format('d M Y, h:i A') }}</td>
                    <td>@if ($d->staff_id)<a href="{{ route('access-restrictions.index', ['panel' => $panel, 'staff_id' => $d->staff_id]) }}">{{ $d->staff_name ?: '#'.$d->staff_id }}</a>@endif</td>
                    <td>{{ $d->roles ?: 'No role' }}</td><td><span class="badge bg-danger-subtle text-danger">{{ $d->permission }}</span></td>
                    <td class="small">{{ $d->method }} {{ $d->route_name }}<div class="text-muted text-truncate" style="max-width:360px">{{ $d->url }}</div></td><td class="small">{{ $d->ip }}</td></tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted">No refused attempts in this period.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div></div>
</div></div>
@endsection
