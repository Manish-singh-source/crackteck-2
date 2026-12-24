@extends('crm.layouts.master')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $statusBadge = ['in_use' => 'bg-success-subtle text-success', 'in_store' => 'bg-info-subtle text-info', 'under_repair' => 'bg-warning-subtle text-warning', 'disposed' => 'bg-secondary-subtle text-secondary'];
    $statuses = ['in_use' => 'In use', 'in_store' => 'In store', 'under_repair' => 'Under repair', 'disposed' => 'Disposed'];
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">Asset Register</h4>
            <p class="text-muted mb-0 fs-13">Company-owned assets (laptops, tools, vehicles…), who holds them, and their depreciation by financial year (April–March).</p></div>
        <div>
            <a class="btn btn-outline-primary btn-sm" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'asset' => null]) }}"><i class="mdi mdi-download"></i> CSV</a>
            @canroute('assets.store')<button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#assetNew"><i class="mdi mdi-plus"></i> Add asset</button>@endcanroute
        </div>
    </div>
    @include('crm.partials.flash')
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @canroute('assets.store')
    <div class="collapse {{ $errors->any() && ! old('_editing') ? 'show' : '' }}" id="assetNew">
        <form method="POST" action="{{ route('assets.store') }}" class="card card-body mb-3">@csrf
            @include('crm.assets._fields', ['a' => null])
            <div class="text-end mt-2"><button class="btn btn-primary">Save asset</button></div>
        </form>
    </div>
    @endcanroute

    <div class="row g-2 mb-3">
        @foreach ([['Assets in service', $totals['count']], ['Cost', $money($totals['cost'])], ['Accumulated depreciation', $money($totals['accumulated'])], ['Book value', $money($totals['book'])], ['Depreciation this FY', $money($totals['this_year'])]] as [$l, $v])
            <div class="col"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-5 fw-semibold">{{ $v }}</div></div></div></div>
        @endforeach
    </div>

    <form class="d-flex gap-2 mb-2" method="GET">
        <select name="category" class="form-select form-select-sm" style="width:auto"><option value="">All categories</option>@foreach ($categories as $k => $v)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $v }}</option>@endforeach</select>
        <select name="status" class="form-select form-select-sm" style="width:auto"><option value="">All statuses</option>@foreach ($statuses as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
        <select name="branch_id" class="form-select form-select-sm" style="width:auto"><option value="">All branches</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select>
        <button class="btn btn-sm btn-light">Filter</button>
    </form>

    <div class="row">
        <div class="{{ $view ? 'col-xl-7' : 'col-12' }}"><div class="card"><div class="card-body table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Asset</th><th>Category</th><th>Held by</th><th>Purchased</th><th class="text-end">Cost</th><th>Method</th><th class="text-end">Book value</th><th>Status</th></tr></thead>
                <tbody>@forelse ($assets as $a)
                    <tr class="{{ $view && $view->id === $a->id ? 'table-active' : '' }}">
                        <td><a href="{{ route('assets.index', array_merge(request()->except('asset'), ['asset' => $a->id])) }}" class="fw-semibold">{{ $a->asset_code }}</a><div class="small">{{ $a->name }}</div></td>
                        <td class="small">{{ $categories[$a->category] ?? $a->category }}</td>
                        <td class="small">{{ trim($a->first_name.' '.$a->last_name) ?: '—' }}<div class="text-muted">{{ $a->branch_name }}</div></td>
                        <td class="small">{{ \Carbon\Carbon::parse($a->purchase_date)->format('d M Y') }}</td>
                        <td class="text-end">{{ $money($a->purchase_cost) }}</td>
                        <td class="small">{{ strtoupper($a->depreciation_method) }} {{ $a->depreciation_method === 'wdv' ? $a->wdv_rate.'%' : $a->useful_life_years.' yrs' }}</td>
                        <td class="text-end fw-semibold">{{ $money($a->book_value) }}</td>
                        <td><span class="badge {{ $statusBadge[$a->status] }}">{{ $statuses[$a->status] }}</span></td>
                    </tr>
                @empty<tr><td colspan="8" class="text-center text-muted">No assets yet.</td></tr>@endforelse</tbody>
            </table>
        </div></div></div>

        @if ($view)
            <div class="col-xl-5">
                <div class="card"><div class="card-header d-flex justify-content-between"><h5 class="card-title mb-0">{{ $view->asset_code }} · depreciation</h5><a href="{{ route('assets.index', request()->except('asset')) }}" class="small">Close</a></div>
                    <div class="card-body">
                        <div class="row g-2 small mb-2">
                            <div class="col-6">Accumulated: <strong>{{ $money($view->accumulated) }}</strong></div>
                            <div class="col-6">Book value today: <strong>{{ $money($view->book_value) }}</strong></div>
                            @if ($view->gain_loss !== null)<div class="col-12">Disposed {{ \Carbon\Carbon::parse($view->disposed_on)->format('d M Y') }} for {{ $money($view->disposal_value) }}: <strong class="{{ $view->gain_loss < 0 ? 'text-danger' : 'text-success' }}">{{ $view->gain_loss < 0 ? 'loss' : 'gain' }} {{ $money(abs($view->gain_loss)) }}</strong></div>@endif
                        </div>
                        <table class="table table-sm">
                            <thead><tr><th>Year</th><th class="text-end">Opening</th><th class="text-end">Depreciation</th><th class="text-end">Closing</th></tr></thead>
                            <tbody>@foreach ($schedule as $r)
                                <tr class="{{ $r['from']->lte(today()) && $r['to']->gte(today()) ? 'table-warning' : ($r['from']->gt(today()) ? 'text-muted' : '') }}">
                                    <td>{{ $r['fy'] }}@if ($r['partial'])<div class="small text-muted">{{ $r['from']->format('d M y') }} – {{ $r['to']->format('d M y') }}</div>@endif</td>
                                    <td class="text-end">{{ $money($r['opening']) }}</td><td class="text-end">{{ $money($r['depreciation']) }}</td><td class="text-end">{{ $money($r['closing']) }}</td></tr>
                            @endforeach</tbody>
                        </table>
                        <small class="text-muted">Highlighted: current year. Grey rows are projected.</small>
                    </div></div>
                @canroute('assets.update')
                    <form method="POST" action="{{ route('assets.update', $view->id) }}" class="card card-body">@csrf @method('PUT')
                        <input type="hidden" name="_editing" value="1">
                        @include('crm.assets._fields', ['a' => $view])
                        <div class="d-flex justify-content-between mt-2">
                            <button class="btn btn-primary btn-sm">Update</button>
                        </div>
                    </form>
                @endcanroute
            </div>
        @endif
    </div>
</div></div>
@endsection
