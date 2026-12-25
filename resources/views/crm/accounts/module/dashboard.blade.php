@extends('crm.layouts.master')

@php($A = \App\Http\Controllers\Accounts\AccountsController::class)
@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">Accounts Dashboard</h4>
        @if ($branchOptions)<a href="{{ route('accounts.settings') }}" class="btn btn-sm btn-outline-primary">Branch Setup</a>@endif
    </div>
    @include('crm.accounts.module._top')

    <form method="GET" class="card card-body mb-3"><div class="row g-2 align-items-end">
        <div class="col-sm-6 col-md-3"><label class="form-label small mb-1" for="d-from">Date From</label><input type="date" id="d-from" name="from" value="{{ $f['from'] }}" class="form-control"></div>
        <div class="col-sm-6 col-md-3"><label class="form-label small mb-1" for="d-to">Date To</label><input type="date" id="d-to" name="to" value="{{ $f['to'] }}" class="form-control"></div>
        @if ($branchOptions)<div class="col-sm-6 col-md-3"><label class="form-label small mb-1" for="d-branch">Branch</label><select id="d-branch" name="branch" class="form-select"><option value="">All branches</option>@foreach ($branchOptions as $id => $name)<option value="{{ $id }}" @selected($f['branch'] === $id)>{{ $name }}</option>@endforeach</select></div>@endif
        <div class="col-auto"><button class="btn btn-primary">Apply</button> <a href="{{ route('accounts.dashboard') }}" class="btn btn-light">This Month</a></div>
    </div></form>

    <div class="row g-3 mb-3">
        @foreach ($boxes as [$label, $value, $url, $colour])
            <div class="col-sm-6 col-xl-3"><a @if ($A::canOpen($url)) href="{{ $url }}" @endif class="card mb-0 h-100 text-decoration-none"><div class="card-body"><div class="text-muted small">{{ $label }}</div><div class="fs-20 fw-semibold text-{{ $colour }}">{{ $A::money($value) }}</div></div></a></div>
        @endforeach
    </div>
    <p class="text-muted small">Outstanding is for bills dated in this period. Cash and bank balances are the position at the end of Date To.</p>

    <div class="card"><div class="card-body"><h5 class="card-title">Recent Transactions</h5>
        <div class="table-responsive"><table class="table table-striped table-sm align-middle text-nowrap mb-0">
            <thead><tr><th>Date</th><th>Transaction ID</th><th>Customer / Vendor</th><th>Type</th><th>Source App</th><th class="text-end">Amount</th><th>Mode</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse ($recent as $t)
                    <tr><td>{{ $t['date']->format('d M Y') }}</td><td>{{ $t['number'] }}</td><td>{{ $t['party'] }}</td><td>{{ $t['type'] }}</td><td>{{ \App\Services\Accounts\AccountsLedger::SOURCES[$t['source']] }}</td><td class="text-end">{{ $A::money($t['amount']) }}</td><td>{{ \App\Services\Accounts\AccountsLedger::MODES[$t['mode']] }}</td><td>{{ $A::badge($t['status'], $t['status_label']) }}</td><td>@if ($A::canOpen($t['url']))<a href="{{ $t['url'] }}" class="btn btn-sm btn-outline-primary">View</a>@endif</td></tr>
                @empty<tr><td colspan="9" class="text-center text-muted py-4">No records found</td></tr>@endforelse
            </tbody>
        </table></div>
    </div></div>

    @if ($branchOptions)
        <div class="card"><div class="card-body"><h5 class="card-title">Branch Performance</h5>
            <div class="table-responsive"><table class="table table-striped table-sm align-middle text-nowrap mb-0">
                <thead><tr><th>Branch</th><th class="text-end">Total Sales</th><th class="text-end">Collections</th><th class="text-end">Purchases</th><th class="text-end">Expenses</th><th class="text-end">Customer Outstanding</th><th class="text-end">Vendor Outstanding</th><th>Action</th></tr></thead>
                <tbody>
                    @forelse ($branches as $b)
                        <tr><td>{{ $b['name'] }}</td>@foreach (['sales', 'received', 'purchases', 'expenses', 'customer_due', 'vendor_due'] as $k)<td class="text-end">{{ $A::money($b[$k]) }}</td>@endforeach<td><a class="btn btn-sm btn-outline-primary" href="{{ route('accounts.dashboard', ['from' => $f['from'], 'to' => $f['to'], 'branch' => $b['id']]) }}">View</a></td></tr>
                    @empty<tr><td colspan="8" class="text-center text-muted">No records found</td></tr>@endforelse
                </tbody>
            </table></div>
        </div></div>
    @endif
</div></div>
@endsection
