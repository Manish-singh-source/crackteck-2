@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Barcode Report</h4>
            <p class="text-muted mb-0 fs-13">Every serial-tracked unit: its barcode, product, warehouse and state, and whether a label image exists.</p>
        </div>
        <div class="d-flex gap-2">
            @canroute('barcode.scan')<a href="{{ route('barcode.scan') }}" class="btn btn-sm btn-primary"><i class="mdi mdi-barcode-scan"></i> Scan</a>@endcanroute
            <a href="{{ route('barcode.report', request()->query() + ['export' => 'csv']) }}" class="btn btn-sm btn-outline-primary"><i class="mdi mdi-download"></i> CSV</a>
            @canroute('barcode.labels')<a href="{{ route('barcode.labels', request()->only('product_id', 'warehouse_id', 'status')) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="mdi mdi-printer"></i> Print labels</a>@endcanroute
        </div>
    </div>

    @include('crm.partials.flash')

    <form class="card card-body mb-3" method="GET">
        <div class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">Product</label><select name="product_id" class="form-select"><option value="">All</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(request('product_id') == $p->id)>{{ $p->product_name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach (['active' => 'In stock', 'sold' => 'Sold / issued', 'scrap' => 'Scrapped', 'inactive' => 'In transit'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Warehouse</label><select name="warehouse_id" class="form-select"><option value="">All</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Label image</label><select name="label" class="form-select"><option value="">Any</option><option value="has" @selected(request('label') === 'has')>Has label</option><option value="missing" @selected(request('label') === 'missing')>Missing</option></select></div>
            <div class="col-md-2"><label class="form-label">Serial</label><input name="q" value="{{ request('q') }}" class="form-control"></div>
            <div class="col-md-1"><button class="btn btn-primary w-100">Go</button></div>
        </div>
    </form>

    <div class="row g-2 mb-3">
        @foreach ([['Units', $summary->sum('total'), 'primary'], ['In stock', $summary->sum('in_stock'), 'success'], ['Sold / issued', $summary->sum('sold'), 'info'], ['Scrapped', $summary->sum('scrap'), 'danger'], ['In transit', $summary->sum('transit'), 'warning'], ['Without label image', $summary->sum('no_label'), 'secondary'], ['AMC devices labelled', ($amcDevices->labelled ?? 0).' / '.($amcDevices->total ?? 0), 'dark']] as [$l, $v, $c])
            <div class="col"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-5 fw-semibold text-{{ $c }}">{{ $v }}</div></div></div></div>
        @endforeach
    </div>

    <div class="card"><div class="card-body table-responsive">
        <div class="d-flex justify-content-between"><h5 class="card-title">By product</h5>
            @if ($summary->sum('no_label') > 0)
                @canroute('barcode.generate')
                <form method="POST" action="{{ route('barcode.generate') }}">@csrf<input type="hidden" name="product_id" value="{{ request('product_id') }}"><button class="btn btn-sm btn-outline-dark">Create missing label images</button></form>
                @endcanroute
            @endif
        </div>
        <table class="table table-sm">
            <thead><tr><th>Product</th><th>SKU</th><th class="text-end">Units</th><th class="text-end">In stock</th><th class="text-end">Sold</th><th class="text-end">Scrap</th><th class="text-end">In transit</th><th class="text-end">No label</th></tr></thead>
            <tbody>@forelse ($summary as $s)<tr><td><a href="{{ route('barcode.report', ['product_id' => $s->id]) }}">{{ $s->product_name }}</a></td><td>{{ $s->sku }}</td><td class="text-end">{{ $s->total }}</td><td class="text-end">{{ $s->in_stock }}</td><td class="text-end">{{ $s->sold }}</td><td class="text-end">{{ $s->scrap }}</td><td class="text-end">{{ $s->transit }}</td><td class="text-end {{ $s->no_label ? 'text-danger fw-semibold' : '' }}">{{ $s->no_label }}</td></tr>@empty<tr><td colspan="8" class="text-muted text-center">No units.</td></tr>@endforelse</tbody>
        </table>
    </div></div>

    <div class="card"><div class="card-body table-responsive">
        <h5 class="card-title">Units</h5>
        <table class="table table-sm align-middle">
            <thead><tr><th>Barcode / serial</th><th>Label</th><th>Product</th><th>Status</th><th>Warehouse</th><th>Added</th></tr></thead>
            <tbody>
            @php $st = ['active' => ['In stock', 'success'], 'sold' => ['Sold / issued', 'info'], 'scrap' => ['Scrapped', 'danger'], 'inactive' => ['In transit', 'warning']]; @endphp
            @forelse ($rows as $r)
                @php $code = $r->manual_serial ?: $r->auto_generated_serial; @endphp
                <tr>
                    <td class="font-monospace">@canroute('barcode.scan')<a href="{{ route('barcode.scan', ['code' => $code]) }}">{{ $code }}</a>@else{{ $code }}@endcanroute</td>
                    <td>@if ($r->barcode_url)<img src="{{ asset($r->barcode_url) }}" alt="" style="height:26px">@else<span class="badge bg-danger-subtle text-danger">missing</span>@endif</td>
                    <td>{{ $r->product_name }} <small class="text-muted">{{ $r->sku }}</small></td>
                    <td><span class="badge bg-{{ $st[$r->status][1] ?? 'secondary' }}">{{ $st[$r->status][0] ?? $r->status }}</span></td>
                    <td>{{ $r->warehouse ?? '—' }} <small class="text-muted d-block">{{ $r->branch }}</small></td>
                    <td>{{ \Carbon\Carbon::parse($r->created_at)->format('d M Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted">No units match.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $rows->links() }}
    </div></div>
</div></div>
@endsection
