@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex justify-content-between">
            <h4 class="fs-18 fw-semibold m-0">Call Log</h4>
            <a href="{{ route('call-logs.index') }}" class="btn btn-light">Back to call logs</a>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="card">
            <div class="card-body">
                <table class="table table-bordered">
                    <tr><th style="width: 20%">Customer</th><td><a href="{{ route('customer.view', $callLog->customer_id) }}">{{ $callLog->customer?->first_name }} {{ $callLog->customer?->last_name }}</a> ({{ $callLog->customer?->phone }})</td></tr>
                    <tr><th>Call Time</th><td>{{ $callLog->called_at->format('d M Y, h:i A') }}</td></tr>
                    <tr><th>Direction</th><td>{{ \App\Models\CallLog::DIRECTIONS[$callLog->direction] }}</td></tr>
                    <tr><th>Duration</th><td>{{ $callLog->duration_minutes !== null ? $callLog->duration_minutes . ' min' : 'N/A' }}</td></tr>
                    <tr><th>Subject</th><td>{{ $callLog->subject }}</td></tr>
                    <tr><th>Service Request</th><td>{{ $callLog->serviceRequest?->request_id ?? 'None' }}</td></tr>
                    <tr><th>Logged By</th><td>{{ trim(($callLog->staff?->first_name ?? '') . ' ' . ($callLog->staff?->last_name ?? '')) ?: 'N/A' }}</td></tr>
                </table>

                <form method="POST" action="{{ route('call-logs.update', $callLog->id) }}" class="row g-2">
                    @csrf
                    @method('PUT')
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            @foreach (\App\Models\CallLog::STATUSES as $value => $name)
                                <option value="{{ $value }}" @selected(old('status', $callLog->status) === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Follow-up On</label>
                        <input type="datetime-local" name="follow_up_at" class="form-control" value="{{ old('follow_up_at', $callLog->follow_up_at?->format('Y-m-d\TH:i')) }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="4" maxlength="5000" class="form-control">{{ old('notes', $callLog->notes) }}</textarea>
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-primary">Update</button></div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Other calls with this customer</h5></div>
            <div class="card-body">
                <ul class="list-group list-group-flush">
                    @forelse ($history as $log)
                        <li class="list-group-item">
                            <a href="{{ route('call-logs.view', $log->id) }}">{{ $log->called_at->format('d M Y, h:i A') }}</a>
                            &mdash; {{ $log->subject }} ({{ \App\Models\CallLog::STATUSES[$log->status] }})
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No other calls.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
