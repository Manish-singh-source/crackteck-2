@extends('crm.layouts.master')

@section('content')
@php
    $reasons = \App\Services\DeliveryAttemptService::REASONS;
    $badge = ['rescheduled' => 'bg-info-subtle text-info', 'return_requested' => 'bg-warning-subtle text-warning', 'return_approved' => 'bg-secondary-subtle text-secondary', 'return_rejected' => 'bg-danger-subtle text-danger', 'open' => 'bg-light text-dark'];
    $rate = ($delivered + $ordersFailed) > 0 ? round($ordersFailed * 100 / ($delivered + $ordersFailed), 1) : 0;
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">Failed Deliveries</h4>
            <p class="text-muted mb-0 fs-13">Every delivery attempt that did not reach the customer, what happened next (rescheduled or returned), and returns waiting for approval.</p></div>
        @canroute('delivery.order')<a href="{{ route('delivery.order') }}" class="btn btn-light btn-sm">Delivery board</a>@endcanroute
    </div>
    @include('crm.partials.flash')
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @if ($pending->isNotEmpty())
        <div class="card border-warning"><div class="card-header bg-warning-subtle"><h5 class="card-title mb-0">Returns waiting for approval ({{ $pending->count() }})</h5></div>
            <div class="card-body table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Requested</th><th>Order</th><th>Customer</th><th>Delivery person</th><th>Reason</th><th style="width:38%">Decision</th></tr></thead>
                <tbody>@foreach ($pending as $p)
                    <tr><td>{{ \Carbon\Carbon::parse($p->attempted_at)->format('d M, h:i A') }}</td>
                        <td>@canroute('order.view')<a href="{{ route('order.view', $p->order_id) }}">{{ $p->order_number }}</a>@else{{ $p->order_number }}@endcanroute<div class="small text-muted">₹{{ number_format($p->total_amount, 2) }}</div></td>
                        <td>{{ trim($p->c_first.' '.$p->c_last) }}<div class="small text-muted">{{ $p->c_phone }}</div></td>
                        <td>{{ trim($p->s_first.' '.$p->s_last) ?: 'Office' }}</td>
                        <td>{{ $reasons[$p->reason] ?? $p->reason }}@if ($p->notes)<div class="small text-muted">{{ $p->notes }}</div>@endif</td>
                        <td>@canroute('delivery.attempt-review')
                            <form method="POST" action="{{ route('delivery.attempt-review', $p->id) }}" class="d-flex gap-1">@csrf
                                <input name="review_note" class="form-control form-control-sm" maxlength="500" placeholder="Note (required to reject)">
                                <button name="decision" value="approve" class="btn btn-sm btn-success text-nowrap">Approve return</button>
                                <button name="decision" value="reject" class="btn btn-sm btn-outline-danger">Reject</button>
                            </form>@endcanroute</td></tr>
                @endforeach</tbody></table></div></div>
    @endif

    <form class="card card-body mb-3" method="GET">
        <div class="row g-2 align-items-end">
            <div class="col-md-2"><label class="form-label">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control"></div>
            <div class="col-md-2"><label class="form-label">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control"></div>
            <div class="col-md-2"><label class="form-label">Outcome</label><select name="status" class="form-select"><option value="">All</option>@foreach (['rescheduled', 'return_requested', 'return_approved', 'return_rejected'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Reason</label><select name="reason" class="form-select"><option value="">All</option>@foreach ($reasons as $k => $v)<option value="{{ $k }}" @selected(request('reason') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Person</label><select name="staff_id" class="form-select"><option value="">All</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(request('staff_id') == $s->id)>{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach</select></div>
            <div class="col-md-2"><button class="btn btn-primary">Apply</button> <a class="btn btn-outline-primary" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><i class="mdi mdi-download"></i></a></div>
        </div>
    </form>

    <div class="row g-2 mb-3">
        @foreach ([['Failed attempts', $rows->count()], ['Orders affected', $ordersFailed], ['Delivered in period', $delivered], ['Failure rate', $rate.'%']] as [$l, $v])
            <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-4 fw-semibold">{{ $v }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-8"><div class="card"><div class="card-body table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>When</th><th>Order</th><th>Customer</th><th>Person</th><th>Reason</th><th>Outcome</th></tr></thead>
                <tbody>@forelse ($rows as $r)
                    <tr><td>{{ \Carbon\Carbon::parse($r->attempted_at)->format('d M Y, h:i A') }}<div class="small text-muted">{{ $r->source === 'app' ? 'App' : 'Office' }}</div></td>
                        <td>@canroute('order.view')<a href="{{ route('order.view', $r->order_id) }}">{{ $r->order_number }}</a>@else{{ $r->order_number }}@endcanroute</td>
                        <td>{{ trim($r->c_first.' '.$r->c_last) }}</td>
                        <td>{{ trim($r->s_first.' '.$r->s_last) ?: '—' }}</td>
                        <td>{{ $reasons[$r->reason] ?? $r->reason }}@if ($r->notes)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($r->notes, 60) }}</div>@endif</td>
                        <td><span class="badge {{ $badge[$r->status] ?? 'bg-light' }}">{{ ucwords(str_replace('_', ' ', $r->status)) }}</span>
                            @if ($r->rescheduled_to)<div class="small">to {{ \Carbon\Carbon::parse($r->rescheduled_to)->format('d M Y') }}</div>@endif
                            @if ($r->reviewed_at)<div class="small text-muted">{{ trim($r->r_first.' '.$r->r_last) }}{{ $r->review_note ? ': '.\Illuminate\Support\Str::limit($r->review_note, 40) : '' }}</div>@endif</td></tr>
                @empty<tr><td colspan="6" class="text-center text-muted">No failed delivery in this period.</td></tr>@endforelse</tbody>
            </table>
        </div></div></div>
        <div class="col-lg-4">
            <div class="card"><div class="card-body"><h6 class="fw-semibold">By reason</h6>
                @forelse ($byReason as $k => $n)<div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $reasons[$k] ?? $k }}</span><strong>{{ $n }}</strong></div>@empty<div class="small text-muted">—</div>@endforelse
            </div></div>
            <div class="card"><div class="card-body"><h6 class="fw-semibold">By delivery person</h6>
                @forelse ($byStaff as $k => $n)<div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $k }}</span><strong>{{ $n }}</strong></div>@empty<div class="small text-muted">—</div>@endforelse
            </div></div>
        </div>
    </div>
</div></div>
@endsection
