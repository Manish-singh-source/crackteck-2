@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center"><h4 class="fs-18 fw-semibold m-0">{{ $rack ? 'Edit Rack '.$rack->rack_no : 'Add Rack' }}</h4><a href="{{ route('rack.index', array_filter(['warehouse_id' => $rack?->warehouse_id ?? request('warehouse_id')])) }}" class="btn btn-light">Back</a></div>
    @include('crm.partials.flash')
    <form method="POST" action="{{ $rack ? route('rack.update', $rack->id) : route('rack.store') }}" class="card"><div class="card-body">
        @csrf @if ($rack) @method('PUT') @endif
        @include('warehouse.module.fields')
        <div class="mt-3 d-flex gap-2"><button class="btn btn-primary">Save Rack</button>@unless ($rack)<button name="then" value="another" class="btn btn-outline-primary">Add Another Rack</button>@endunless</div>
    </div></form>
    @if ($deletable)<form method="POST" action="{{ route('rack.delete', $rack->id) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete this empty rack</button></form>@endif
</div></div>
@endsection

@section('scripts') @include('warehouse.module._scripts') @endsection