@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Walk-in Repair</h4>
            <p class="text-muted mb-0 fs-13">The customer brings the device to the service centre. This creates the case with the device already received in the workshop, so diagnosis, estimate and repair can start straight away.</p>
        </div>
        <a href="{{ route('service-request.index') }}" class="btn btn-light btn-sm">Back to requests</a>
    </div>

    @include('crm.partials.flash')
    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('service-request.walk-in-store') }}" enctype="multipart/form-data">
        @csrf
        <div class="row">
            <div class="col-lg-6">
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Customer</h5></div><div class="card-body">
                    <label class="form-label">Existing customer</label>
                    <select name="customer_id" class="form-select mb-2" id="wiCustomer">
                        <option value="">— New customer —</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected(old('customer_id') == $c->id)>{{ trim($c->first_name.' '.$c->last_name) }} ({{ $c->phone }})</option>
                        @endforeach
                    </select>
                    <div id="wiNew" class="row g-2">
                        <div class="col-md-6"><label class="form-label">First name *</label><input name="first_name" class="form-control" value="{{ old('first_name') }}"></div>
                        <div class="col-md-6"><label class="form-label">Last name</label><input name="last_name" class="form-control" value="{{ old('last_name') }}"></div>
                        <div class="col-md-6"><label class="form-label">Phone *</label><input name="phone" class="form-control" maxlength="10" value="{{ old('phone') }}"></div>
                        <div class="col-md-6"><label class="form-label">Email (needed for a new customer)</label><input type="email" name="email" class="form-control" value="{{ old('email') }}"></div>
                        <div class="col-md-12"><label class="form-label">Address</label><input name="address1" class="form-control" value="{{ old('address1') }}"></div>
                        <div class="col-md-4"><label class="form-label">City</label><input name="city" class="form-control" value="{{ old('city') }}"></div>
                        <div class="col-md-4"><label class="form-label">State</label><input name="state" class="form-control" value="{{ old('state') }}"></div>
                        <div class="col-md-4"><label class="form-label">Pincode</label><input name="pincode" class="form-control" maxlength="6" value="{{ old('pincode') }}"></div>
                    </div>
                </div></div>

                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Workshop</h5></div><div class="card-body row g-2">
                    <div class="col-md-6"><label class="form-label">Service *</label>
                        <select name="covered_item_id" class="form-select" required>
                            @foreach ($services as $s)<option value="{{ $s->id }}" @selected(old('covered_item_id') == $s->id)>{{ $s->service_name }} ({{ str_replace('_', ' ', $s->service_type) }}{{ $s->service_charge ? ' · ₹'.number_format($s->service_charge) : '' }})</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Workshop engineer *</label>
                        <select name="engineer_id" class="form-select" required>
                            @foreach ($engineers as $e)<option value="{{ $e->id }}" @selected(old('engineer_id') == $e->id)>{{ trim($e->first_name.' '.$e->last_name) }}</option>@endforeach
                        </select>
                        @if ($engineers->isEmpty())<small class="text-danger">No active engineer found.</small>@endif
                    </div>
                </div></div>
            </div>

            <div class="col-lg-6">
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Device received</h5></div><div class="card-body row g-2">
                    <div class="col-md-6"><label class="form-label">Device *</label><input name="device_name" class="form-control" required value="{{ old('device_name') }}" placeholder="e.g. Dell Inspiron 15 laptop"></div>
                    <div class="col-md-6"><label class="form-label">Type</label><input name="device_type" class="form-control" value="{{ old('device_type') }}" placeholder="Laptop, printer, router…"></div>
                    <div class="col-md-6"><label class="form-label">Brand</label><input name="brand" class="form-control" value="{{ old('brand') }}"></div>
                    <div class="col-md-6"><label class="form-label">Model no.</label><input name="model_no" class="form-control" value="{{ old('model_no') }}"></div>
                    <div class="col-md-12"><label class="form-label">Serial / MAC</label><input name="serial_no" class="form-control" value="{{ old('serial_no') }}"></div>
                    <div class="col-md-12"><label class="form-label">Problem reported *</label><input name="issue" class="form-control" required maxlength="255" value="{{ old('issue') }}"></div>
                    <div class="col-md-12"><label class="form-label">Condition at receipt</label><textarea name="condition_notes" rows="2" class="form-control" placeholder="Scratches, dents, missing screws, display…">{{ old('condition_notes') }}</textarea></div>
                    <div class="col-md-12"><label class="form-label">Accessories received</label><input name="accessories" class="form-control" value="{{ old('accessories') }}" placeholder="Charger, bag, cable…"></div>
                    <div class="col-md-12"><label class="form-label">Photos of the device (up to 6)</label><input type="file" name="photos[]" accept="image/*" multiple class="form-control"></div>
                </div></div>
                <div class="text-end"><button class="btn btn-primary"><i class="mdi mdi-check"></i> Create case &amp; receive device</button></div>
            </div>
        </div>
    </form>
</div></div>
@endsection

@section('scripts')
<script>
    (function () {
        const sel = document.getElementById('wiCustomer'), box = document.getElementById('wiNew');
        const toggle = () => { box.style.display = sel.value ? 'none' : ''; };
        sel.addEventListener('change', toggle); toggle();
    })();
</script>
@endsection
