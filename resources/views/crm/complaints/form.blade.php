@extends('crm.layouts.master')

@section('content')
@use('App\Models\CustomerComplaint', 'C')
@php
    $editing = $complaint->exists;
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">{{ $editing ? 'Edit Complaint '.$complaint->complaint_no : 'New Complaint' }}</h4>
            </div>
            <div>
                <a href="{{ $editing ? route('complaints.show', $complaint) : route('complaints.index') }}" class="btn btn-light">Back</a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif

        @if (! $editing && $complaint->feedback_id)
            <div class="alert alert-info"><i class="las la-info-circle"></i> This complaint is being raised from customer feedback. The feedback will be marked as <strong>actioned</strong>.</div>
        @endif

        <form method="POST" action="{{ $editing ? route('complaints.update', $complaint) : route('complaints.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif
            <input type="hidden" name="feedback_id" value="{{ old('feedback_id', $complaint->feedback_id) }}">

            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Complaint Details</h5></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                                    <select name="customer_id" id="customer_id" class="form-select" required>
                                        <option value="">Select customer</option>
                                        @foreach ($customers as $cu)
                                            <option value="{{ $cu->id }}" @selected(old('customer_id', $complaint->customer_id) == $cu->id)>
                                                {{ trim($cu->first_name.' '.$cu->last_name) }}{{ $cu->phone ? ' · '.$cu->phone : '' }}{{ $cu->customer_code ? ' ('.$cu->customer_code.')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Related Service Request <span class="text-muted small">(optional)</span></label>
                                    <select name="service_request_id" id="service_request_id" class="form-select" data-selected="{{ old('service_request_id', $complaint->service_request_id) }}">
                                        <option value="">None</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Subject <span class="text-danger">*</span></label>
                                    <input type="text" name="subject" class="form-control" maxlength="255" required value="{{ old('subject', $complaint->subject) }}" placeholder="Short summary of the complaint">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Description <span class="text-danger">*</span></label>
                                    <textarea name="description" class="form-control" rows="6" maxlength="5000" required placeholder="What happened, when, and what the customer expects">{{ old('description', $complaint->description) }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Classification</h5></div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <select name="category" class="form-select" required>
                                    @foreach (C::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', $complaint->category ?? 'service') === $k)>{{ $v }}</option>@endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Priority</label>
                                <select name="priority" class="form-select" required>
                                    @foreach (C::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected(old('priority', $complaint->priority ?? 'medium') === $k)>{{ $v }}</option>@endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Received Via</label>
                                <select name="source" class="form-select" required>
                                    @foreach (C::SOURCES as $k => $v)<option value="{{ $k }}" @selected(old('source', $complaint->source ?? 'phone') === $k)>{{ $v }}</option>@endforeach
                                </select>
                            </div>
                            <div class="mb-0">
                                <label class="form-label">Assign To</label>
                                <select name="assigned_to" class="form-select">
                                    <option value="">Unassigned</option>
                                    @foreach ($staff as $s)
                                        <option value="{{ $s->id }}" @selected(old('assigned_to', $complaint->assigned_to) == $s->id)>{{ trim($s->first_name.' '.$s->last_name) }} ({{ ucwords(str_replace('_', ' ', (string) $s->staff_role)) }})</option>
                                    @endforeach
                                </select>
                                <div class="form-text">The assigned staff member gets a bell notification. Only active staff with the "Complaints View" permission are listed.</div>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">{{ $editing ? 'Save Changes' : 'Register Complaint' }}</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
(() => {
    const customer = document.getElementById('customer_id');
    const service = document.getElementById('service_request_id');
    const urlFor = (id) => @json(route('complaints.customer-services', ['customer' => '__ID__'])).replace('__ID__', id);

    async function loadServices() {
        const selected = service.dataset.selected;
        service.innerHTML = '<option value="">None</option>';
        if (!customer.value) return;
        try {
            const res = await fetch(urlFor(customer.value), { headers: { Accept: 'application/json' } });
            const items = await res.json();
            items.forEach((s) => {
                const opt = new Option(s.label, s.id, false, String(s.id) === String(selected));
                service.add(opt);
            });
            if (!items.length) service.add(new Option('No service requests for this customer', '', false, false));
        } catch (e) { /* leave "None" */ }
    }
    customer.addEventListener('change', () => { service.dataset.selected = ''; loadServices(); });
    loadServices();
})();
</script>
@endsection
