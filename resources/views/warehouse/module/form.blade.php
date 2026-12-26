@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">{{ $title }}</h4>@isset($subtitle)<p class="text-muted mb-0 fs-13">{{ $subtitle }}</p>@endisset</div>
        <a href="{{ $back }}" class="btn btn-light">Back</a>
    </div>
    @include('crm.partials.flash')
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="card"><div class="card-body">
        @csrf
        @include('warehouse.module.fields')
        <button class="btn btn-primary mt-3">{{ $submit }}</button>
    </div></form>
</div></div>
@endsection

@section('scripts') @include('warehouse.module._scripts') @endsection
