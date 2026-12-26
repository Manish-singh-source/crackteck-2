@extends('crm.layouts.master')

@php($A = \App\Http\Controllers\Accounts\AccountsController::class)
@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3">
        <h4 class="fs-18 fw-semibold m-0">{{ $title }}</h4>
        <p class="text-muted small mb-0">{{ $subtitle }}</p>
    </div>
    @include('crm.accounts.module._top')

    <div class="row g-3 mb-3">
        @foreach ($boxes as [$label, $value, $url, $colour, $note])
            <div class="col-sm-6 col-xl"><a @if ($A::canOpen($url)) href="{{ $url }}" @endif class="card mb-0 h-100 text-decoration-none"><div class="card-body">
                <div class="text-muted small">{{ $label }}</div>
                <div class="fs-20 fw-semibold text-{{ $colour }}">{{ $A::money($value) }}</div>
                <div class="text-muted small">{{ $note }}</div>
            </div></a></div>
        @endforeach
    </div>

    <form method="GET" action="{{ route($route) }}" class="card card-body mb-3">
        @foreach ($hidden ?? [] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="row g-2 align-items-end">
            @foreach ($filters as $name => $x)
                <div class="col-sm-6 col-md-4 col-xl-2">
                    <label class="form-label small mb-1" for="flt-{{ $name }}">{{ $x['label'] }}</label>
                    @if ($x['type'] === 'select')
                        <select name="{{ $name }}" id="flt-{{ $name }}" class="form-select"><option value="">All</option>@foreach ($x['options'] as $k => $l)<option value="{{ $k }}" @selected((string) ($f[$name] ?? '') === (string) $k)>{{ $l }}</option>@endforeach</select>
                    @else
                        <input type="{{ $x['type'] }}" name="{{ $name }}" id="flt-{{ $name }}" value="{{ $f[$name] ?? '' }}" class="form-control" placeholder="{{ $x['hint'] ?? '' }}">
                    @endif
                </div>
            @endforeach
            <div class="col-auto"><button class="btn btn-primary">Apply</button> <a href="{{ route($route, $hidden ?? []) }}" class="btn btn-light">Reset</a></div>
        </div>
    </form>

    @if ($buttons)
        <div class="d-flex flex-wrap gap-2 justify-content-end mb-3">
            @foreach ($buttons as [$label, $url, $permission])
                @canroute($permission)<a href="{{ $url }}" class="btn btn-primary btn-sm"><i class="mdi mdi-plus"></i> {{ $label }}</a>@endcanroute
            @endforeach
        </div>
    @endif

    @isset($tabs)
        <ul class="nav nav-tabs">@foreach ($tabs as [$label, $url, $active])<li class="nav-item"><a class="nav-link {{ $active ? 'active' : '' }}" href="{{ $url }}">{{ $label }}</a></li>@endforeach</ul>
    @endisset
    <div class="card"><div class="card-body">
        <div class="table-responsive" style="min-height: 220px"><table class="table table-striped table-sm align-middle text-nowrap mb-0">
            <thead><tr>@foreach ($columns as $label => $c)<th>{{ $label }}</th>@endforeach<th>Action</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        @foreach ($columns as $c)<td>{{ $c($r) }}</td>@endforeach
                        <td>
                            @php($links = array_values(array_filter($actions($r), fn ($x) => $A::canOpen($x[1]))))
                            @if ($links)<div class="btn-group">
                                <a href="{{ $links[0][1] }}" class="btn btn-sm btn-outline-primary">{{ $links[0][0] }}</a>
                                @if (count($links) > 1)
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">More</button>
                                    <ul class="dropdown-menu dropdown-menu-end">@foreach (array_slice($links, 1) as [$l, $u])<li><a class="dropdown-item" href="{{ $u }}">{{ $l }}</a></li>@endforeach</ul>
                                @endif
                            </div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) + 1 }}" class="text-center text-muted py-4">No records found</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="mt-3 d-flex flex-wrap justify-content-between align-items-center"><span class="text-muted small">{{ $rows->total() }} record(s)</span>{{ $rows->links() }}</div>
    </div></div>
</div></div>
@endsection
