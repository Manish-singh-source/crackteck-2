@extends('crm/layouts/master')

@section('content')
    <style>
        .engineer-checkbox {
            margin-right: 10px;
        }

        .supervisor-badge {
            background-color: #ffc107;
            color: #000;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            margin-left: 5px;
        }
    </style>


    @php
        $status = [
            'pending' => 'Pending',
            'active' => 'Active',
            'inactive' => 'Inactive',
            'expired' => 'Expired',
            'cancelled' => 'Cancelled',
            'admin_approved' => 'Admin Approved',
            'assigned_engineer' => 'Assigned Engineer',
            'engineer_approved' => 'Engineer Approved',
            'engineer_not_approved' => 'Engineer Not Approved',
            'in_transfer' => 'In Transfer',
            'transferred' => 'Transferred',
            'in_progress' => 'In Progress',
            'picking' => 'Picking',
            'picked' => 'Picked',
            'completed' => 'Completed',
            'on_hold' => 'On Hold',
        ];

        $statusColor = [
            'pending' => 'bg-warning-subtle text-warning',
            'active' => 'bg-success-subtle text-success',
            'inactive' => 'bg-secondary-subtle text-secondary',
            'expired' => 'bg-danger-subtle text-danger',
            'cancelled' => 'bg-danger-subtle text-danger',
            'admin_approved' => 'bg-success-subtle text-success',
            'assigned_engineer' => 'bg-primary-subtle text-primary',
            'engineer_approved' => 'bg-success-subtle text-success',
            'engineer_not_approved' => 'bg-danger-subtle text-danger',
            'in_transfer' => 'bg-info-subtle text-info',
            'transferred' => 'bg-success-subtle text-success',
            'in_progress' => 'bg-info-subtle text-info',
            'picking' => 'bg-success-subtle text-success',
            'picked' => 'bg-success-subtle text-success',
            'completed' => 'bg-success-subtle text-success',
            'on_hold' => 'bg-warning-subtle text-warning',
        ];
    @endphp

    <div class="content">
        <div class="container-fluid">
            <div class="row py-3">
                <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                    <div class="flex-grow-1">
                        <h4 class="fs-18 fw-semibold m-0">View AMC Contract</h4>
                    </div>
                </div>
                <div class="col-xl-12 mx-auto">
                    @include('crm.partials.flash')

                    <!-- Customer Details Card -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">Customer Personal Details</h5>
                                <div>
                                    <span class="fw-bold text-dark">{{ $amcRequest->request_id }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Customer Name:</span>
                                            <span>{{ $amcRequest->customer->first_name ?? '' }}
                                                {{ $amcRequest->customer->last_name ?? '' }}
                                                @if ($amcRequest->customer)
                                                    @canroute('customer.view')<a href="{{ route('customer.view', $amcRequest->customer->id) }}" class="small">Open customer</a>@endcanroute
                                                @endif
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Contact No:</span>
                                            <span>{{ $amcRequest->customer->phone ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Email:</span>
                                            <span>{{ $amcRequest->customer->email ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">DOB:</span>
                                            <span>{{ $amcRequest->customer?->dob }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Customer Type:</span>
                                            @if ($amcRequest->customer?->customer_type == 'ecommerce')
                                                <span>E-commerce</span>
                                            @elseif ($amcRequest->customer?->customer_type == 'amc')
                                                <span>AMC</span>
                                            @elseif ($amcRequest->customer?->customer_type == 'both')
                                                <span>Both</span>
                                            @elseif ($amcRequest->customer?->customer_type == 'offline')
                                                <span>Offline</span>
                                            @endif
                                        </li>
                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Company Name:</span>
                                            <span>{{ $amcRequest->customer?->companyDetails?->company_name ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">GST No:</span>
                                            <span>{{ $amcRequest->customer?->companyDetails?->gst_no ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">PAN No:</span>
                                            <span>{{ $amcRequest->customer?->panCardDetails?->pan_number ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Status:</span>
                                            @php $index = $amcRequest->status; @endphp
                                            <span class="badge {{ $statusColor[$index] }} fw-semibold">
                                                {{ $status[$index] }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Visit Date:</span>
                                            @php $nextVisit = $amcRequest->amcScheduleMeetings->whereIn('status', ['scheduled', 'in_progress'])->sortBy('scheduled_at')->first(); @endphp
                                            <span>{{ $amcRequest->reschedule_date ?? $amcRequest->visit_date ?? ($nextVisit?->scheduled_at ? \Carbon\Carbon::parse($nextVisit->scheduled_at)->format('d M Y') . ' (next visit)' : 'N/A') }}</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- AMC Contract Details Card: plan, contract dates and renewal -->
                    @php
                        $contractStart = $amcRequest->contractStart();
                        $contractEnd = $amcRequest->contractEnd();
                        $daysToRenewal = $amcRequest->daysToRenewal();
                        $renewalBadge = [
                            'expired' => ['Expired ' . abs((int) $daysToRenewal) . ' day(s) ago', 'danger'],
                            'renewal_due' => ['Renewal due in ' . $daysToRenewal . ' day(s)', 'warning'],
                            'running' => [$daysToRenewal . ' day(s) to renewal', 'success'],
                            'unknown' => ['Plan duration not set', 'secondary'],
                        ][$amcRequest->renewalState()];
                        $visitsDone = $amcRequest->amcScheduleMeetings->where('status', 'completed')->count();
                        $visitsTotal = $amcRequest->amcScheduleMeetings->count();
                    @endphp
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">AMC Contract Details</h5>
                                <span class="badge bg-{{ $renewalBadge[1] }}-subtle text-{{ $renewalBadge[1] }} fs-12">{{ $renewalBadge[0] }}</span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">AMC Plan:</span>
                                            <span>{{ $amcRequest->amcPlan->plan_name ?? 'N/A' }}
                                                @if ($amcRequest->amcPlan?->plan_code)
                                                    <small class="text-muted">({{ $amcRequest->amcPlan->plan_code }})</small>
                                                @endif
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">AMC Type:</span>
                                            <span>{{ ucfirst($amcRequest->amc_type ?? 'onsite') }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Duration:</span>
                                            <span>{{ $amcRequest->amcPlan?->duration ? $amcRequest->amcPlan->duration . ' month(s)' : 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Visits Completed:</span>
                                            <span>{{ $visitsDone }} of {{ $visitsTotal }}</span>
                                        </li>
                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Contract Start:</span>
                                            <span>{{ $contractStart?->format('d M Y') ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Contract End:</span>
                                            <span>{{ $contractEnd?->format('d M Y') ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Renewal Date:</span>
                                            <span>{{ $contractEnd?->copy()->addDay()->format('d M Y') ?? 'N/A' }}</span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex gap-3">
                                            <span class="fw-semibold">Payment:</span>
                                            <span>{{ $amcRequest->payment_status ? ucfirst($amcRequest->payment_status) : 'N/A' }}
                                                @if ($amcRequest->payment_amount)
                                                    · ₹{{ number_format((float) $amcRequest->payment_amount, 2) }}
                                                @endif
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Customer Address Details Card -->
                    @if ($amcRequest->amc_type == 'onsite')
                        <div class="card">
                            <div class="card-header border-bottom-dashed">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h5 class="card-title mb-0">Customer Address Details</h5>
                                </div>
                            </div>

                            <div class="card-body">
                                <div class="row">
                                    <div class="col-lg-6">
                                        <ul class="list-group list-group-flush">
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">Branch Name:</span>
                                                <span>{{ $amcRequest->customerAddress->branch_name ?? 'N/A' }}</span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">Address Line 1:</span>
                                                <span>{{ $amcRequest->customerAddress->address1 ?? 'N/A' }}</span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">Address Line 2:</span>
                                                <span>{{ $amcRequest->customerAddress->address2 ?? 'N/A' }}</span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">State:</span>
                                                <span>{{ $amcRequest->customerAddress->state ?? 'N/A' }}</span>
                                            </li>
                                        </ul>
                                    </div>
                                    <div class="col-lg-6">
                                        <ul class="list-group list-group-flush">
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">Country:</span>
                                                <span>{{ $amcRequest->customerAddress->country ?? 'N/A' }}</span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">City:</span>
                                                <span>{{ $amcRequest->customerAddress->city ?? 'N/A' }}</span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex gap-3">
                                                <span class="fw-semibold">Pin Code:</span>
                                                <span>{{ $amcRequest->customerAddress->pincode ?? 'N/A' }}</span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Support Tickets Section --}}
                    @if (isset($amcTickets))
                        <div class="card mt-3">
                            <div class="card-header border-bottom-dashed">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h5 class="card-title mb-0">Breakdown Requests / Support Tickets ({{ $amcTickets->count() }})</h5>
                                    @if ($amcRequest->status == 'active' && $amcRequest->renewalState() !== 'expired')
                                        <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#breakdownModal">
                                            <i class="mdi mdi-alert-circle-outline"></i> Raise Breakdown Request
                                        </button>
                                    @endif
                                </div>
                            </div>

                            {{-- Breakdown request raised by staff for a covered device --}}
                            <div class="modal fade" id="breakdownModal" tabindex="-1" aria-labelledby="breakdownModalLabel" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form class="modal-content" method="POST" action="{{ route('amcs-request.store-breakdown', $amcRequest->id) }}">
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="breakdownModalLabel">Raise Breakdown Request</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">Covered Device</label>
                                                <select name="amc_product_id" class="form-select">
                                                    <option value="">Whole contract / not device specific</option>
                                                    @foreach ($amcRequest->amcProducts as $product)
                                                        <option value="{{ $product->id }}">{{ $product->name }} {{ $product->model_no ? '· ' . $product->model_no : '' }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Subject <span class="text-danger">*</span></label>
                                                <input type="text" name="subject" class="form-control" maxlength="255" required placeholder="e.g. Laptop not powering on">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Problem Description <span class="text-danger">*</span></label>
                                                <textarea name="description" class="form-control" rows="3" required></textarea>
                                            </div>
                                            <div class="mb-1">
                                                <label class="form-label">Priority</label>
                                                <select name="priority" class="form-select">
                                                    <option value="low">Low</option>
                                                    <option value="medium" selected>Medium</option>
                                                    <option value="high">High</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-danger">Create Request</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-sm table-nowrap card-table">
                                        <thead>
                                            <tr>
                                                <th>Ticket No</th>
                                                <th>Subject</th>
                                                <th>Priority</th>
                                                <th>Status</th>
                                                <th>Date</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @if ($amcTickets->isEmpty())
                                                <tr><td colspan="6" class="text-center text-muted py-3">No breakdown requests for this AMC.</td></tr>
                                            @endif
                                            @foreach ($amcTickets as $ticket)
                                                <tr>
                                                    <td>{{ $ticket->ticket_no }}</td>
                                                    <td>{{ $ticket->subject }}
                                                        @if ($ticket->product_name)
                                                            <div class="text-muted small">{{ $ticket->product_name }}</div>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @php
                                                            $priorityClass = match ($ticket->priority) {
                                                                'high' => 'bg-danger-subtle text-danger',
                                                                'medium' => 'bg-warning-subtle text-warning',
                                                                'low' => 'bg-info-subtle text-info',
                                                                default => 'bg-secondary-subtle text-secondary',
                                                            };
                                                        @endphp
                                                        <span
                                                            class="badge {{ $priorityClass }}">{{ ucfirst($ticket->priority) }}</span>
                                                    </td>
                                                    <td>
                                                        @php
                                                            $statusClass = match ($ticket->status) {
                                                                'pending' => 'bg-danger-subtle text-danger',
                                                                'in_progress' => 'bg-warning-subtle text-warning',
                                                                'resolved' => 'bg-success-subtle text-success',
                                                                default => 'bg-secondary-subtle text-secondary',
                                                            };
                                                        @endphp
                                                        <span
                                                            class="badge {{ $statusClass }}">{{ ucfirst(str_replace('_', ' ', $ticket->status)) }}</span>
                                                    </td>
                                                    <td>{{ $ticket->created_at->format('Y-m-d') }}</td>
                                                    <td>
                                                        @if ($ticket->status == 'pending')
                                                            <button class="btn btn-sm btn-warning"
                                                                onclick="updateTicketStatus({{ $ticket->id }}, 'in_progress')">
                                                                <i class="mdi mdi-progress-clock"></i> In Progress
                                                            </button>
                                                        @elseif($ticket->status == 'in_progress')
                                                            <button class="btn btn-sm btn-success"
                                                                onclick="updateTicketStatus({{ $ticket->id }}, 'resolved')">
                                                                <i class="mdi mdi-check-circle"></i> Resolve
                                                            </button>
                                                        @else
                                                            <span
                                                                class="badge bg-success-subtle text-success">Resolved</span>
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

                    {{-- Service Visits History Details --}}
                    {{-- Always visible: the visit history must stay readable after the contract ends --}}
                    @if (true)
                        <div class="card" id="amc-visits">
                            <div class="card-header border-bottom-dashed">
                                <div class="d-flex flex-row justify-content-between align-items-center">
                                    <div>
                                        <h5 class="card-title flex-grow-1 mb-0">
                                            Visit Schedule &amp; Service History
                                        </h5>
                                        <small class="text-muted">Planned maintenance visits of this contract with engineer, status and maintenance report.</small>
                                    </div>
                                    <div class="d-flex flex-row justify-content-between align-items-center gap-2">
                                        <div>
                                            @if ($amcRequest->status == 'active')
                                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                                data-bs-target="#addVisitModal2">Assign Remote Engineer</button>
                                            @endif
                                            <!-- Modal -->

                                            <div class="modal fade" id="addVisitModal2" tabindex="-1"
                                                aria-labelledby="addVisitModalLabel2" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">

                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="addVisitModalLabel2">Assign
                                                                Remote Engineer</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                                aria-label="Close"></button>
                                                        </div>


                                                        <div class="modal-body p-3">
                                                            <form method="POST"
                                                                action="{{ route('service-request.assign-quick-service-remote-engineer') }}">
                                                                @csrf
                                                                <input type="hidden" name="service_request_id"
                                                                    value="{{ $amcRequest->id }}">
                                                                <input type="hidden" name="request_type" value="amc">

                                                                <div id="individualSection">
                                                                    <div class="mb-3">
                                                                        <label for="engineer_id" class="form-label">Select
                                                                            Remote
                                                                            Engineer</label>
                                                                        <select name="engineer_id" id="engineer_id"
                                                                            class="form-select">
                                                                            <option value="">--Select Remote
                                                                                Engineer--</option>
                                                                            @foreach ($remoteEngineers as $engineer)
                                                                                <option value="{{ $engineer->id }}">
                                                                                    {{ $engineer->first_name }}
                                                                                    {{ $engineer->last_name }}
                                                                                    — {{ ucwords(str_replace('_', ' ', $engineer->staff_role)) }}
                                                                                </option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="d-flex justify-content-end align-item-end">
                                                                    <button type="submit" class="btn btn-primary">
                                                                        <i class="mdi mdi-account-plus"></i> Assign
                                                                        Engineer
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card-body">
                                <table class="table table-striped table-borderless dt-responsive nowrap">
                                    <thead>
                                        <tr>
                                            <th>Visit</th>
                                            <th>Engineer Name</th>
                                            <th>Service Type</th>
                                            <th>Visit/Remote Support Date</th>
                                            <th>Issue Type</th>
                                            <th>Maintenance Report</th>
                                            <th>Status</th>
                                            <th>Action </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @if ($amcRequest->amcScheduleMeetings->isEmpty())
                                            <tr><td colspan="8" class="text-center text-muted py-3">No visits are scheduled for this AMC.</td></tr>
                                        @endif

                                        @foreach ($amcRequest->amcScheduleMeetings->sortBy('scheduled_at')->values() as $index => $meeting)
                                            @php
                                                $visitEngineer = $meeting->activeAssignment?->engineer ?? $meeting->remoteSupportJob?->engineer;
                                                $visitMode = $meeting->activeAssignment ? 'Onsite' : ($meeting->remoteSupportJob ? 'Remote' : ucfirst($amcRequest->amc_type ?? 'onsite'));
                                                $visitOpen = $meeting->status !== 'completed' && $amcRequest->status == 'active';
                                            @endphp
                                            <tr class="align-middle">
                                                <td>
                                                    {{ $meeting->visits_count ?? $index + 1 }}
                                                </td>
                                                <td>
                                                    {{ $visitEngineer ? trim($visitEngineer->first_name . ' ' . $visitEngineer->last_name) : 'Not assigned' }}
                                                </td>
                                                <td>
                                                    {{ $visitMode }}
                                                </td>
                                                <td>{{ $meeting->scheduled_at ? \Carbon\Carbon::parse($meeting->scheduled_at)->format('d M Y') : 'N/A' }}
                                                    @if ($meeting->rescheduled_at)
                                                        <div class="text-muted small">was {{ \Carbon\Carbon::parse($meeting->rescheduled_at)->format('d M Y') }}</div>
                                                    @endif
                                                    @if ($meeting->completed_at)
                                                        <div class="text-success small">done {{ \Carbon\Carbon::parse($meeting->completed_at)->format('d M Y') }}</div>
                                                    @endif
                                                </td>
                                                <td>
                                                    Maintenance
                                                </td>
                                                <td style="white-space: normal; max-width: 280px;">
                                                    @if ($meeting->report)
                                                        <div class="small" style="white-space: pre-line">{{ $meeting->report }}</div>
                                                        @if ($meeting->remarks)
                                                            <div class="text-muted small">Remarks: {{ $meeting->remarks }}</div>
                                                        @endif
                                                    @endif
                                                    @if ($meeting->service_request_id)
                                                        <a href="{{ route('service-request.view-amc-service-request', $meeting->service_request_id) }}"
                                                            class="btn btn-sm btn-outline-primary mt-1">
                                                            {{ $meeting->status == 'completed' ? 'Engineer Report' : 'Visit Case' }}
                                                        </a>
                                                    @elseif (! $meeting->report)
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @php
                                                        $status = [
                                                            'scheduled' => 'Scheduled',
                                                            'in_progress' => 'In Progress',
                                                            'completed' => 'Completed',
                                                            'missed' => 'Missed',
                                                        ];

                                                        $statusColor = [
                                                            'scheduled' => 'bg-warning-subtle text-warning',
                                                            'in_progress' => 'bg-info-subtle text-info',
                                                            'completed' => 'bg-success-subtle text-success',
                                                            'missed' => 'bg-danger-subtle text-danger',
                                                        ];

                                                    @endphp
                                                    <span class="badge {{ $statusColor[$meeting->status] ?? 'bg-secondary-subtle text-secondary' }} fw-semibold">
                                                        {{ $status[$meeting->status] ?? ucfirst((string) $meeting->status) }}
                                                    </span>
                                                </td>
                                                <td>
                                                    @if ($visitOpen)
                                                        <div class="d-flex flex-wrap gap-1">
                                                            {{-- Remote AMCs use "Assign Remote Engineer" above; onsite visits are assigned per visit. --}}
                                                            @if ($amcRequest->amc_type !== 'remote')
                                                            <button class="btn btn-sm btn-primary" data-bs-toggle="modal"
                                                                data-bs-target="#assignVisitModal"
                                                                data-visit-id="{{ $meeting->id }}"
                                                                data-visit-label="Visit {{ $meeting->visits_count }} · {{ $meeting->scheduled_at ? \Carbon\Carbon::parse($meeting->scheduled_at)->format('d M Y') : '' }}"
                                                                data-engineer-id="{{ $meeting->activeAssignment?->engineer_id }}">
                                                                {{ $meeting->activeAssignment ? 'Re-assign' : 'Assign Engineer' }}
                                                            </button>
                                                            @endif
                                                            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                                                data-bs-target="#rescheduleModal"
                                                                data-reschedule-id="{{ $meeting->id }}"
                                                                data-scheduled-time="{{ $meeting->scheduled_at }}">
                                                                Re-Schedule
                                                            </button>
                                                            <button class="btn btn-sm btn-success" data-bs-toggle="modal"
                                                                data-bs-target="#completeVisitModal"
                                                                data-visit-id="{{ $meeting->id }}"
                                                                data-visit-label="Visit {{ $meeting->visits_count }} · {{ $meeting->scheduled_at ? \Carbon\Carbon::parse($meeting->scheduled_at)->format('d M Y') : '' }}">
                                                                Complete
                                                            </button>
                                                        </div>
                                                    @else
                                                        <span class="text-muted small">—</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif


                    <!-- Assign Onsite Engineer to a Visit Modal -->
                    <div class="modal fade" id="assignVisitModal" tabindex="-1" aria-labelledby="assignVisitModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <form class="modal-content" method="POST" action="{{ route('amc-services.assign-visit-engineer') }}">
                                @csrf
                                <input type="hidden" name="amc_schedule_meeting_id" id="assignVisitMeetingId">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="assignVisitModalLabel">Assign Engineer to Visit</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="text-muted small mb-2" id="assignVisitLabel"></p>
                                    <label class="form-label">Engineer <span class="text-danger">*</span></label>
                                    <select name="engineer_id" id="assignVisitEngineer" class="form-select" required>
                                        <option value="">-- Select Engineer --</option>
                                        @foreach ($engineers as $engineer)
                                            <option value="{{ $engineer->id }}">{{ $engineer->first_name }} {{ $engineer->last_name }}</option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted d-block mt-2">The engineer sees this visit in the engineer app and completes it there; you can also complete it here.</small>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Assign</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Complete Visit + Maintenance Report Modal -->
                    <div class="modal fade" id="completeVisitModal" tabindex="-1" aria-labelledby="completeVisitModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <form class="modal-content" method="POST" id="completeVisitForm" action="">
                                @csrf
                                <div class="modal-header">
                                    <h5 class="modal-title" id="completeVisitModalLabel">Complete Visit</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="text-muted small mb-2" id="completeVisitLabel"></p>
                                    <div class="mb-3">
                                        <label class="form-label">Maintenance Report <span class="text-danger">*</span></label>
                                        <textarea name="report" class="form-control" rows="4" required maxlength="5000"
                                            placeholder="Work done, condition of each device, parts replaced, recommendations"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Remarks</label>
                                        <input type="text" name="remarks" class="form-control" maxlength="1000">
                                    </div>
                                    <div>
                                        <label class="form-label">Completed On</label>
                                        <input type="date" name="completed_at" class="form-control" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}">
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success">Mark Completed</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Re-Schedule Visit Modal -->
                    <div class="modal fade" id="rescheduleModal" tabindex="-1" aria-labelledby="rescheduleModalLabel"
                        aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form action="{{ route('amcs-request.reschedule') }}" method="POST">
                                    @csrf
                                    @method('POST')

                                    <input type="hidden" name="amc_schedule_meeting_id" id="rescheduleModalMeetingId"
                                        value="">
                                    <input type="hidden" name="request_type" value="amc">

                                    <div class="modal-header">
                                        <h5 class="modal-title" id="rescheduleModalLabel">
                                            Reschedule Appointment</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                            aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body p-2">
                                        <p>Please enter new schedule date:</p>
                                        <input type="date" id="newSchedule" class="form-control"
                                            placeholder="Enter new date/time" name="new_date" min="{{ now()->toDateString() }}" @if ($amcRequest->contractEnd()) max="{{ $amcRequest->contractEnd()->toDateString() }}" @endif required>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="submit" class="btn btn-success">Submit</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    @include('crm.active-amcs.partials.lifecycle')

                    {{-- Product Details Card --}}
                    <div class="card mt-3">
                        <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="card-title mb-0">Product Information</h5>
                            <div class="d-flex gap-1">
                                @foreach (\App\Services\AmcInvoiceService::invoices($amcRequest->id)->get(['id', 'invoice_number']) as $amcInvoice)
                                    @canroute('amc-invoices.show')<a href="{{ route('amc-invoices.show', $amcInvoice->id) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="mdi mdi-file-document"></i> Invoice {{ $amcInvoice->invoice_number }}</a>@endcanroute
                                @endforeach
                                @if ($amcRequest->status !== 'cancelled' && \App\Services\AmcInvoiceService::toInvoice($amcRequest) > 0)
                                    @canroute('amc-invoices.generate')<form method="POST" action="{{ route('amc-invoices.generate', $amcRequest->id) }}">@csrf<button class="btn btn-sm btn-outline-success"><i class="mdi mdi-file-document-plus"></i> Raise invoice</button></form>@endcanroute
                                @endif
                                @canroute('amcs-request.device-barcode')<form method="POST" action="{{ route('amcs-request.device-barcode', $amcRequest->id) }}">@csrf<button class="btn btn-sm btn-outline-primary"><i class="mdi mdi-barcode"></i> Generate device barcodes</button></form>@endcanroute
                                @canroute('amcs-request.barcode-labels')<a href="{{ route('amcs-request.barcode-labels', $amcRequest->id) }}" target="_blank" class="btn btn-sm btn-outline-dark"><i class="mdi mdi-printer"></i> Labels</a>@endcanroute
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Sr No</th>
                                            <th>Product Image</th>
                                            <th>Product Name</th>
                                            <th>Serial / SKU</th>
                                            <th>MAC Address</th>
                                            <th>Type</th>
                                            <th>Model No</th>
                                            <th>Purchase Date</th>
                                            <th>Brand</th>
                                            <th>Barcode</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($amcRequest->amcProducts as $index => $product)
                                            <tr>
                                                <td>{{ $index + 1 }}</td>
                                                <td>
                                                    @if($product->images)
                                                        @if(is_array($product->images))
                                                            <img src="/{{ $product->images[0] ?? '' }}" alt="Product Image" style="width: 50px; height: 50px; object-fit: cover;">
                                                        @else
                                                            <img src="{{ $product->images }}" alt="Product Image" style="width: 50px; height: 50px; object-fit: cover;">
                                                        @endif
                                                    @else
                                                        N/A
                                                    @endif
                                                </td>
                                                <td>{{ $product->name ?? 'N/A' }}</td>
                                                <td>{{ $product->sku ?: 'N/A' }}</td>
                                                <td>{{ $product->mac_address ?? 'N/A' }}</td>
                                                <td>{{ $product->productType?->device_type ?? ($product->type ?: '-') }}</td>
                                                <td>{{ $product->model_no ?? '-' }}</td>
                                                <td>{{ $product->purchase_date ?? '-' }}</td>
                                                <td>{{ is_numeric($product->brand) ? (\App\Models\Brand::whereKey($product->brand)->value('name') ?? $product->brand) : ($product->brand ?? '-') }}</td>
                                                <td class="font-monospace small">{{ $product->barcode ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        // Handle reschedule modal - set meeting ID when modal opens
        const rescheduleModal = document.getElementById('rescheduleModal');
        if (rescheduleModal) {
            rescheduleModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget; // Button that triggered the modal
                const meetingId = button.getAttribute('data-reschedule-id');
                const inputField = document.getElementById('rescheduleModalMeetingId');
                inputField.value = meetingId;
                const current = button.getAttribute('data-scheduled-time');
                if (current) {
                    document.getElementById('newSchedule').value = current.substring(0, 10);
                }
            });
        }

        // Assign engineer to one visit
        const assignVisitModal = document.getElementById('assignVisitModal');
        if (assignVisitModal) {
            assignVisitModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                document.getElementById('assignVisitMeetingId').value = button.getAttribute('data-visit-id');
                document.getElementById('assignVisitLabel').textContent = button.getAttribute('data-visit-label');
                document.getElementById('assignVisitEngineer').value = button.getAttribute('data-engineer-id') || '';
            });
        }

        // Complete one visit with its maintenance report
        const completeVisitModal = document.getElementById('completeVisitModal');
        if (completeVisitModal) {
            const completeUrl = "{{ route('amc-services.complete-visit', ':id') }}";
            completeVisitModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                document.getElementById('completeVisitForm').action = completeUrl.replace(':id', button.getAttribute('data-visit-id'));
                document.getElementById('completeVisitLabel').textContent = button.getAttribute('data-visit-label');
            });
        }

        $(document).ready(function() {
            // Toggle between Individual and Group sections
            $('input[name="assignment_type"]').change(function() {
                if ($(this).val() === 'individual') {
                    $('#individualSection').show();
                    $('#groupSection').hide();
                    // Clear group fields
                    $('#group_name').val('');
                    $('.engineer-checkbox').prop('checked', false);
                    $('input[name="supervisor_id"]').prop('checked', false);
                } else {
                    $('#individualSection').hide();
                    $('#groupSection').show();
                    // Clear individual field
                    $('#engineer_id').val('');
                }
            });

            // Sync checkbox with supervisor radio
            $('.engineer-checkbox').change(function() {
                const engineerId = $(this).val();
                const supervisorRadio = $('input[name="supervisor_id"][value="' + engineerId + '"]');

                if (!$(this).is(':checked')) {
                    // If unchecked, also uncheck supervisor radio
                    supervisorRadio.prop('checked', false);
                }
            });

            // Ensure supervisor is also checked as engineer
            $('input[name="supervisor_id"]').change(function() {
                const engineerId = $(this).val();
                const engineerCheckbox = $('.engineer-checkbox[value="' + engineerId + '"]');

                if (!engineerCheckbox.is(':checked')) {
                    engineerCheckbox.prop('checked', true);
                }
            });

            // Form submission
            $('#assignEngineerForm').submit(function(e) {
                e.preventDefault();

                const assignmentType = $('input[name="assignment_type"]:checked').val();

                // Validation
                if (assignmentType === 'individual') {
                    if (!$('#engineer_id').val()) {
                        alert('Please select an engineer');
                        return;
                    }
                } else if (assignmentType === 'group') {
                    if (!$('#group_name').val()) {
                        alert('Please enter group name');
                        return;
                    }

                    const checkedEngineers = $('.engineer-checkbox:checked').length;
                    if (checkedEngineers === 0) {
                        alert('Please select at least one engineer');
                        return;
                    }

                    if (!$('input[name="supervisor_id"]:checked').val()) {
                        alert('Please select a supervisor');
                        return;
                    }
                }

                // Submit via AJAX
                const formData = $(this).serialize();

                console.log(formData)
                $.ajax({
                    url: '{{ route('service-request.assign-quick-service-engineer') }}',
                    method: 'POST',
                    data: formData,
                    success: function(response) {
                        // console.log('Assignment Response:', response);
                        if (response.success) {
                            let message = response.message;
                            if (response.status_updated) {
                                message += '\n\nStatus Updated:';
                                message += '\nOld Status: ' + response.old_status;
                                message += '\nNew Status: ' + response.new_status +
                                    ' (Assigned Engineer)';
                            }
                            alert(message);
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        console.error('Assignment Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error assigning engineer. Please try again.';
                        alert(error);
                    }
                });
            });

            // Modal Assign Engineer Form Handling (AMC modal)
            // Toggle between Individual and Group sections inside modal
            $('input[name="assignment_type_modal"]').change(function() {
                if ($(this).val() === 'individual') {
                    $('#individualSectionModal').show();
                    $('#groupSectionModal').hide();
                    // Clear group fields
                    $('#group_name_modal').val('');
                    $('.engineer-checkbox-modal').prop('checked', false);
                    $('input[name="supervisor_id"]').prop('checked', false);
                } else {
                    $('#individualSectionModal').hide();
                    $('#groupSectionModal').show();
                    // Clear individual field
                    $('#engineer_id_modal').val('');
                }
            });

            // Sync checkbox with supervisor radio (modal)
            $(document).on('change', '.engineer-checkbox-modal', function() {
                const engineerId = $(this).val();
                const supervisorRadio = $('input[name="supervisor_id"][value="' + engineerId + '"]');

                if (!$(this).is(':checked')) {
                    supervisorRadio.prop('checked', false);
                }
            });

            // Ensure supervisor is also checked as engineer (modal)
            $(document).on('change', 'input[name="supervisor_id"]', function() {
                const engineerId = $(this).val();
                const engineerCheckbox = $('.engineer-checkbox-modal[value="' + engineerId + '"]');

                if (!engineerCheckbox.is(':checked')) {
                    engineerCheckbox.prop('checked', true);
                }
            });

            // Modal form submission
            $('#assignEngineerModalForm').submit(function(e) {
                e.preventDefault();

                const assignmentType = $('input[name="assignment_type_modal"]:checked').val();

                // Validation
                if (assignmentType === 'individual') {
                    if (!$('#engineer_id_modal').val()) {
                        alert('Please select an engineer');
                        return;
                    }
                } else if (assignmentType === 'group') {
                    if (!$('#group_name_modal').val()) {
                        alert('Please enter group name');
                        return;
                    }

                    const checkedEngineers = $('.engineer-checkbox-modal:checked').length;
                    if (checkedEngineers === 0) {
                        alert('Please select at least one engineer');
                        return;
                    }

                    if (!$('input[name="supervisor_id"]:checked').val()) {
                        alert('Please select a supervisor');
                        return;
                    }
                }

                // Submit via AJAX
                const formData = $(this).serialize();
                console.log(formData)
                debugger;
                $.ajax({
                    url: '{{ route('service-request.assign-quick-service-engineer') }}',
                    method: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            alert(response.message);
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        console.error('Assignment Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error assigning engineer. Please try again.';
                        alert(error);
                    }
                });
            });
        });

        // Pickup Assignment Form Handling
        $(document).ready(function() {
            // Show/hide delivery man or engineer section based on person type selection
            function updatePersonTypeSections() {
                var selectedType = $('input[name="assigned_person_type"]:checked').val();
                if (selectedType === 'delivery_man') {
                    $('#deliveryManSection').show();
                    $('#engineerSection').hide();
                    $('#assigned_person_id').prop('required', true);
                    $('#engineer_assigned_person_id').prop('required', false);
                } else {
                    $('#deliveryManSection').hide();
                    $('#engineerSection').show();
                    $('#assigned_person_id').prop('required', false);
                    $('#engineer_assigned_person_id').prop('required', true);
                }
            }

            // Initialize on page load
            updatePersonTypeSections();

            // Handle person type change
            $('input[name="assigned_person_type"]').change(function() {
                updatePersonTypeSections();
            });

            // Handle admin pickup action form submission
            $('#adminPickupActionForm').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                // Validate action is selected
                var action = $('#admin_action').val();
                if (!action) {
                    alert('Please select an action (Approve or Cancel)');
                    return;
                }

                submitBtn.prop('disabled', true).html(
                    '<i class="mdi mdi-loading mdi-spin"></i> Processing...');

                $.ajax({
                    url: "{{ route('service-request.pickup-admin-action') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        submitBtn.prop('disabled', false).html(originalBtnText);

                        if (response.success) {
                            alert('Action completed successfully!');
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                        console.error('Admin Action Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error processing admin action. Please try again.';
                        alert(error);
                    }
                });
            });

            // Handle pickup assignment form submission
            $('#assignPickupForm').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                // Validate assigned_person_type is selected
                var assignedPersonType = $('input[name="assigned_person_type"]:checked').val();
                if (!assignedPersonType) {
                    alert('Please select an Assigned Person Type (Delivery Man or Engineer)');
                    return;
                }

                submitBtn.prop('disabled', true).html(
                    '<i class="mdi mdi-loading mdi-spin"></i> Processing...');

                $.ajax({
                    url: "{{ route('service-request.assign-pickup') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        submitBtn.prop('disabled', false).html(originalBtnText);

                        if (response.success) {
                            alert('Pickup assigned successfully!');
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                        console.error('Pickup Assignment Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error assigning pickup. Please try again.';
                        alert(error);
                    }
                });
            });

            // Handle pickup received form submission
            $('[id^="pickupReceivedForm_"]').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                if (!confirm(
                        'Are you sure you want to mark this pickup as received? This will update the product and service request status to picked.'
                    )) {
                    return;
                }

                submitBtn.prop('disabled', true).html(
                    '<i class="mdi mdi-loading mdi-spin"></i> Processing...');

                $.ajax({
                    url: "{{ route('service-request.pickup-received') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        submitBtn.prop('disabled', false).html(originalBtnText);

                        if (response.success) {
                            alert('Pickup marked as received successfully!');
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                        console.error('Pickup Received Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error processing received action. Please try again.';
                        alert(error);
                    }
                });
            });

            // Handle return picked form submission
            $('[id^="returnPickedForm_"]').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                if (!confirm('Are you sure you want to mark this return as picked?')) {
                    return;
                }

                submitBtn.prop('disabled', true).html(
                    '<i class="mdi mdi-loading mdi-spin"></i> Processing...');

                $.ajax({
                    url: "{{ route('service-request.return-picked') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        submitBtn.prop('disabled', false).html(originalBtnText);

                        if (response.success) {
                            alert('Return marked as picked successfully!');
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                        console.error('Return Picked Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error processing return picked action. Please try again.';
                        alert(error);
                    }
                });
            });
        });

        // Function to add new diagnosis item
        function addDiagnosisItem(pickupId) {
            const container = document.getElementById('diagnosisListContainer_' + pickupId);
            const itemCount = container.querySelectorAll('.diagnosis-item').length;

            const newItem = document.createElement('div');
            newItem.className = 'diagnosis-item mb-2 p-2 border rounded bg-white';
            newItem.innerHTML = `
                <div class="row g-2">
                    <div class="col-md-4">
                        <input type="text" name="diagnosis_list[${itemCount}][component]" class="form-control" placeholder="Component Name" required>
                    </div>
                    <div class="col-md-5">
                        <input type="text" name="diagnosis_list[${itemCount}][report]" class="form-control" placeholder="Report" required>
                    </div>
                    <div class="col-md-3">
                        <select name="diagnosis_list[${itemCount}][status]" class="form-select" required>
                            <option value="working">Working</option>
                            <option value="not_working">Not Working</option>
                            <option value="picking">Picking</option>
                        </select>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-danger mt-2" onclick="removeDiagnosisItem(this)">
                    <i class="mdi mdi-delete"></i> Remove
                </button>
            `;

            container.appendChild(newItem);
        }

        // Function to remove diagnosis item
        function removeDiagnosisItem(button) {
            const item = button.closest('.diagnosis-item');
            if (item.parentElement.querySelectorAll('.diagnosis-item').length > 1) {
                item.remove();
            } else {
                alert('You must have at least one diagnosis item.');
            }
        }

        // Handle diagnosis form submission
        $(document).ready(function() {
            // Handle submit diagnosis form
            $('[id^="submitDiagnosisForm_"]').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                if (!confirm(
                        'Are you sure you want to submit this diagnosis? This will update the product status to Diagnosis Completed.'
                    )) {
                    return;
                }

                submitBtn.prop('disabled', true).html(
                    '<i class="mdi mdi-loading mdi-spin"></i> Processing...');

                $.ajax({
                    url: "{{ route('service-request.submit-diagnosis') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        submitBtn.prop('disabled', false).html(originalBtnText);

                        if (response.success) {
                            alert('Diagnosis submitted successfully!');
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                        console.error('Diagnosis Submit Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error submitting diagnosis. Please try again.';
                        alert(error);
                    }
                });
            });
        });

        // Return Assignment Form Handling
        $(document).ready(function() {
            // Show/hide delivery man or engineer section based on person type selection for returns
            function updateReturnPersonTypeSections(pickupId) {
                var selectedType = $('input[name="assigned_person_type"]:checked').val();
                if (selectedType === 'delivery_man') {
                    $('#returnDeliveryManSection_' + pickupId).show();
                    $('#returnEngineerSection_' + pickupId).hide();
                    $('#return_assigned_person_id_' + pickupId).prop('required', true);
                    $('#return_engineer_assigned_person_id_' + pickupId).prop('required', false);
                } else {
                    $('#returnDeliveryManSection_' + pickupId).hide();
                    $('#returnEngineerSection_' + pickupId).show();
                    $('#return_assigned_person_id_' + pickupId).prop('required', false);
                    $('#return_engineer_assigned_person_id_' + pickupId).prop('required', true);
                }
            }

            // Handle person type change for return forms
            $('.return-person-type').change(function() {
                var pickupId = $(this).attr('id').split('_').pop();
                updateReturnPersonTypeSections(pickupId);
            });

            // Initialize return person type sections on page load
            @if (isset($pickups) && $pickups->where('status', 'received')->count() > 0)
                @foreach ($pickups->where('status', 'received') as $receivedPickup)
                    updateReturnPersonTypeSections('{{ $receivedPickup->id }}');
                @endforeach
            @endif

            // Handle return assignment form submission
            $('[id^="assignReturnForm_"]').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();
                var pickupId = $(this).attr('id').split('_').pop();

                // Validate assigned_person_type is selected
                var assignedPersonType = $('input[name="assigned_person_type"]:checked').val();
                if (!assignedPersonType) {
                    alert('Please select an Assigned Person Type (Delivery Man or Engineer)');
                    return;
                }

                // Validate assigned_person_id is selected
                var assignedPersonId;
                if (assignedPersonType === 'delivery_man') {
                    assignedPersonId = $('#return_assigned_person_id_' + pickupId).val();
                    if (!assignedPersonId) {
                        alert('Please select a Delivery Man');
                        return;
                    }
                } else {
                    assignedPersonId = $('#return_engineer_assigned_person_id_' + pickupId).val();
                    if (!assignedPersonId) {
                        alert('Please select an Engineer');
                        return;
                    }
                }

                submitBtn.prop('disabled', true).html(
                    '<i class="mdi mdi-loading mdi-spin"></i> Processing...');

                $.ajax({
                    url: "{{ route('service-request.assign-return') }}",
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        submitBtn.prop('disabled', false).html(originalBtnText);

                        if (response.success) {
                            alert(
                                'Return assigned successfully! Delivery will be done shortly.'
                            );
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        submitBtn.prop('disabled', false).html(originalBtnText);
                        console.error('Return Assignment Error:', xhr);
                        const error = xhr.responseJSON?.message ||
                            'Error assigning return. Please try again.';
                        alert(error);
                    }
                });
            });
        });

        // Function to update ticket status
        function updateTicketStatus(ticketId, status) {
            if (!confirm('Are you sure you want to change the status to ' + status.replace('_', ' ') + '?')) {
                return;
            }

            fetch("{{ route('amcs-request.ticket-status', ['id' => ':ticketId']) }}".replace(':ticketId', ticketId), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        status: status
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        location.reload();
                    } else {
                        alert(data.message || 'Error updating status');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error updating ticket status');
                });
        }
    </script>
@endsection
