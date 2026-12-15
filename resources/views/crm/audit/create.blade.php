@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">

        <div class="py-3">
            <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('crm/index') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('audit.index') }}">Audits</a></li>
                    <li class="breadcrumb-item active">Assign Audit</li>
                </ol>
            </nav>
        </div>

        @if($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        <form action="{{ route('audit.store') }}" method="POST">
            @csrf
            <div class="card">
                <div class="card-header border-bottom-dashed">
                    <h5 class="card-title mb-0">Assign On-Site Audit</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Lead / Client <span class="text-danger">*</span></label>
                            <select name="lead_id" class="form-select @error('lead_id') is-invalid @enderror" required>
                                <option value="">— Select Lead —</option>
                                @foreach($leads as $lead)
                                    <option value="{{ $lead->id }}"
                                        {{ (old('lead_id', $selectedLead?->id) == $lead->id) ? 'selected' : '' }}>
                                        {{ $lead->lead_number }} — {{ $lead->customer->first_name ?? '' }} {{ $lead->customer->last_name ?? '' }}
                                        ({{ ucfirst($lead->status) }})
                                    </option>
                                @endforeach
                            </select>
                            @error('lead_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Field Executive / Engineer <span class="text-danger">*</span></label>
                            <select name="field_executive_id" class="form-select @error('field_executive_id') is-invalid @enderror" required>
                                <option value="">— Select Engineer —</option>
                                @foreach($engineers as $eng)
                                    <option value="{{ $eng->id }}" {{ old('field_executive_id') == $eng->id ? 'selected' : '' }}>
                                        {{ $eng->first_name }} {{ $eng->last_name }} ({{ $eng->staff_role }})
                                    </option>
                                @endforeach
                            </select>
                            @error('field_executive_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Scheduled Date <span class="text-danger">*</span></label>
                            <input type="date" name="scheduled_date" class="form-control @error('scheduled_date') is-invalid @enderror"
                                value="{{ old('scheduled_date') }}" required>
                            @error('scheduled_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Client Site Location</label>
                            <input type="text" name="location" class="form-control"
                                value="{{ old('location') }}" placeholder="e.g. XYZ Pvt Ltd, Pune">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Client Contact Person</label>
                            <input type="text" name="client_contact" class="form-control"
                                value="{{ old('client_contact') }}" placeholder="e.g. Ramesh - 9876543210">
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Notes / Instructions for Engineer</label>
                            <textarea name="notes" class="form-control" rows="3"
                                placeholder="Instructions for the field executive...">{{ old('notes') }}</textarea>
                        </div>

                    </div>
                </div>
                <div class="card-footer text-start">
                    <button type="submit" class="btn btn-success">Assign Audit</button>
                    <a href="{{ route('audit.index') }}" class="btn btn-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>

    </div>
</div>
@endsection
