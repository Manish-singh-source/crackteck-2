@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3">
            <h4 class="fs-18 fw-semibold m-0">Customer Call Logs</h4>
            <p class="text-muted mb-0"><a href="{{ route('call-logs.index', ['due' => 1]) }}">Follow-ups due today or overdue: {{ $dueFollowUps }}</a></p>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Log a Call</h5></div>
            <div class="card-body">
                <form method="POST" action="{{ route('call-logs.store') }}" class="row g-2">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">Customer *</label>
                        <select name="customer_id" id="call_customer" class="form-select" required>
                            <option value="">Select customer</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected(old('customer_id', $filters['customer_id'] ?? null) == $customer->id)>{{ $customer->first_name }} {{ $customer->last_name }} ({{ $customer->phone }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Related Service Request</label>
                        <select name="service_request_id" id="call_case" class="form-select">
                            <option value="">None</option>
                            @foreach ($serviceRequests as $case)
                                <option value="{{ $case->id }}" data-customer="{{ $case->customer_id }}" @selected(old('service_request_id') == $case->id)>{{ $case->request_id }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Direction *</label>
                        <select name="direction" class="form-select">
                            @foreach (\App\Models\CallLog::DIRECTIONS as $value => $name)
                                <option value="{{ $value }}" @selected(old('direction') === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Duration (min)</label>
                        <input type="number" name="duration_minutes" min="0" max="1440" class="form-control" value="{{ old('duration_minutes') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Subject *</label>
                        <input type="text" name="subject" maxlength="255" class="form-control" value="{{ old('subject') }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Call Time *</label>
                        <input type="datetime-local" name="called_at" class="form-control" value="{{ old('called_at', now()->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Status *</label>
                        <select name="status" class="form-select">
                            @foreach (\App\Models\CallLog::STATUSES as $value => $name)
                                <option value="{{ $value }}" @selected(old('status') === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Follow-up On</label>
                        <input type="datetime-local" name="follow_up_at" class="form-control" value="{{ old('follow_up_at') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" maxlength="5000" class="form-control">{{ old('notes') }}</textarea>
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-primary">Save Call</button></div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="GET" class="row g-2 mb-3">
                    <div class="col-md-4"><input type="text" name="search" class="form-control" placeholder="Search name, phone or subject" value="{{ $filters['search'] ?? '' }}"></div>
                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach (\App\Models\CallLog::STATUSES as $value => $name)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="direction" class="form-select">
                            <option value="">All directions</option>
                            @foreach (\App\Models\CallLog::DIRECTIONS as $value => $name)
                                <option value="{{ $value }}" @selected(($filters['direction'] ?? '') === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="{{ route('call-logs.index') }}" class="btn btn-light">Reset</a>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr><th>Call Time</th><th>Customer</th><th>Phone</th><th>Direction</th><th>Subject</th><th>Logged By</th><th>Status</th><th>Follow-up</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($callLogs as $log)
                                <tr>
                                    <td>{{ $log->called_at->format('d M Y, h:i A') }}</td>
                                    <td>{{ $log->customer?->first_name }} {{ $log->customer?->last_name }}</td>
                                    <td>{{ $log->customer?->phone }}</td>
                                    <td>{{ \App\Models\CallLog::DIRECTIONS[$log->direction] }}</td>
                                    <td>{{ $log->subject }}</td>
                                    <td>{{ trim(($log->staff?->first_name ?? '') . ' ' . ($log->staff?->last_name ?? '')) ?: 'N/A' }}</td>
                                    <td>{{ \App\Models\CallLog::STATUSES[$log->status] }}</td>
                                    <td>{{ $log->follow_up_at?->format('d M Y, h:i A') ?? '-' }}</td>
                                    <td><a href="{{ route('call-logs.view', $log->id) }}" class="btn btn-sm btn-primary">View</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">No calls logged.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $callLogs->links() }}
            </div>
        </div>
    </div>
</div>

<script>
    // Offer only the chosen customer's service requests
    (function () {
        const customer = document.getElementById('call_customer');
        const cases = document.getElementById('call_case');
        function filterCases() {
            cases.querySelectorAll('option[data-customer]').forEach(function (option) {
                option.hidden = option.disabled = option.dataset.customer !== customer.value;
                if (option.disabled && option.selected) cases.value = '';
            });
        }
        customer.addEventListener('change', filterCases);
        filterCases();
    })();
</script>
@endsection
