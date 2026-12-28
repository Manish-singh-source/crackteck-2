{{-- heading, status, back, links [[label,url,newTab]], facts [label => value], tables [[title, heads, rows]], forms [[title, action, fields, submit, color, text]], files --}}
@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">{{ $heading }} {{ $status ?? '' }}</h4>
        <div class="d-flex flex-wrap gap-2">
            @foreach (array_filter($links ?? []) as $l)<a href="{{ $l[1] }}" class="btn btn-sm btn-primary" @if (! empty($l[2])) target="_blank" @endif>{{ $l[0] }}</a>@endforeach
            <a href="{{ $back }}" class="btn btn-sm btn-light">Back to list</a>
        </div>
    </div>
    @include('crm.partials.flash')
    @isset($notice)<div class="alert alert-info">{{ $notice }}</div>@endisset
    <div class="row">
        <div class="{{ empty($forms) ? 'col-12' : 'col-lg-8' }}">
            @foreach ($sections ?? [] as $name => $list)
                <div class="card"><div class="card-body"><h6 class="fw-semibold">{{ $name }}</h6><div class="row g-3">
                    @foreach ($list as $label => $value)@continue($value === null || $value === '')<div class="col-6 col-md-4"><div class="text-muted small">{{ $label }}</div><div class="fw-semibold text-break">{{ $value }}</div></div>@endforeach
                </div></div></div>
            @endforeach
            @if (! empty($facts) || ! empty($files))<div class="card"><div class="card-body"><div class="row g-3">
                @foreach ($facts ?? [] as $label => $value)@continue($value === null || $value === '')<div class="col-6 col-md-4"><div class="text-muted small">{{ $label }}</div><div class="fw-semibold text-break">{{ $value }}</div></div>@endforeach
                @foreach ($files ?? [] as $f)<div class="col-6 col-md-4"><div class="text-muted small">{{ $f[0] }}</div><a href="{{ $f[1] }}" target="_blank" rel="noopener">Open file</a></div>@endforeach
            </div></div></div>@endif
            @foreach ($tables ?? [] as [$title, $heads, $rows])
                <div class="card"><div class="card-body"><h6 class="fw-semibold">{{ $title }}</h6><div class="table-responsive">
                    <table class="table table-sm align-middle mb-0"><thead><tr>@foreach ($heads as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>
                        @forelse ($rows as $r)<tr>@foreach ($r as $cell)<td class="text-break">{{ $cell }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($heads) }}" class="text-muted text-center">Nothing yet.</td></tr>@endforelse
                    </tbody></table></div></div></div>
            @endforeach
        </div>
        @if (! empty($forms))
            <div class="col-lg-4">
                @foreach ($forms as $form)
                    <div class="card"><div class="card-body">
                        <h6 class="fw-semibold">{{ $form['title'] }}</h6>
                        @isset($form['text'])<p class="small text-muted mb-2">{{ $form['text'] }}</p>@endisset
                        <form method="POST" action="{{ $form['action'] }}" enctype="multipart/form-data">@csrf
                            @include('warehouse.module.fields', ['fields' => array_map(fn ($f) => $f + ['col' => 'col-12'], $form['fields'])])
                            <button class="btn btn-sm btn-{{ $form['color'] ?? 'primary' }} mt-2">{{ $form['submit'] }}</button>
                        </form>
                    </div></div>
                @endforeach
            </div>
        @endif
    </div>
</div></div>
@endsection

@section('scripts') @include('warehouse.module._scripts') @endsection
