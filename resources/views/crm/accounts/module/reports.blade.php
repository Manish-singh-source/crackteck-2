@extends('crm.layouts.master')

@section('styles')
<style>@media print { .app-topbar, .topbar-custom, .app-sidebar-menu, .footer, .no-print { display: none !important; } .content-page { margin: 0 !important; padding: 0 !important; } .table-responsive { overflow: visible !important; } }</style>
@endsection
@php($A = \App\Http\Controllers\Accounts\AccountsController::class)
@php($q = array_filter(['report' => $key] + $f))
@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 no-print"><h4 class="fs-18 fw-semibold m-0">Accounts Reports</h4></div>
    @include('crm.accounts.module._top')
    <div class="row g-3 mb-3 no-print">
        @foreach ($summary as [$label, $value])<div class="col-sm-6 col-xl-3"><div class="card mb-0 h-100"><div class="card-body"><div class="text-muted small">{{ $label }}</div><div class="fs-20 fw-semibold">{{ $A::money($value) }}</div></div></div></div>@endforeach
    </div>
    <form method="GET" class="card card-body mb-3 no-print"><div class="row g-2 align-items-end">
        <div class="col-md-4 col-xl-3"><label class="form-label small mb-1" for="r-report">Report</label><select id="r-report" name="report" class="form-select">@foreach ($reports as $k => $l)<option value="{{ $k }}" @selected($k === $key)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-sm-6 col-md-4 col-xl-2"><label class="form-label small mb-1" for="r-from">Date From</label><input type="date" id="r-from" name="from" value="{{ $f['from'] }}" class="form-control"></div>
        <div class="col-sm-6 col-md-4 col-xl-2"><label class="form-label small mb-1" for="r-to">Date To</label><input type="date" id="r-to" name="to" value="{{ $f['to'] }}" class="form-control"></div>
        @foreach (array_filter(['branch' => ['Branch', $branches], 'source' => ['Source App', $sources], 'employee_id' => ['Employee', $staff], 'mode' => ['Payment Mode', $modes], 'status' => ['Status', $statuses]], fn ($x) => $x[1]) as $name => [$label, $options])
            <div class="col-sm-6 col-md-4 col-xl-2"><label class="form-label small mb-1" for="r-{{ $name }}">{{ $label }}</label><select id="r-{{ $name }}" name="{{ $name }}" class="form-select"><option value="">All</option>@foreach ($options as $k => $l)<option value="{{ $k }}" @selected((string) ($f[$name] ?? '') === (string) $k)>{{ $l }}</option>@endforeach</select></div>
        @endforeach
        <div class="col-auto"><button class="btn btn-primary">Generate</button> <a href="{{ route('accounts.reports.index', ['report' => $key]) }}" class="btn btn-light">Reset</a></div>
    </div></form>

    <div class="card"><div class="card-body">
        <div class="d-flex flex-wrap gap-2 justify-content-between mb-2">
            <h5 class="card-title mb-0">{{ $title }}</h5>
            <div class="no-print d-flex gap-2">
                @canroute('accounts.reports.export')<a class="btn btn-sm btn-outline-primary" href="{{ route('accounts.reports.export', $q + ['format' => 'xlsx']) }}">Export Excel</a><a class="btn btn-sm btn-outline-primary" href="{{ route('accounts.reports.export', $q + ['format' => 'pdf']) }}">Export PDF</a>@endcanroute
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Print</button>
            </div>
        </div>
        <p class="text-muted small">@foreach ($selected as $l => $v){{ $l }}: {{ $v }}{{ $loop->last ? '' : ' · ' }}@endforeach</p>
        <div class="row g-2 mb-3">@foreach ($boxes as [$label, $value, $count])<div class="col-6 col-md-auto"><div class="border rounded p-2"><div class="small text-muted">{{ $label }}</div><div class="fw-semibold">{{ $count ? $value : $A::money($value) }}</div></div></div>@endforeach</div>
        <div class="table-responsive">@include('crm.accounts.module._report-table')</div>
    </div></div>
</div></div>
@endsection
