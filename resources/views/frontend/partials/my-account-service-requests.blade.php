@php
    $closedStatuses = ['completed', 'closed', 'cancelled'];
    [$pastRequests, $ongoingRequests] = $serviceRequests->partition(fn ($r) => in_array($r->status, $closedStatuses, true));

    // How many things on each request are waiting for the customer.
    $approvalCount = fn ($r) => $r->products->sum(fn ($p) => $p->requestParts->filter->awaitingCustomer()->count()
        + $p->pickups->where('status', 'admin_approved')->count()
        + $p->repairEstimates->filter->awaitingCustomer()->count());
    $totalApprovals = $ongoingRequests->sum($approvalCount);
@endphp

@if ($showFlash ?? true)
@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif
@endif

@if ($totalApprovals > 0)
    <div class="alert alert-warning fw-semibold">
        {{ $totalApprovals }} {{ Str::plural('item', $totalApprovals) }} waiting for your approval. See the highlighted requests below.
    </div>
@endif

@if ($pendingQuotations->isNotEmpty())
    <div class="alert alert-warning">
        Quotations waiting for your approval:
        @foreach ($pendingQuotations as $quotation)
            <a href="{{ route('my-account-quotations.view', $quotation->id) }}"
                class="alert-link">{{ $quotation->quote_number }}</a>{{ $loop->last ? '' : ',' }}
        @endforeach
    </div>
@endif

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-semibold mb-0">Ongoing Services</h4>
</div>

@forelse ($ongoingRequests as $serviceRequest)
    @include('frontend.partials.my-account-service-request-card', [
        'serviceRequest' => $serviceRequest,
        'approvals' => $approvalCount($serviceRequest),
    ])
@empty
    <div class="alert alert-info">You have no ongoing service requests.</div>
@endforelse

@if ($amcEnquiries->isNotEmpty())
    <h5 class="fw-semibold mt-4 mb-2">AMC Requests Awaiting Confirmation</h5>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead>
                <tr>
                    <th>Request No.</th>
                    <th>Requested On</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($amcEnquiries as $enquiry)
                    <tr>
                        <td>{{ $enquiry->lead_number }}</td>
                        <td>{{ $enquiry->created_at?->format('d M Y') }}</td>
                        <td>{{ $enquiry->quotation && $enquiry->quotation->status !== 'draft' ? 'Quotation shared' : 'Under review' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@if ($amcTickets->isNotEmpty())
    <h5 class="fw-semibold mt-4 mb-2">Open Support Tickets</h5>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead>
                <tr>
                    <th>Ticket No.</th>
                    <th>Product</th>
                    <th>Subject</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($amcTickets as $ticket)
                    <tr>
                        <td><a href="{{ route('my-account-ticket') }}">{{ $ticket->ticket_no }}</a></td>
                        <td>{{ $ticket->product_name ?: 'N/A' }}</td>
                        <td>{{ $ticket->subject }}</td>
                        <td>{{ Str::headline($ticket->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@if ($pastRequests->isNotEmpty())
    <details class="mt-4" @if ($ongoingRequests->isEmpty()) open @endif>
        <summary class="fw-semibold mb-2">Past Services ({{ $pastRequests->count() }})</summary>
        @foreach ($pastRequests as $serviceRequest)
            @include('frontend.partials.my-account-service-request-card', [
                'serviceRequest' => $serviceRequest,
                'approvals' => 0,
            ])
        @endforeach
    </details>
@endif
