@extends('crm.layouts.master')

@section('content')
@php $money = fn ($v) => '₹'.number_format((float) $v, 2); @endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">Penalties</h4>
            <p class="text-muted mb-0 fs-13">Penalties recorded against field staff (late visits, SLA breaches, repeat complaints…), with the report by person and reason. A waiver needs a second person.</p></div>
        <a class="btn btn-outline-primary btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><i class="mdi mdi-download"></i> CSV</a>
    </div>
    @include('crm.partials.flash')
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @canroute('penalties.store')
    <form method="POST" action="{{ route('penalties.store') }}" class="card card-body mb-3">@csrf
        <h6 class="fw-semibold">Record penalty</h6>
        <div class="row g-2">
            <div class="col-md-3"><select name="staff_id" class="form-select form-select-sm" required><option value="">Staff…</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(old('staff_id') == $s->id)>{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach</select></div>
            <div class="col-md-3"><select name="reason_type" class="form-select form-select-sm" required>@foreach ($reasons as $k => $v)<option value="{{ $k }}" @selected(old('reason_type') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><input type="date" name="penalty_date" class="form-control form-control-sm" max="{{ today()->toDateString() }}" value="{{ old('penalty_date', today()->toDateString()) }}" required></div>
            <div class="col-md-2"><input type="number" name="amount" step="0.01" min="1" class="form-control form-control-sm" placeholder="Amount ₹" value="{{ old('amount') }}" required></div>
            <div class="col-md-2"><select name="service_request_id" class="form-select form-select-sm"><option value="">Case (optional)</option>@foreach ($cases as $c)<option value="{{ $c->id }}" @selected(old('service_request_id') == $c->id)>{{ $c->request_id }}</option>@endforeach</select></div>
            <div class="col-md-3"><select name="complaint_id" class="form-select form-select-sm"><option value="">Complaint (optional)</option>@foreach ($complaints as $c)<option value="{{ $c->id }}" @selected(old('complaint_id') == $c->id)>{{ $c->complaint_no }} – {{ \Illuminate\Support\Str::limit($c->subject, 30) }}</option>@endforeach</select></div>
            <div class="col-md-7"><input name="notes" class="form-control form-control-sm" maxlength="1000" placeholder="What happened (required)" value="{{ old('notes') }}" required></div>
            <div class="col-md-2"><button class="btn btn-sm btn-danger w-100">Record</button></div>
        </div>
    </form>
    @endcanroute

    <form class="d-flex gap-2 mb-3 flex-wrap" method="GET">
        <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm" style="width:auto">
        <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm" style="width:auto">
        <select name="staff_id" class="form-select form-select-sm" style="width:auto"><option value="">All staff</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(request('staff_id') == $s->id)>{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach</select>
        <select name="reason_type" class="form-select form-select-sm" style="width:auto"><option value="">All reasons</option>@foreach ($reasons as $k => $v)<option value="{{ $k }}" @selected(request('reason_type') === $k)>{{ $v }}</option>@endforeach</select>
        <select name="status" class="form-select form-select-sm" style="width:auto"><option value="">Applied & waived</option><option value="applied" @selected(request('status') === 'applied')>Applied</option><option value="waived" @selected(request('status') === 'waived')>Waived</option></select>
        <button class="btn btn-sm btn-light">Filter</button>
    </form>

    <div class="row g-2 mb-3">
        @foreach ([['Penalties applied', $applied->count()], ['Amount applied', $money($applied->sum('amount'))], ['Waived', $money($rows->where('status', 'waived')->sum('amount'))], ['Staff penalised', $applied->pluck('staff_id')->unique()->count()]] as [$l, $v])
            <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-4 fw-semibold">{{ $v }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-4">
            <div class="card"><div class="card-body"><h6 class="fw-semibold">By staff</h6>
                @forelse ($byStaff as $s)<div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $s['name'] }} <span class="text-muted">{{ str_replace('_', ' ', $s['role']) }}</span></span><span><strong>{{ $money($s['amount']) }}</strong> ({{ $s['count'] }}){{ $s['waived'] ? ' · waived '.$money($s['waived']) : '' }}</span></div>@empty<div class="small text-muted">—</div>@endforelse
            </div></div>
            <div class="card"><div class="card-body"><h6 class="fw-semibold">By reason</h6>
                @forelse ($byReason as $k => $r)<div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $reasons[$k] ?? $k }}</span><span>{{ $money($r['amount']) }} ({{ $r['count'] }})</span></div>@empty<div class="small text-muted">—</div>@endforelse
            </div></div>
        </div>
        <div class="col-lg-8"><div class="card"><div class="card-body table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Date</th><th>Staff</th><th>Reason</th><th>Linked to</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                <tbody>@forelse ($rows as $p)
                    <tr class="{{ $p->status === 'waived' ? 'text-muted' : '' }}"><td>{{ \Carbon\Carbon::parse($p->penalty_date)->format('d M Y') }}</td>
                        <td>{{ trim($p->first_name.' '.$p->last_name) }}</td>
                        <td>{{ $reasons[$p->reason_type] ?? $p->reason_type }}<div class="small text-muted">{{ $p->notes }} · by {{ $p->c_first }}</div></td>
                        <td class="small">{{ $p->request_id }} {{ $p->complaint_no }}</td>
                        <td class="text-end {{ $p->status === 'waived' ? 'text-decoration-line-through' : 'fw-semibold' }}">{{ $money($p->amount) }}</td>
                        <td>@if ($p->status === 'waived')<span class="badge bg-secondary">Waived</span><div class="small">{{ $p->w_first }}: {{ $p->waive_reason }}</div>
                            @else<span class="badge bg-danger">Applied</span>
                                @canroute('penalties.waive')<form method="POST" action="{{ route('penalties.waive', $p->id) }}" class="d-flex gap-1 mt-1">@csrf<input name="waive_reason" class="form-control form-control-sm" placeholder="Reason" required minlength="5"><button class="btn btn-sm btn-outline-secondary">Waive</button></form>@endcanroute
                            @endif</td></tr>
                @empty<tr><td colspan="6" class="text-center text-muted">No penalties in this period.</td></tr>@endforelse</tbody>
            </table>
        </div></div></div>
    </div>
</div></div>
@endsection
