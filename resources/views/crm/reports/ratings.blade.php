@extends('crm.layouts.master')

@section('content')
@php $stars = fn ($n) => str_repeat('★', (int) $n).str_repeat('☆', 5 - (int) $n); $max = max(1, $dist->max()); @endphp
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">Customer Rating Report</h4>
        <p class="text-muted mb-0 fs-13">Ratings customers gave after service, by engineer and month; low ratings with any complaint raised from them.</p></div>

    <form class="card card-body mb-3" method="GET"><div class="row g-2 align-items-end">
        <div class="col-md-2"><label class="form-label">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control"></div>
        <div class="col-md-2"><label class="form-label">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Engineer</label><select name="engineer_id" class="form-select"><option value="">All</option>@foreach ($engineers as $e)<option value="{{ $e->id }}" @selected(request('engineer_id') == $e->id)>{{ $e->first_name }} {{ $e->last_name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Service</label><select name="service_type" class="form-select"><option value="">All</option><option value="quick_service" @selected(request('service_type') === 'quick_service')>Quick service</option><option value="amc" @selected(request('service_type') === 'amc')>AMC</option></select></div>
        <div class="col-md-3"><button class="btn btn-primary">Apply</button> <a class="btn btn-outline-primary" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><i class="mdi mdi-download"></i> CSV</a></div>
    </div></form>

    <div class="row g-2 mb-3">
        <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">Average rating</div><div class="fs-4 fw-semibold">{{ $avg ?? '—' }} <span class="text-warning fs-6">{{ $avg ? $stars(round($avg)) : '' }}</span></div></div></div></div>
        <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">Ratings</div><div class="fs-4 fw-semibold">{{ $rows->count() }}</div></div></div></div>
        <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">Satisfied (4–5★)</div><div class="fs-4 fw-semibold">{{ $csat === null ? '—' : $csat.'%' }}</div></div></div></div>
        <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">Low ratings (1–2★)</div><div class="fs-4 fw-semibold text-danger">{{ $low->count() }}</div></div></div></div>
    </div>

    <div class="row">
        <div class="col-lg-4"><div class="card"><div class="card-body">
            <h6 class="fw-semibold">Distribution</h6>
            @foreach ($dist as $s => $n)<div class="d-flex align-items-center gap-2 small mb-1"><span class="text-warning" style="width:70px">{{ $stars($s) }}</span><div class="progress flex-grow-1" style="height:8px"><div class="progress-bar bg-warning" style="width:{{ $n * 100 / $max }}%"></div></div><span style="width:24px" class="text-end">{{ $n }}</span></div>@endforeach
            <h6 class="fw-semibold mt-3">By month</h6>
            @forelse ($byMonth as $m)<div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $m['month'] }}</span><span>{{ $m['avg'] }}★ · {{ $m['count'] }}</span></div>@empty<div class="small text-muted">—</div>@endforelse
        </div></div></div>
        <div class="col-lg-8">
            <div class="card"><div class="card-body table-responsive"><h6 class="fw-semibold">By engineer</h6>
                <table class="table table-sm"><thead><tr><th>Engineer</th><th class="text-end">Ratings</th><th class="text-end">Average</th><th class="text-end">Low (1–2★)</th></tr></thead>
                    <tbody>@forelse ($byEngineer as $e)<tr><td>{{ $e['name'] }}</td><td class="text-end">{{ $e['count'] }}</td><td class="text-end fw-semibold {{ $e['avg'] < 3 ? 'text-danger' : '' }}">{{ $e['avg'] }}</td><td class="text-end">{{ $e['low'] }}</td></tr>@empty<tr><td colspan="4" class="text-muted">—</td></tr>@endforelse</tbody></table></div></div>
            <div class="card"><div class="card-body table-responsive"><h6 class="fw-semibold">All ratings</h6>
                <table class="table table-sm align-middle"><thead><tr><th>Date</th><th>Case</th><th>Customer</th><th>Engineer</th><th>Rating</th><th>Comment</th><th>Complaint</th></tr></thead>
                    <tbody>@forelse ($rows as $r)
                        <tr class="{{ $r->rating <= 2 ? 'table-danger' : '' }}"><td class="small">{{ \Carbon\Carbon::parse($r->created_at)->format('d M Y') }}</td>
                            <td class="small">{{ $r->request_id ?? '#'.$r->service_id }}<div class="text-muted">{{ $r->service_type === 'amc' ? 'AMC' : 'Quick service' }}</div></td>
                            <td>{{ trim($r->first_name.' '.$r->last_name) }}</td><td>{{ trim($r->e_first.' '.$r->e_last) ?: '—' }}</td>
                            <td class="text-warning text-nowrap">{{ $stars($r->rating) }}</td><td class="small">{{ $r->comments }}</td>
                            <td class="small">{{ $r->complaint_no ?: ($r->rating <= 2 ? 'None raised' : '') }}</td></tr>
                    @empty<tr><td colspan="7" class="text-center text-muted">No ratings in this period.</td></tr>@endforelse</tbody></table></div></div>
        </div>
    </div>
</div></div>
@endsection
