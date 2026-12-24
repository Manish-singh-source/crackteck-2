{{-- Rows 8-11, 161: alert counts on the dashboard; each tile opens the Alerts page. --}}
@canroute('alerts.index')
@php $dashAlerts = app(\App\Services\AlertCenterService::class)->all(); @endphp
<div class="row g-2 mb-4">
    @foreach (\App\Services\AlertCenterService::TYPES as $k => [$label, $icon])
        @php $n = $dashAlerts[$k]->count(); $crit = $dashAlerts[$k]->where('severity', 'danger')->count(); @endphp
        <div class="col-md-3">
            <a href="{{ route('alerts.index', ['type' => $k]) }}" class="text-decoration-none">
                <div class="card mb-0 border-{{ $crit ? 'danger' : ($n ? 'warning' : 'light') }}"><div class="card-body py-2 d-flex align-items-center gap-3">
                    <i class="mdi {{ $icon }} fs-3 text-{{ $crit ? 'danger' : ($n ? 'warning' : 'success') }}"></i>
                    <div><div class="small text-muted">{{ $label }} alerts</div><div class="fw-semibold fs-5">{{ $n }}@if ($crit) <small class="text-danger fs-6">· {{ $crit }} urgent</small>@endif</div></div>
                </div></div>
            </a>
        </div>
    @endforeach
</div>
@endcanroute
