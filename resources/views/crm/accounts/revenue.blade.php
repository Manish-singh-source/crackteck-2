@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3">
            <h4 class="fs-18 fw-semibold m-0">Revenue</h4>
            <p class="text-muted mb-0">Money received from customers, {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}</p>
        </div>
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <div class="card">
            <div class="card-body">
                <form method="GET" class="row g-2">
                    <div class="col-md-3"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
                    <div class="col-md-3"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
                    <div class="col-md-3 d-flex align-items-end"><button type="submit" class="btn btn-primary">Apply</button></div>
                </form>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6"><div class="card"><div class="card-body"><p class="text-muted mb-1">Total Received</p><h3 class="mb-0">&#8377;{{ number_format($total, 2) }}</h3>@if ($refunds < 0)<small class="text-muted">After &#8377;{{ number_format(-$refunds, 2) }} refunded</small>@endif</div></div></div>
            <div class="col-md-6"><div class="card"><div class="card-body"><p class="text-muted mb-1">Payments</p><h3 class="mb-0">{{ $count }}</h3></div></div></div>
        </div>

        @php
            $methodNames = \App\Services\Accounts\AccountsLedger::MODES;
            $tables = [
                ['By Source', collect(\App\Services\RevenueService::SOURCES)->mapWithKeys(fn ($name, $key) => [$name => $bySource[$key] ?? 0])],
                ['By Payment Mode', $byMethod->mapWithKeys(fn ($v, $k) => [$methodNames[$k] ?? ucwords(str_replace('_', ' ', $k)) => $v])],
                ['By Month', $byMonth->mapWithKeys(fn ($v, $k) => [\Carbon\Carbon::parse($k . '-01')->format('M Y') => $v])],
            ];
        @endphp
        <div class="row">
            @foreach ($tables as [$heading, $rows])
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">{{ $heading }}</h5></div>
                        <div class="card-body">
                            <table class="table mb-0">
                                @forelse ($rows as $name => $amount)
                                    <tr><td>{{ $name }}</td><td class="text-end">&#8377;{{ number_format($amount, 2) }}</td></tr>
                                @empty
                                    <tr><td class="text-center text-muted">No payments in this period.</td></tr>
                                @endforelse
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
