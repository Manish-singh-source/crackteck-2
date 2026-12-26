@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">{{ $title }}</h4>@if ($subtitle)<p class="text-muted mb-0 fs-13">{{ $subtitle }}</p>@endif</div>
        <div class="d-flex flex-wrap gap-2">
            @if ($export)
                <a href="{{ request()->fullUrlWithQuery(['export' => 'excel', 'page' => null]) }}" class="btn btn-outline-success"><i class="mdi mdi-file-excel-outline"></i> Excel</a>
                <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf', 'page' => null]) }}" class="btn btn-outline-danger"><i class="mdi mdi-file-pdf-box"></i> PDF</a>
                <a href="{{ request()->fullUrlWithQuery(['export' => 'print', 'page' => null]) }}" target="_blank" class="btn btn-outline-secondary"><i class="mdi mdi-printer"></i> Print</a>
            @endif
            @foreach ($buttons as $i => $b)<a href="{{ $b[1] }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-outline-primary' }}">{{ $b[0] }}</a>@endforeach
        </div>
    </div>
    @include('crm.partials.flash')

    @if ($cards)
        <div class="row g-3 mb-3">
            @foreach ($cards as $c)
                <div class="col-6 col-md"><div class="card mb-0 h-100 position-relative"><div class="card-body py-3"><div class="text-muted fs-13">{{ $c[0] }}</div><div class="fs-20 fw-semibold text-{{ $c[2] ?? 'dark' }}">{{ $c[1] }}</div>@isset($c[3])<a class="stretched-link" href="{{ $c[3] }}" aria-label="Open {{ $c[0] }}"></a>@endisset</div></div></div>
            @endforeach
        </div>
    @endif
    @if ($tabs)
        <ul class="nav {{ empty($pills) ? 'nav-tabs' : 'nav-pills gap-1' }} mb-3">@foreach ($tabs as $t)<li class="nav-item"><a class="nav-link {{ empty($pills) ? '' : 'py-1 px-2 fs-13 border' }} {{ $t[2] ? 'active' : '' }}" href="{{ $t[1] }}">{{ $t[0] }}</a></li>@endforeach</ul>
    @endif

    @if ($filters)
        <form method="GET" class="card"><div class="card-body py-3"><div class="row g-2 align-items-end">
            @foreach (request()->only(['tab', 'report']) as $k => $v)@if (is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            @foreach ($filters as $name => $f)
                @php $v = is_string(request($name)) ? request($name) : ''; @endphp
                <div class="col-6 col-md-2 flex-md-grow-1"><label class="form-label fs-13 mb-1">{{ $f[0] }}</label>
                    @if ($f[1] === 'select')
                        <select name="{{ $name }}" class="form-select form-select-sm"><option value="">All</option>@foreach ($f[2] as $k => $label)<option value="{{ $k }}" @selected($v === (string) $k)>{{ $label }}</option>@endforeach</select>
                    @else
                        <input type="{{ $f[1] }}" name="{{ $name }}" value="{{ $v }}" class="form-control form-control-sm" @if ($f[1] === 'text') placeholder="{{ $f[2] ?? '' }}" @endif>
                    @endif
                </div>
            @endforeach
            <div class="col-auto"><button class="btn btn-sm btn-primary">Search</button> <a href="{{ url()->current() }}{{ request('tab') || request('report') ? '?'.http_build_query(request()->only(['tab', 'report'])) : '' }}" class="btn btn-sm btn-light">Reset</a></div>
        </div></div></form>
    @endif

    <div class="card"><div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle mb-2">
                <thead><tr>@foreach (array_keys($columns) as $h)<th class="text-nowrap">{{ $h }}</th>@endforeach @if ($actions)<th>Actions</th>@endif</tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($columns as $cell)<td>{{ $cell($row) }}</td>@endforeach
                        @if ($actions)<td class="text-nowrap">@foreach ($actions($row) as $a)@if ($a)<a href="{{ $a[1] }}" class="btn btn-sm btn-light py-0" @if (! empty($a[2])) target="_blank" @endif>{{ $a[0] }}</a> @endif @endforeach</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) + 1 }}" class="text-center text-muted py-4">Nothing to show.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links('pagination::bootstrap-5') }}
        @isset($note)<p class="text-muted small mb-0">{{ $note }}</p>@endisset
    </div></div>
</div></div>
@endsection
