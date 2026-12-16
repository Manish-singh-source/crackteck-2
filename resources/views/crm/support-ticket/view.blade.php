@extends('crm/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">

            <div class="row">
                <div class="col-xl-8 my-3">
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex">
                                <h5 class="card-title flex-grow-1 mb-0">
                                    Ticket Details
                                </h5>
                                <a href="{{ route('support-ticket.index') }}" class="btn btn-secondary btn-sm">
                                    <i class="mdi mdi-arrow-left"></i> Back
                                </a>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Ticket No :
                                            </span>
                                            <span>
                                                {{ $amcTicket->ticket_no }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Customer Name :
                                            </span>
                                            <span>
                                                {{ $amcTicket->customer->first_name ?? '' }}
                                                {{ $amcTicket->customer->last_name ?? '' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Contact No :
                                            </span>
                                            <span>
                                                {{ $amcTicket->customer->phone ?? 'N/A' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Email :
                                            </span>
                                            <span>
                                                {{ $amcTicket->customer->email ?? 'N/A' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Description :
                                            </span>
                                            <span>
                                                {{ $amcTicket->description ?? 'N/A' }}
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Service ID :
                                            </span>
                                            <span>
                                                {{ $amcTicket->service_id }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Subject :
                                            </span>
                                            <span>
                                                {{ $amcTicket->subject }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Priority :
                                            </span>
                                            <span>
                                                @php
                                                    $priorityClass = match ($amcTicket->priority) {
                                                        'high' => 'bg-danger-subtle text-danger',
                                                        'medium' => 'bg-warning-subtle text-warning',
                                                        'low' => 'bg-info-subtle text-info',
                                                        default => 'bg-secondary-subtle text-secondary',
                                                    };
                                                @endphp
                                                <span class="badge {{ $priorityClass }} fw-semibold">
                                                    {{ ucfirst($amcTicket->priority) }}
                                                </span>
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Status :
                                            </span>
                                            <span>
                                                @php
                                                    $statusClass = match ($amcTicket->status) {
                                                        'pending' => 'bg-danger-subtle text-danger',
                                                        'in_progress' => 'bg-warning-subtle text-warning',
                                                        'resolved' => 'bg-success-subtle text-success',
                                                        default => 'bg-secondary-subtle text-secondary',
                                                    };
                                                @endphp
                                                <span class="badge {{ $statusClass }} fw-semibold">
                                                    {{ ucfirst(str_replace('_', ' ', $amcTicket->status)) }}
                                                </span>
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                    </div>

                    @php
                        $snap = $amcTicket->product_snapshot ?? [];
                    @endphp
                    @if($amcTicket->product_name || $amcTicket->serial_number || $amcTicket->barcode_value || !empty($snap))
                        <div class="card mt-3">
                            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">
                                    <i class="mdi mdi-barcode-scan text-danger me-1"></i> Scanned Product Details
                                </h5>
                                @if($amcTicket->warranty_status || ($snap['warranty_status'] ?? null))
                                    <span class="badge bg-info-subtle text-info fw-semibold">
                                        Warranty: {{ $amcTicket->warranty_status ?? $snap['warranty_status'] }}
                                    </span>
                                @endif
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="small text-muted">Product / Device Name</div>
                                        <div class="fw-semibold">{{ $amcTicket->product_name ?? ($snap['product_name'] ?? 'N/A') }}</div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">Device Type</div>
                                        <div class="fw-semibold">{{ $amcTicket->product_type ?? ($snap['device_type'] ?? 'N/A') }}</div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">Brand / Model</div>
                                        <div class="fw-semibold">
                                            {{ trim(($amcTicket->product_brand ?? ($snap['brand'] ?? '')) . ' ' . ($amcTicket->product_model ?? ($snap['model'] ?? ''))) ?: 'N/A' }}
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">Serial Number</div>
                                        <div><code>{{ $amcTicket->serial_number ?? ($snap['serial_number'] ?? 'N/A') }}</code></div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">Scanned Barcode</div>
                                        <div><code>{{ $amcTicket->barcode_value ?? ($snap['barcode_value'] ?? 'N/A') }}</code></div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">OS / Purchase Date</div>
                                        <div>
                                            {{ $snap['os_version'] ?? '-' }}
                                            @if(!empty($snap['purchase_date']))
                                                | {{ $snap['purchase_date'] }}
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">AMC Plan / Category</div>
                                        <div>
                                            {{ $snap['amc_plan_name'] ?? '-' }}
                                            @if(!empty($snap['amc_category']))
                                                ({{ $snap['amc_category'] }})
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small text-muted">Warranty Provider / Expiry</div>
                                        <div>
                                            {{ $snap['warranty_provider'] ?? '-' }}
                                            @if(!empty($snap['warranty_expiry_date']))
                                                | Exp: {{ $snap['warranty_expiry_date'] }}
                                            @endif
                                        </div>
                                    </div>
                                    @if(!empty($snap['physical_condition']) || !empty($snap['existing_issues']) || !empty($snap['installed_software']))
                                        <div class="col-12">
                                            <div class="small text-muted">Audit / Product Notes</div>
                                            <div>
                                                @if(!empty($snap['physical_condition']))
                                                    <span class="me-3"><strong>Condition:</strong> {{ $snap['physical_condition'] }}</span>
                                                @endif
                                                @if(!empty($snap['existing_issues']))
                                                    <span class="me-3 text-danger"><strong>Prior Issues:</strong> {{ $snap['existing_issues'] }}</span>
                                                @endif
                                                @if(!empty($snap['installed_software']))
                                                    <span><strong>Software:</strong> {{ $snap['installed_software'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="col-xl-4 my-3">

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex">
                                <h5 class="card-title flex-grow-1 mb-0">
                                    Ticket Actions
                                </h5>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="mb-3">
                                <label for="ticketStatusSelect" class="form-label fw-semibold">Update Ticket Status</label>
                                <div class="input-group">
                                    <select id="ticketStatusSelect" class="form-select">
                                        <option value="pending" {{ $amcTicket->status === 'pending' ? 'selected' : '' }}>Pending</option>
                                        <option value="in_progress" {{ $amcTicket->status === 'in_progress' ? 'selected' : '' }}>In Progress</option>
                                        <option value="resolved" {{ $amcTicket->status === 'resolved' ? 'selected' : '' }}>Resolved</option>
                                    </select>
                                    <button type="button" id="btnUpdateTicketStatus" class="btn btn-primary">Save</button>
                                </div>
                                <div id="ticketStatusFeedback" class="small mt-2"></div>
                            </div>
                            @if($amcTicket->amc_id)
                                <a href="{{ route('amcs-request.view', $amcTicket->amc_id) }}" class="btn btn-outline-info btn-sm w-100">
                                    <i class="mdi mdi-shield-check-outline"></i> View Linked AMC Service
                                </a>
                            @endif
                        </div>

                    </div>
                </div>

            </div>

        </div>
    </div> <!-- content -->

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var btn = document.getElementById('btnUpdateTicketStatus');
            if (!btn) return;
            btn.addEventListener('click', function() {
                var status = document.getElementById('ticketStatusSelect').value;
                var feedback = document.getElementById('ticketStatusFeedback');
                btn.disabled = true;
                feedback.className = 'small mt-2 text-muted';
                feedback.textContent = 'Updating...';

                fetch("{{ route('amcs-request.ticket-status', $amcTicket->id, false) }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ status: status })
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        feedback.className = 'small mt-2 text-success';
                        feedback.textContent = data.message || 'Status updated.';
                        setTimeout(function() { window.location.reload(); }, 600);
                    } else {
                        feedback.className = 'small mt-2 text-danger';
                        feedback.textContent = data.message || 'Failed to update status.';
                    }
                })
                .catch(function() {
                    feedback.className = 'small mt-2 text-danger';
                    feedback.textContent = 'Network error updating status.';
                })
                .finally(function() {
                    btn.disabled = false;
                });
            });
        });
    </script>
@endsection
