@extends('crm.layouts.master')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $who = fn ($a) => trim(($a->customer->first_name ?? '').' '.($a->customer->last_name ?? ''));
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">AMC Reports</h4>
            <p class="text-muted mb-0 fs-13">Contracts, devices covered, visits done against plan, tickets and billing; and which AMCs are up for renewal.</p></div>
        <div>
            @canroute('amc-invoices.index')<a href="{{ route('amc-invoices.index') }}" class="btn btn-light btn-sm">AMC invoices</a>@endcanroute
            <a class="btn btn-outline-primary btn-sm" href="{{ route('amc-reports.index', ['tab' => $tab, 'days' => $window, 'export' => 'csv']) }}"><i class="mdi mdi-download"></i> CSV</a>
        </div>
    </div>

    <ul class="nav nav-tabs">
        <li class="nav-item"><a class="nav-link {{ $tab === 'amc' ? 'active' : '' }}" href="{{ route('amc-reports.index') }}">AMC report</a></li>
        <li class="nav-item"><a class="nav-link {{ $tab === 'renewals' ? 'active' : '' }}" href="{{ route('amc-reports.index', ['tab' => 'renewals', 'days' => $window]) }}">Renewal report ({{ $due->count() + $expired->count() }})</a></li>
    </ul>
    <div class="card border-top-0 rounded-top-0"><div class="card-body">
    @if ($tab === 'amc')
        <div class="row g-2 mb-3">
            @foreach ([['Active AMCs', $summary['active']], ['Devices covered', $summary['devices']], ['Contract value', $money($summary['value'])], ['Invoiced / collected', $money($summary['billed']).' / '.$money($summary['paid'])], ['Visits done', $summary['visits_done'].' of '.$summary['visits_total']], ['Visits overdue / missed', $summary['visits_missed']], ['Open tickets', $summary['tickets_open']]] as [$l, $v])
                <div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">{{ $l }}</div><div class="fs-5 fw-semibold">{{ $v }}</div></div></div>
            @endforeach
        </div>
        <div class="row">
            <div class="col-md-6"><h6 class="fw-semibold">By plan (active)</h6>
                <table class="table table-sm"><thead><tr><th>Plan</th><th class="text-end">AMCs</th><th class="text-end">Devices</th><th class="text-end">Value</th></tr></thead>
                    <tbody>@forelse ($byPlan as $p => $v)<tr><td>{{ $p }}</td><td class="text-end">{{ $v['count'] }}</td><td class="text-end">{{ $v['devices'] }}</td><td class="text-end">{{ $money($v['value']) }}</td></tr>@empty<tr><td colspan="4" class="text-muted">—</td></tr>@endforelse</tbody></table></div>
            <div class="col-md-6"><h6 class="fw-semibold">By support type (active)</h6>
                <table class="table table-sm"><tbody>@forelse ($byType as $t => $n)<tr><td>{{ $t }}</td><td class="text-end">{{ $n }}</td></tr>@empty<tr><td class="text-muted">—</td></tr>@endforelse</tbody></table></div>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>AMC</th><th>Customer</th><th>Plan</th><th>Status</th><th>Period</th><th class="text-end">Devices</th><th class="text-end">Value</th><th class="text-end">Paid</th><th>Visits</th><th>Tickets</th></tr></thead>
            <tbody>@foreach ($amcs->sortByDesc('id') as $a)
                <tr><td><a href="{{ route('amcs-request.view', $a->id) }}">{{ $a->request_id }}</a>@if ($a->renewed_from_id) <span class="badge bg-info-subtle text-info">Renewal</span>@endif</td>
                    <td>{{ $who($a) }}</td><td>{{ $a->amcPlan?->plan_name ?? '—' }} <span class="text-muted small">{{ $a->amc_type }}</span></td>
                    <td><span class="badge {{ $a->status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ ucfirst($a->status) }}</span></td>
                    <td class="small">{{ $a->contractStart()?->format('d M Y') }} – {{ $a->end?->format('d M Y') ?? '—' }}</td>
                    <td class="text-end">{{ $a->amc_products_count }}</td><td class="text-end">{{ $money($a->value) }}</td><td class="text-end">{{ $money($a->paid) }}</td>
                    <td>{{ $a->visits_done }}/{{ $a->visits_total }}@if ($a->visits_missed) <span class="badge bg-danger-subtle text-danger">{{ $a->visits_missed }} overdue</span>@endif</td>
                    <td>{{ $a->tickets_open }} open / {{ $a->tickets_total }}</td></tr>
            @endforeach</tbody>
        </table></div>
    @else
        <form class="d-flex gap-2 align-items-center mb-3" method="GET"><input type="hidden" name="tab" value="renewals">
            <label class="small text-muted">Due within</label>
            <select name="days" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">@foreach ([30, 60, 90, 180] as $d)<option value="{{ $d }}" @selected($window == $d)>{{ $d }} days</option>@endforeach</select>
            <span class="ms-auto small">Renewal rate (renewed ÷ renewed + lapsed): <strong>{{ $renewalRate === null ? '—' : $renewalRate.'%' }}</strong></span>
        </form>
        @foreach ([['Due for renewal', $due, 'warning'], ['Expired, not renewed', $expired, 'danger']] as [$title, $list, $c])
            <h6 class="fw-semibold text-{{ $c }}">{{ $title }} ({{ $list->count() }}) · {{ $money($list->sum('value')) }}</h6>
            <table class="table table-sm align-middle mb-4">
                <thead><tr><th>AMC</th><th>Customer</th><th>Phone</th><th>Plan</th><th>Ends</th><th>Days</th><th class="text-end">Value</th><th></th></tr></thead>
                <tbody>@forelse ($list as $a)
                    <tr><td><a href="{{ route('amcs-request.view', $a->id) }}">{{ $a->request_id }}</a></td><td>{{ $who($a) }}</td><td>{{ $a->customer->phone ?? '' }}</td>
                        <td>{{ $a->amcPlan?->plan_name }}</td><td>{{ $a->end->format('d M Y') }}</td>
                        <td><span class="badge bg-{{ $c }}-subtle text-{{ $c }}">{{ $a->days_left < 0 ? abs($a->days_left).' d ago' : $a->days_left.' d' }}</span></td>
                        <td class="text-end">{{ $money($a->value) }}</td>
                        <td class="text-end"><a href="{{ route('amcs-request.view', $a->id) }}#renew" class="btn btn-sm btn-outline-primary">Renew</a></td></tr>
                @empty<tr><td colspan="8" class="text-muted text-center">None.</td></tr>@endforelse</tbody>
            </table>
        @endforeach
        <h6 class="fw-semibold">Renewed ({{ $renewed->count() }})</h6>
        <table class="table table-sm"><thead><tr><th>AMC</th><th>Customer</th><th>Renewed as</th><th>New period</th><th class="text-end">Renewal value</th></tr></thead>
            <tbody>@forelse ($renewed as $a)<tr><td>{{ $a->request_id }}</td><td>{{ $who($a) }}</td><td>@if ($a->renewal)<a href="{{ route('amcs-request.view', $a->renewal->id) }}">{{ $a->renewal->request_id }}</a>@endif</td>
                <td>{{ $a->renewal?->contractStart()?->format('d M Y') }} – {{ $a->renewal?->end?->format('d M Y') }}</td><td class="text-end">{{ $money($a->renewal?->value) }}</td></tr>
            @empty<tr><td colspan="5" class="text-muted">None yet.</td></tr>@endforelse</tbody></table>
    @endif
    </div></div>
</div></div>
@endsection
