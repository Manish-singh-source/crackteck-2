@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Branch-wise Stock</h4>
            <p class="text-muted mb-0 fs-13">Units of each product held in each warehouse. "Total" is the company-wide stock shown everywhere else.</p>
        </div>
        <div class="d-flex gap-2">
            @canroute('stock-transfers.create')<a href="{{ route('stock-transfers.create') }}" class="btn btn-primary btn-sm"><i class="mdi mdi-swap-horizontal"></i> New transfer</a>@endcanroute
            <a href="{{ route('branch-stock.index', request()->query() + ['export' => 'csv']) }}" class="btn btn-outline-primary btn-sm"><i class="mdi mdi-download"></i> CSV</a>
        </div>
    </div>

    <form class="card card-body mb-3" method="GET">
        <div class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">Branch</label>
                <select name="branch_id" class="form-select"><option value="">All branches</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Product</label><input name="q" value="{{ $search }}" class="form-control" placeholder="Name or SKU"></div>
            <div class="col-md-3"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="only" value="stocked" id="only" @checked(request('only') === 'stocked')><label class="form-check-label" for="only">Only products in stock here</label></div></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Apply</button></div>
        </div>
    </form>

    <div class="card"><div class="card-body table-responsive">
        <table class="table table-sm table-bordered align-middle">
            <thead class="table-light">
                <tr><th rowspan="2">Product</th>
                    @foreach ($warehouses->groupBy(fn ($w) => $w->branch?->name ?? 'No branch') as $branchName => $ws)<th colspan="{{ $ws->count() }}" class="text-center">{{ $branchName }}</th>@endforeach
                    <th rowspan="2" class="text-end">Total (all)</th></tr>
                <tr>@foreach ($warehouses->groupBy(fn ($w) => $w->branch?->name ?? 'No branch') as $ws)@foreach ($ws as $w)<th class="text-end small">{{ $w->name }}</th>@endforeach @endforeach</tr>
            </thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r['product']->product_name }} <small class="text-muted d-block">{{ $r['product']->sku }}{{ $r['product']->brand ? ' · '.$r['product']->brand->name : '' }}</small></td>
                    @foreach ($warehouses->groupBy(fn ($w) => $w->branch?->name ?? 'No branch') as $ws)@foreach ($ws as $w)
                        @php $q = $r['per'][$w->id]; $s = $r['serials'][$w->id]; @endphp
                        <td class="text-end {{ $q <= 0 ? 'text-muted' : ($q <= \App\Models\Product::LOW_STOCK_THRESHOLD ? 'text-warning fw-semibold' : '') }}">{{ $q }}@if ($s && $s !== $q)<small class="d-block text-muted" title="Serial-tracked units in stock here">{{ $s }} serials</small>@endif</td>
                    @endforeach @endforeach
                    <td class="text-end fw-semibold">{{ (int) $r['product']->stock_quantity }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $warehouses->count() + 2 }}" class="text-center text-muted">No products.</td></tr>
            @endforelse
            </tbody>
            <tfoot class="table-light"><tr><th>Total units</th>@foreach ($warehouses->groupBy(fn ($w) => $w->branch?->name ?? 'No branch') as $ws)@foreach ($ws as $w)<th class="text-end">{{ $totals[$w->id] }}</th>@endforeach @endforeach<th class="text-end">{{ $rows->sum(fn ($r) => (int) $r['product']->stock_quantity) }}</th></tr></tfoot>
        </table>
        <small class="text-muted">Yellow = at or below the low-stock level ({{ \App\Models\Product::LOW_STOCK_THRESHOLD }}). Units on a transfer that is in transit are in no warehouse until received, so a column total can be lower than "Total (all)" while a transfer is on the road.</small>
    </div></div>
</div></div>
@endsection
