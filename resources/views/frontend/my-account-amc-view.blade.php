@extends('frontend/layout/master')

@section('main-content')
    <!-- Breakcrumbs -->
    <div class="tf-sp-1 pb-0">
        <div class="container">
            <ul class="breakcrumbs">
                <li>
                    <a href="{{ route('website') }}" class="body-small link">
                        Home
                    </a>
                </li>
                <li class="d-flex align-items-center">
                    <i class="icon icon-arrow-right"></i>
                </li>
                <li>
                    <a href="{{ route('my-account') }}" class="body-small link">
                        Account
                    </a>
                </li>
                <li class="d-flex align-items-center">
                    <i class="icon icon-arrow-right"></i>
                </li>
                <li>
                    <a href="{{ route('my-account-amc') }}" class="body-small link">
                        AMC Services
                    </a>
                </li>
                <li class="d-flex align-items-center">
                    <i class="icon icon-arrow-right"></i>
                </li>
                <li>
                    <span class="body-small">Service Details</span>
                </li>
            </ul>
        </div>
    </div>
    <!-- /Breakcrumbs -->

    <!-- AMC Service Details -->
    <section class="tf-sp-2">
        <div class="container">
            <div class="row">
                <div class="col-lg-3 d-none d-lg-block">
                    <div class="wrap-sidebar-account">
                        <ul class="my-account-nav content-append">
                            <li><a href="{{ route('my-account') }}" class="my-account-nav-item">Dashboard</a></li>
                            <li><a href="{{ route('my-account-orders') }}" class="my-account-nav-item">Order</a></li>
                            <li><a href="{{ route('my-account-address') }}" class="my-account-nav-item">Address</a></li>
                            <li><a href="{{ route('my-account-edit') }}" class="my-account-nav-item">Account Details</a>
                            </li>
                            <li><a href="{{ route('my-account-password') }}" class="my-account-nav-item">Change Password</a>
                            </li>
                            <li><span class="my-account-nav-item active">AMC</span></li>
                            <li><a href="{{ route('my-account-quotations') }}" class="my-account-nav-item">Quotations</a></li>
                            <li><a href="{{ route('my-account-ticket') }}" class="my-account-nav-item">Support Ticket</a>
                            </li>
                            {{-- <li><a href="{{ route('my-account-non-amc') }}" class="my-account-nav-item">NON AMC</a></li> --}}
                            <li><a href="{{ route('wishlist') }}" class="my-account-nav-item">Wishlist</a></li>
                            @if (Auth::guard('customer_web')->check())
                                <form method="POST" action="{{ route('frontend.logout') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary w-100">Logout</button>
                                </form>
                            @endif
                        </ul>
                    </div>
                </div>

                <div class="col-lg-9">
                    <div class="my-account-content">
                        <!-- Header -->
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h4 class="fw-semibold mb-0">AMC Service Details</h4>
                            <div class="d-flex gap-2">
                                <button type="button" class="tf-btn btn-small d-inline-flex" data-bs-toggle="modal"
                                    data-bs-target="#raiseTicketModal">
                                    <span class="text-white"><i class="fas fa-ticket-alt me-2"></i>Raise Ticket</span>
                                </button>
                                <a href="{{ route('my-account-amc') }}" class="tf-btn btn-small d-inline-flex">
                                    <span class="text-white"><i class="fas fa-arrow-left me-2"></i>Back Request</span>
                                </a>
                            </div>
                        </div>

                        <!-- Service ID & Status -->
                        <div class="card mb-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h5 class="mb-1">Service ID: <span
                                                class="text-primary">{{ $amcService->request_id }}</span></h5>
                                        <p class="text-muted mb-0 small">Created on
                                            {{ $amcService->created_at->format('d M Y, h:i A') }}</p>
                                    </div>
                                    <div>
                                        @php
                                            $statusClass = match ($amcService->status) {
                                                'inactive' => 'badge bg-warning text-dark',
                                                'active' => 'badge bg-success',
                                                'expired' => 'badge bg-danger',
                                                'cancelled' => 'badge bg-danger',
                                                default => 'badge bg-secondary',
                                            };
                                        @endphp
                                        <span
                                            class="{{ $statusClass }} fs-6">{{ ucwords(str_replace('_', ' ', $amcService->status ?? 'Pending')) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Customer Information -->
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-semibold"><i class="fas fa-user me-2"></i>Customer Information</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <p class="mb-2"><strong>Name:</strong>
                                            {{ $amcService->customer->first_name ?? '' }}
                                            {{ $amcService->customer->last_name ?? '' }}</p>
                                        <p class="mb-2"><strong>Email:</strong>
                                            {{ $amcService->customer->email ?? 'N/A' }}</p>
                                        <p class="mb-2"><strong>Phone:</strong>
                                            {{ $amcService->customer->phone ?? 'N/A' }}</p>
                                        <p class="mb-0"><strong>Date of Birth:</strong>
                                            {{ $amcService->customer->dob ? \Carbon\Carbon::parse($amcService->customer->dob)->format('d M Y') : 'N/A' }}
                                        </p>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        @if ($amcService->customer && $amcService->customer->companyDetails)
                                            <p class="mb-2"><strong>Company:</strong>
                                                {{ $amcService->customer->companyDetails->company_name ?? 'N/A' }}</p>
                                            <p class="mb-2"><strong>Company Address:</strong>
                                                {{ $amcService->customer->companyDetails->comp_address1 ?? 'N/A' }} ,
                                                {{ $amcService->customer->companyDetails->comp_address2 ?? '' }} <br>
                                                {{ $amcService->customer->companyDetails->comp_city ?? '' }},
                                                {{ $amcService->customer->companyDetails->comp_state ?? '' }}
                                                - {{ $amcService->customer->companyDetails->comp_pincode ?? '' }},
                                                {{ $amcService->customer->companyDetails->comp_country ?? '' }}
                                            </p>
                                            <p class="mb-2"><strong>GST No:</strong>
                                                {{ $amcService->customer->companyDetails->gst_no ?? 'N/A' }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- AMC Plan Details -->
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-semibold"><i class="fas fa-file-contract me-2"></i>AMC Plan Details</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <p class="mb-2"><strong>Plan Name:</strong>
                                            {{ $amcService->amcPlan->plan_name ?? 'N/A' }}</p>
                                        <p class="mb-2"><strong>Start Date:</strong>
                                            {{ $amcService->startDate ? $amcService->startDate : 'N/A' }}
                                        </p>
                                        <p class="mb-2"><strong>Plan Type:</strong> AMC Service</p>
                                        <p class="mb-2"><strong>Priority Level:</strong> Normal</p>

                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <p class="mb-2"><strong>Plan Duration:</strong>
                                            {{ $amcService->amcPlan->duration ?? 'N/A' }}
                                        </p>
                                        <p class="mb-2">
                                            <strong>End Date:</strong>
                                            {{ $amcService->endDate ? $amcService->endDate : 'N/A' }}
                                        </p>
                                        <p class="mb-2"><strong>Total Visits:</strong>
                                            {{ $amcService->amcPlan->total_visits ?? 'N/A' }}</p>
                                        <p class="mb-0"><strong>Total Amount:</strong> <span
                                                class="text-success fw-bold fs-6">₹{{ number_format($amcService->amcPlan->total_cost ?? 0, 2) }}</span>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Service Branches -->
                        @if ($amcService->customer && $amcService->customer->branches && $amcService->customer->branches->count() > 0)
                            <div class="card mb-3">
                                <div class="card-header bg-light">
                                    <h6 class="mb-0 fw-semibold"><i class="fas fa-map-marker-alt me-2"></i>Service Locations
                                        ({{ $amcService->customer->branches->count() }})</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        @foreach ($amcService->customer->branches as $index => $branch)
                                            <div class="col-md-6 mb-3">
                                                <div class="border rounded p-3 h-100">
                                                    <h6 class="fw-semibold mb-2">
                                                        {{ $branch->branch_name ?? 'Branch ' . ($index + 1) }}</h6>
                                                    <p class="mb-1"><strong>Address:</strong>
                                                        {{ $branch->address1 }}
                                                        @if ($branch->address2)
                                                            {{ $branch->address2 }}
                                                        @endif
                                                    </p>
                                                    <p class="mb-1">{{ $branch->city }}, {{ $branch->state }} -
                                                        {{ $branch->pincode }}, {{ $branch->country }}</p>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- Products Information -->
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-semibold"><i class="fas fa-box me-2"></i>Products
                                    ({{ $amcService->amc_products_count }})</h6>
                            </div>
                            <div class="card-body">
                                @if ($amcService->amcProducts->isEmpty())
                                    <p class="text-muted mb-0">No products added</p>
                                @else
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Product Name</th>
                                                    <th>Type</th>
                                                    <th>Brand</th>
                                                    <th>Model No</th>
                                                    <th>SKU</th>
                                                    <th>HSN</th>
                                                    <th>Purchase Date</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($amcService->amcProducts as $index => $product)
                                                    <tr>
                                                        <td>{{ $index + 1 }}</td>
                                                        <td>{{ $product->name ?? ($product->item_name ?? 'N/A') }}
                                                        </td>
                                                        <td>{{ $product->productType->device_type ?? '-' }}</td>
                                                        <td>{{ $product->brand ?? '-' }}</td>
                                                        <td>{{ $product->model_no ?? '-' }}</td>
                                                        <td>{{ $product->sku ?? '-' }}</td>
                                                        <td>{{ $product->hsn ?? '-' }}</td>
                                                        <td>{{ $product->purchase_date ? \Carbon\Carbon::parse($product->purchase_date)->format('d M Y') : '-' }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Service History Details -->
                        @if ($amcService->amcScheduleMeetings && $amcService->amcScheduleMeetings->count() > 0)
                            <div class="card mb-3">
                                <div class="card-header bg-light">
                                    <h6 class="mb-0 fw-semibold"><i class="fas fa-history me-2"></i>Service History
                                        Details
                                        ({{ $amcService->amcScheduleMeetings->count() }})</h6>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Engineer Name</th>
                                                    <th>Assigned On</th>
                                                    <th>Visit Date</th>
                                                    <th>Work Progress</th>
                                                    <th>Remarks</th>
                                                    <th>Report</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($amcService->amcScheduleMeetings as $index => $meeting)
                                                    @php
                                                        $meetingStatus = strtolower((string) $meeting->status);
                                                        $meetingStatusClass = match ($meetingStatus) {
                                                            'pending' => 'badge bg-warning text-dark',
                                                            'completed' => 'badge bg-success',
                                                            'cancelled' => 'badge bg-danger',
                                                            'in progress', 'in_progress' => 'badge bg-info',
                                                            default => 'badge bg-secondary',
                                                        };
                                                    @endphp
                                                    <tr>
                                                        <td>{{ $index + 1 }}</td>
                                                        <td>
                                                            @if (empty($meeting->activeAssignment))
                                                                {{ $meeting->remoteSupportJob->engineer->first_name ?? 'N/A' }}
                                                                @if ($meeting->remoteSupportJob && $meeting->remoteSupportJob->engineer)
                                                                    {{ $meeting->remoteSupportJob->engineer->last_name ?? '' }}
                                                                @endif
                                                            @else
                                                                {{ $meeting->activeAssignment->engineer->first_name ?? 'N/A' }}
                                                                {{ $meeting->activeAssignment->engineer->last_name ?? '' }}
                                                            @endif
                                                        </td>
                                                        <td>
                                                            {{ $meeting->activeAssignment?->assigned_at?->format('d M Y, h:i A')
                                                                ?? ($meeting->remoteSupportJob?->assigned_at
                                                                    ? \Carbon\Carbon::parse($meeting->remoteSupportJob->assigned_at)->format('d M Y, h:i A')
                                                                    : null)
                                                                ?? 'Not assigned' }}
                                                        </td>
                                                        <td>{{ $meeting->scheduled_at ? \Carbon\Carbon::parse($meeting->scheduled_at)->format('d M Y') : 'N/A' }}
                                                        </td>
                                                        <td>
                                                            <span class="{{ $meetingStatusClass }}">{{ ucwords(str_replace('_', ' ', $meeting->status ?? 'N/A')) }}</span>
                                                            @if ($meeting->completed_at)
                                                                <div class="small text-muted mt-1">Completed:
                                                                    {{ \Carbon\Carbon::parse($meeting->completed_at)->format('d M Y, h:i A') }}</div>
                                                            @elseif ($meeting->activeAssignment?->is_approved_by_engineer)
                                                                <div class="small text-success mt-1">Engineer accepted</div>
                                                            @elseif ($meeting->activeAssignment)
                                                                <div class="small text-warning mt-1">Awaiting engineer approval</div>
                                                            @endif
                                                            @if ($meeting->remoteSupportJob?->status)
                                                                <div class="small text-muted mt-1">Remote support:
                                                                    {{ ucwords(str_replace('_', ' ', $meeting->remoteSupportJob->status)) }}</div>
                                                            @endif
                                                        </td>
                                                        <td>{{ $meeting->remarks ?: ($meeting->remoteSupportJob?->notes ?: 'N/A') }}</td>
                                                        <td>
                                                            @if ($meetingStatus === 'completed' && $meeting->service_request_id)
                                                                <a href="{{ route('service-request.view-amc-service-request', $meeting->service_request_id) }}"
                                                                    class="btn btn-sm btn-primary">
                                                                    View Report
                                                                </a>
                                                            @else
                                                                N/A
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- Additional Notes -->
                        @if ($amcService->additional_notes)
                            <div class="card mb-3">
                                <div class="card-header bg-light">
                                    <h6 class="mb-0 fw-semibold"><i class="fas fa-sticky-note me-2"></i>Additional Notes
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <p class="mb-0">{{ $amcService->additional_notes }}</p>
                                </div>
                            </div>
                        @endif

                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- /AMC Service Details -->

    <!-- Raise Ticket Modal -->
    <div class="modal fade" id="raiseTicketModal" tabindex="-1" aria-labelledby="raiseTicketModalLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="raiseTicketModalLabel">Raise Support Ticket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="raiseTicketForm">
                    @csrf
                    <input type="hidden" name="amc_id" value="{{ $amcService->id }}">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="ticketSubject" class="form-label">Subject <span
                                    class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="ticketSubject" name="subject" required
                                placeholder="Enter issue subject">
                        </div>
                        <div class="mb-3">
                            <label for="ticketDescription" class="form-label">Description</label>
                            <textarea class="form-control" id="ticketDescription" name="description" rows="4"
                                placeholder="Describe your issue in detail"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Submit Ticket</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#raiseTicketForm').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                submitBtn.prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Submitting...'
                );

                $.ajax({
                    url: "{{ route('my-account-amc.ticket.store') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            $('#raiseTicketModal').modal('hide');
                            $('#raiseTicketForm')[0].reset();
                            alert(response.message + '\nTicket No: ' + response.ticket
                                .ticket_no);
                        } else {
                            alert(response.message);
                        }
                    },
                    error: function(xhr) {
                        var errorMessage = 'An error occurred. Please try again.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMessage = xhr.responseJSON.message;
                        }
                        alert(errorMessage);
                    },
                    complete: function() {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                    }
                });
            });
        });
    </script>
@endsection
