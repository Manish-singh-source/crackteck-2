@extends('warehouse/layouts/master')

@section('content')
@php $money = fn ($v) => '₹'.number_format((float) $v, 2); @endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Branch-wise Report</h4>
            <p class="text-muted mb-0 fs-13">Stock position now, and stock movements and transfers in the period, per branch.</p>
        </div>
        <a href="{{ route('branch-report.index', request()->query() + ['export' => 'csv']) }}" class="btn btn-outline-primary btn-sm"><i class="mdi mdi-download"></i> CSV</a>
    </div>

    <form class="card card-body mb-3" method="GET">
        <div class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">Movements of branch</label>
                <select name="branch_id" class="form-select"><option value="">All</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><button class="btn btn-primary">Apply</button> <a href="{{ route('branch-report.index') }}" class="btn btn-light">This month</a></div>
        </div>
    </form>

    <div class="card"><div class="card-body table-responsive">
        <h5 class="card-title">Summary · {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</h5>
        <table class="table table-sm table-striped align-middle">
            <thead><tr><th>Branch</th><th class="text-end">Warehouses</th><th class="text-end">Products in stock</th><th class="text-end">Units</th><th class="text-end">Stock value (cost)</th><th class="text-end">Low / out lines</th><th class="text-end">Stock in</th><th class="text-end">Stock out</th><th class="text-end">Transfer in</th><th class="text-end">Transfer out</th><th class="text-end">Open transfers</th><th class="text-end">Serials</th><th class="text-end">Assets</th></tr></thead>
            <tbody>
            @foreach ($report as $r)
                <tr>
                    <td class="fw-semibold">{{ $r['label'] }}</td><td class="text-end">{{ $r['warehouses'] }}</td><td class="text-end">{{ $r['products'] }}</td>
                    <td class="text-end">{{ $r['units'] }}</td><td class="text-end">{{ $money($r['value']) }}</td>
                    <td class="text-end {{ $r['low'] ? 'text-warning fw-semibold' : '' }}">{{ $r['low'] }}</td>
                    <td class="text-end text-success">{{ $r['in'] }}</td><td class="text-end text-danger">{{ $r['out'] }}</td>
                    <td class="text-end">{{ $r['transfer_in'] }}</td><td class="text-end">{{ $r['transfer_out'] }}</td>
                    <td class="text-end">{{ $r['open_transfers'] }}</td><td class="text-end">{{ $r['serials'] }}</td><td class="text-end">{{ $r['assets'] }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot class="table-light fw-semibold"><tr><td>Total</td><td class="text-end">{{ $report->sum('warehouses') }}</td><td></td><td class="text-end">{{ $report->sum('units') }}</td><td class="text-end">{{ $money($report->sum('value')) }}</td><td class="text-end">{{ $report->sum('low') }}</td><td class="text-end">{{ $report->sum('in') }}</td><td class="text-end">{{ $report->sum('out') }}</td><td class="text-end">{{ $report->sum('transfer_in') }}</td><td class="text-end">{{ $report->sum('transfer_out') }}</td><td class="text-end">{{ $report->sum('open_transfers') }}</td><td class="text-end">{{ $report->sum('serials') }}</td><td class="text-end">{{ $report->sum('assets') }}</td></tr></tfoot>
        </table>
    </div></div>

    <div class="card"><div class="card-body table-responsive">
        <h5 class="card-title">Stock movements by warehouse (latest 300)</h5>
        <table class="table table-sm align-middle">
            <thead><tr><th>When</th><th>Branch / warehouse</th><th>Product</th><th>Type</th><th class="text-end">Qty</th><th class="text-end">Before → after</th><th>By</th><th>Note</th></tr></thead>
            <tbody>
            @php $types = ['in' => ['Stock in', 'success'], 'out' => ['Stock out', 'danger'], 'transfer_in' => ['Transfer in', 'info'], 'transfer_out' => ['Transfer out', 'warning']]; @endphp
            @forelse ($movements as $m)
                <tr>
                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($m->created_at)->format('d M Y, h:i A') }}</td>
                    <td>{{ $m->branch ?? '—' }} / {{ $m->warehouse }}</td>
                    <td>{{ $m->product_name }}</td>
                    <td><span class="badge bg-{{ $types[$m->movement_type][1] ?? 'secondary' }}-subtle text-{{ $types[$m->movement_type][1] ?? 'secondary' }}">{{ \App\Models\StockMovement::TYPES[$m->movement_type] ?? $m->movement_type }}</span></td>
                    <td class="text-end">{{ $m->quantity }}</td><td class="text-end">{{ $m->stock_before }} → {{ $m->stock_after }}</td>
                    <td>{{ trim($m->staff_name) ?: 'System' }}</td><td class="small text-muted">{{ $m->notes }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">No movements in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection
