@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3"><h4 class="fs-18 fw-semibold m-0">App Enquiries</h4></div>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="card"><div class="card-body table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Number</th><th>Customer</th><th>Type</th><th>Details</th><th>Files</th><th style="min-width:260px">Status</th></tr></thead>
                <tbody>
                @forelse ($enquiries as $e)
                    <tr>
                        <td>{{ $e->enquiry_number }}<div class="text-muted small">{{ $e->created_at->format('d M Y') }}</div>
                            @if ($e->lead)<a href="{{ route('leads.view', $e->lead_id) }}">Open lead</a>@endif</td>
                        <td>{{ $e->customer?->first_name }} {{ $e->customer?->last_name }}<div class="small">{{ $e->customer?->phone }}</div></td>
                        <td>{{ \App\Models\CustomerEnquiry::TYPES[$e->type] ?? $e->type }}</td>
                        <td><strong>{{ $e->subject }}</strong><div class="small" style="white-space:pre-line">{{ $e->details }}</div>
                            <div class="small text-muted">{{ collect([$e->budget ? 'Budget '.$e->budget : null, $e->preferred_date ? 'Visit '.$e->preferred_date->format('d M Y').' '.$e->preferred_time : null, $e->duration_months ? $e->duration_months.' months' : null, $e->device_count ? $e->device_count.' devices' : null])->filter()->join(' · ') }}</div></td>
                        <td>@foreach ((array) $e->attachments as $a)<div><a href="{{ asset($a['path']) }}" target="_blank">{{ $a['name'] }}</a></div>@endforeach</td>
                        <td>
                            <form method="POST" action="{{ route('app-desk.enquiries.update', $e) }}">
                                @csrf
                                <select name="status" class="form-select form-select-sm mb-1">
                                    @foreach (\App\Models\CustomerEnquiry::STATUSES as $key => $label)<option value="{{ $key }}" @selected($e->status === $key)>{{ $label }}</option>@endforeach
                                </select>
                                <textarea name="staff_note" class="form-control form-control-sm mb-1" rows="2" placeholder="Staff note">{{ $e->staff_note }}</textarea>
                                <button class="btn btn-sm btn-primary">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">No enquiries yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $enquiries->links() }}
        </div></div>
    </div>
</div>
@endsection
