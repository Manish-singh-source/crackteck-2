@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">Warehouse Dashboard</h4>
        <div class="d-flex flex-wrap gap-2">
            @foreach ($actions as $a)<a href="{{ route($a[1]) }}" class="btn btn-sm {{ $loop->first ? 'btn-primary' : 'btn-outline-primary' }}"><i class="mdi {{ $a[2] }}"></i> {{ $a[0] }}</a>@endforeach
            @canroute('warehouse.analytics')<a href="{{ route('warehouse.analytics') }}" class="btn btn-sm btn-light border"><i class="mdi mdi-chart-line"></i> Charts</a>@endcanroute
        </div>
    </div>
    @include('crm.partials.flash')

    <div class="row g-3 mb-3">
        @foreach ($cards as $c)
            <div class="col-6 col-md-4 col-xl-3 col-xxl-2">
                <div class="card h-100 mb-0"><div class="card-body d-flex justify-content-between gap-2">
                    <div><div class="text-muted fs-13">{{ $c['label'] }}</div><div class="fs-20 fw-semibold text-break">{{ $c['value'] }}</div><div class="text-muted small">{{ $c['sub'] }}</div></div>
                    <i class="{{ $c['icon'] }} fs-20 text-{{ $c['color'] }}"></i>
                    @if ($c['url'])<a href="{{ $c['url'] }}" class="stretched-link" aria-label="Open {{ $c['label'] }}"></a>@endif
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-xl-4 order-xl-2">
            <div class="card"><div class="card-body">
                <h5 class="fs-16 fw-semibold">Pending Actions</h5>
                <div class="list-group list-group-flush">
                    @forelse ($pending as $p)
                        <a href="{{ $p['url'] }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center px-0">{{ $p['label'] }} <span class="badge {{ $p['count'] ? 'bg-warning text-dark' : 'bg-light text-muted' }}">{{ $p['count'] }}</span></a>
                    @empty
                        <div class="text-muted">Nothing to show.</div>
                    @endforelse
                </div>
            </div></div>
        </div>
        <div class="col-xl-8 order-xl-1">
            <h5 class="fs-16 fw-semibold">Recent Stock Activities</h5>
            <div class="row g-3">
                @foreach ($activity as $title => $rows)
                    <div class="col-md-6"><div class="card h-100 mb-0"><div class="card-body">
                        <h6 class="fw-semibold">{{ $title }}</h6>
                        @forelse ($rows as $r)
                            <div class="d-flex justify-content-between gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                                <div class="text-break"><a href="{{ $r['url'] }}">{{ $r['text'] }}</a><div class="text-muted small">{{ $r['sub'] }}</div></div>
                                <div class="text-muted small text-nowrap">{{ $r['date'] }}</div>
                            </div>
                        @empty
                            <div class="text-muted small">Nothing yet.</div>
                        @endforelse
                    </div></div></div>
                @endforeach
            </div>
        </div>
    </div>
</div></div>
@endsection
