@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Alerts</h4>
            <p class="text-muted mb-0 fs-13">Stock ageing (over {{ \App\Services\AlertCenterService::AGEING_WARN_DAYS }} days), warranties ending within {{ \App\Services\AlertCenterService::WARRANTY_DAYS }} days, vendor payments due within {{ \App\Services\AlertCenterService::CREDITOR_DAYS }} days, AMCs to renew within {{ \App\Services\AlertCenterService::AMC_DAYS }} days. Staff get each alert once as a notification every morning (09:05).</p>
        </div>
        @canroute('alerts.run')
        <form method="POST" action="{{ route('alerts.run') }}">@csrf<button class="btn btn-primary btn-sm"><i class="mdi mdi-bell-ring"></i> Send new alerts now</button></form>
        @endcanroute
    </div>

    @include('crm.partials.flash')

    <div class="row g-2 mb-3">
        @foreach (\App\Services\AlertCenterService::TYPES as $k => [$label, $icon])
            @php $n = $alerts[$k]->count(); $crit = $alerts[$k]->where('severity', 'danger')->count(); @endphp
            <div class="col-md-3">
                <a href="{{ route('alerts.index', ['type' => $k]) }}" class="text-decoration-none">
                    <div class="card mb-0 {{ $type === $k ? 'border-primary' : '' }}"><div class="card-body py-2 d-flex align-items-center gap-3">
                        <i class="mdi {{ $icon }} fs-2 text-{{ $crit ? 'danger' : ($n ? 'warning' : 'success') }}"></i>
                        <div><div class="small text-muted">{{ $label }}</div><div class="fs-4 fw-semibold">{{ $n }} @if ($crit)<small class="fs-6 text-danger">({{ $crit }} urgent)</small>@endif</div></div>
                    </div></div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card"><div class="card-body table-responsive">
        <h5 class="card-title">{{ \App\Services\AlertCenterService::TYPES[$type][0] }}</h5>
        <table class="table table-sm align-middle">
            <thead><tr><th></th><th>Item</th><th>Alert</th><th>Date</th><th>Notified</th><th></th></tr></thead>
            <tbody>
            @forelse ($alerts[$type] as $a)
                <tr>
                    <td><span class="badge bg-{{ $a['severity'] }}">{{ $a['severity'] === 'danger' ? 'Urgent' : 'Soon' }}</span></td>
                    <td class="fw-semibold">{{ $a['title'] }}</td>
                    <td>{{ $a['message'] }}</td>
                    <td class="text-nowrap">{{ $a['date']?->format('d M Y') }}</td>
                    <td class="small text-nowrap">{{ isset($sent[$a['key']]) ? \Carbon\Carbon::parse($sent[$a['key']])->format('d M, h:i A') : 'Not yet' }}</td>
                    <td><a href="{{ $a['url'] }}" class="btn btn-sm btn-light">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted">No {{ strtolower(\App\Services\AlertCenterService::TYPES[$type][0]) }} alerts right now.</td></tr>
            @endforelse
            </tbody>
        </table>
        <small class="text-muted">Last alert sent: {{ $lastRun ? \Carbon\Carbon::parse($lastRun)->format('d M Y, h:i A') : 'never' }}.</small>
    </div></div>
</div></div>
@endsection
