@extends('crm.layouts.master')

@section('content')
@php
    $badge = ['pending' => 'bg-warning text-dark', 'acknowledged' => 'bg-info', 'in_progress' => 'bg-primary', 'completed' => 'bg-success', 'cancelled' => 'bg-secondary'];
    $labels = ['pending' => 'Pending', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">Sales → Operations Handover</h4>
            <p class="text-muted mb-0 fs-13">Every accepted quotation creates a handover automatically. Operations acknowledges it, works through the checklist and completes it.</p></div>
        @canroute('handovers.store')<button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#hoNew"><i class="mdi mdi-plus"></i> Manual handover</button>@endcanroute
    </div>
    @include('crm.partials.flash')
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @canroute('handovers.store')
    <form method="POST" action="{{ route('handovers.store') }}" class="collapse card card-body mb-3" id="hoNew">@csrf
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label small">From accepted quotation</label><select name="quotation_id" class="form-select form-select-sm"><option value="">— none (manual) —</option>@foreach ($quotes as $q)<option value="{{ $q->id }}">{{ $q->quote_number }} · ₹{{ number_format($q->total_amount, 2) }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label small">Customer (manual)</label><select name="customer_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->first_name }} {{ $c->last_name }} ({{ $c->phone }})</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Type</label><select name="handover_type" class="form-select form-select-sm"><option value="product">Product</option><option value="amc">AMC</option><option value="service">Service</option></select></div>
            <div class="col-md-2"><label class="form-label small">Target date</label><input type="date" name="target_date" min="{{ today()->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-6"><label class="form-label small">What was sold (manual)</label><textarea name="scope" rows="2" class="form-control form-control-sm"></textarea></div>
            <div class="col-md-4"><label class="form-label small">Customer expectations</label><textarea name="customer_expectations" rows="2" class="form-control form-control-sm"></textarea></div>
            <div class="col-md-2"><label class="form-label small">Ops owner</label><select name="ops_staff_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($staff as $s)<option value="{{ $s->id }}">{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach</select></div>
        </div>
        <div class="text-end mt-2"><button class="btn btn-primary btn-sm">Create handover</button></div>
    </form>
    @endcanroute

    <div class="d-flex gap-2 mb-2 flex-wrap">
        <a href="{{ route('handovers.index') }}" class="btn btn-sm {{ ! $status ? 'btn-primary' : 'btn-light' }}">Open</a>
        @foreach ($labels as $k => $l)<a href="{{ route('handovers.index', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-light' }}">{{ $l }} ({{ $counts[$k] ?? 0 }})</a>@endforeach
    </div>

    @forelse ($rows as $h)
        @php $checklist = json_decode((string) $h->checklist, true) ?: []; $done = collect($checklist)->where('done', true)->count(); $late = $h->target_date && ! in_array($h->status, ['completed', 'cancelled']) && \Carbon\Carbon::parse($h->target_date)->lt(today()); @endphp
        <div class="card mb-2"><div class="card-body">
            <div class="d-flex justify-content-between flex-wrap gap-2">
                <div><span class="fw-semibold">{{ $h->handover_number }}</span> <span class="badge {{ $badge[$h->status] }}">{{ $labels[$h->status] }}</span> <span class="badge bg-light text-dark">{{ ucfirst($h->handover_type) }}</span>
                    @if ($h->quote_number) · @canroute('quotation.view')<a href="{{ route('quotation.view', $h->quotation_id) }}">{{ $h->quote_number }}</a>@else{{ $h->quote_number }}@endcanroute @endif
                    <div class="small text-muted">{{ trim($h->first_name.' '.$h->last_name) }} {{ $h->phone }} · Sales: {{ trim($h->s_first.' '.$h->s_last) ?: '—' }} · Ops: {{ trim($h->o_first.' '.$h->o_last) ?: 'unassigned' }}</div></div>
                <div class="text-end small">Target <span class="{{ $late ? 'text-danger fw-semibold' : '' }}">{{ $h->target_date ? \Carbon\Carbon::parse($h->target_date)->format('d M Y') : '—' }}{{ $late ? ' (late)' : '' }}</span><br>Checklist {{ $done }}/{{ count($checklist) }}</div>
            </div>
            <div class="row mt-2 small">
                <div class="col-md-5"><div class="text-muted">Scope</div><div style="white-space:pre-line">{{ $h->scope }}</div>@if ($h->customer_expectations)<div class="text-muted mt-1">Customer expects</div><div>{{ $h->customer_expectations }}</div>@endif</div>
                <div class="col-md-7">
                    @canroute('handovers.update')
                    <form method="POST" action="{{ route('handovers.update', $h->id) }}">@csrf @method('PUT')
                        <div class="mb-1">@foreach ($checklist as $i => $c)<label class="d-block"><input type="checkbox" name="done[]" value="{{ $i }}" @checked($c['done']) @disabled(in_array($h->status, ['completed', 'cancelled']))> {{ $c['item'] }}</label>@endforeach</div>
                        <div class="d-flex gap-1 mb-1">
                            <select name="ops_staff_id" class="form-select form-select-sm"><option value="">Ops owner…</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected($h->ops_staff_id == $s->id)>{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach</select>
                            <input name="ops_reference" class="form-control form-control-sm" value="{{ $h->ops_reference }}" placeholder="Ops reference (AMC / case / order no.)">
                        </div>
                        <input name="ops_notes" class="form-control form-control-sm mb-1" value="{{ $h->ops_notes }}" placeholder="Ops notes (required to cancel)">
                        @unless (in_array($h->status, ['completed', 'cancelled']))
                            <div class="d-flex gap-1 flex-wrap">
                                <button name="step" value="save" class="btn btn-sm btn-light">Save</button>
                                @if ($h->status === 'pending')<button name="step" value="acknowledge" class="btn btn-sm btn-info">Acknowledge</button>@endif
                                @if (in_array($h->status, ['pending', 'acknowledged']))<button name="step" value="start" class="btn btn-sm btn-primary">Start</button>@endif
                                @if (in_array($h->status, ['acknowledged', 'in_progress']))<button name="step" value="complete" class="btn btn-sm btn-success">Complete</button>@endif
                                <button name="step" value="cancel" class="btn btn-sm btn-outline-danger ms-auto">Cancel</button>
                            </div>
                        @endunless
                    </form>
                    @endcanroute
                </div>
            </div>
        </div></div>
    @empty
        <div class="card card-body text-center text-muted">No handovers here.</div>
    @endforelse
</div></div>
@endsection
