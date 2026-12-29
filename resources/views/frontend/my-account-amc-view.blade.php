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
                            <li><a href="{{ route('my-account-services') }}" class="my-account-nav-item">My Services</a></li>
                            <li><span class="my-account-nav-item active">AMC</span></li>
                            <li><a href="{{ route('my-account-warranty') }}" class="my-account-nav-item">Warranty</a></li>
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
                                                    <th>Serial / Barcode</th>
                                                    <th>SKU</th>
                                                    <th>HSN</th>
                                                    <th>Purchase Date</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($amcService->amcProducts as $index => $product)
                                                    @php
                                                        $rowBarcode = '';
                                                        if (preg_match('/Barcode:\s*([A-Za-z0-9\-_]+)/i', (string) $product->description, $bm)) {
                                                            $rowBarcode = $bm[1];
                                                        }
                                                        $rowLookupCode = $rowBarcode ?: ($product->mac_address ?: ($product->sku ?: ''));
                                                    @endphp
                                                    <tr>
                                                        <td>{{ $index + 1 }}</td>
                                                        <td>{{ $product->name ?? ($product->item_name ?? 'N/A') }}
                                                        </td>
                                                        <td>{{ $product->productType->device_type ?? '-' }}</td>
                                                        <td>{{ $product->brand ?? '-' }}</td>
                                                        <td>{{ $product->model_no ?? '-' }}</td>
                                                        <td>
                                                            @if ($product->mac_address)
                                                                <div><small class="text-muted">SN:</small> <code>{{ $product->mac_address }}</code></div>
                                                            @endif
                                                            @if ($rowBarcode)
                                                                <div><small class="text-muted">Code:</small> <code>{{ $rowBarcode }}</code></div>
                                                            @endif
                                                            @if (!$product->mac_address && !$rowBarcode)
                                                                -
                                                            @endif
                                                        </td>
                                                        <td>{{ $product->sku ?? '-' }}</td>
                                                        <td>{{ $product->hsn ?? '-' }}</td>
                                                        <td>{{ $product->purchase_date ? \Carbon\Carbon::parse($product->purchase_date)->format('d M Y') : '-' }}
                                                        </td>
                                                        <td>
                                                            <button type="button"
                                                                class="btn btn-sm btn-outline-danger btn-raise-product-ticket"
                                                                data-code="{{ $rowLookupCode }}">
                                                                <i class="fas fa-ticket-alt"></i> Raise Ticket
                                                            </button>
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
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="raiseTicketModalLabel">Raise Support Ticket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="raiseTicketForm">
                    @csrf
                    <input type="hidden" name="amc_id" value="{{ $amcService->id }}">
                    <input type="hidden" name="amc_product_id" id="ticketAmcProductId">
                    <input type="hidden" name="quotation_product_id" id="ticketQuotationProductId">
                    <input type="hidden" name="barcode_value" id="ticketBarcodeValue">
                    <input type="hidden" name="serial_number" id="ticketSerialNumber">
                    <input type="hidden" name="product_name" id="ticketProductName">
                    <input type="hidden" name="product_brand" id="ticketProductBrand">
                    <input type="hidden" name="product_model" id="ticketProductModel">
                    <input type="hidden" name="product_type" id="ticketProductType">
                    <input type="hidden" name="warranty_status" id="ticketWarrantyStatus">

                    <div class="modal-body">
                        <!-- Barcode / Serial Scanner Section -->
                        <div class="p-3 mb-3 rounded border bg-light">
                            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                                <label for="ticketBarcodeInput" class="form-label fw-semibold mb-0">
                                    <i class="fas fa-barcode me-1 text-danger"></i> Scan Product Barcode / Serial Number
                                </label>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnToggleCameraScan">
                                        <i class="fas fa-camera"></i> Camera Scan
                                    </button>
                                    <label for="barcodeImageFile" class="btn btn-sm btn-outline-secondary mb-0" style="cursor: pointer;">
                                        <i class="fas fa-file-image"></i> Scan Image
                                    </label>
                                    <input type="file" id="barcodeImageFile" accept="image/*" class="d-none">
                                    <button type="button" class="btn btn-sm btn-outline-dark d-none" id="btnClearScannedProduct">
                                        Clear
                                    </button>
                                </div>
                            </div>

                            <div class="input-group">
                                <input type="text" class="form-control" id="ticketBarcodeInput"
                                    placeholder="Scan barcode via camera / scanner or enter serial number">
                                <button class="btn btn-dark" type="button" id="btnLookupBarcode">
                                    <i class="fas fa-search"></i> Find Product
                                </button>
                            </div>
                            <small class="text-muted d-block mt-1">
                                Scan the product barcode or enter its serial number to auto-load full device details before describing your issue.
                            </small>

                            <!-- Live Camera Scanner Box -->
                            <div id="barcodeCameraContainer" class="mt-3 d-none">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <small class="fw-semibold text-primary">Point camera at the product barcode...</small>
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0" id="btnStopCameraScan">Stop Camera</button>
                                </div>
                                <div id="barcodeQrReader" class="border rounded bg-white" style="width: 100%; max-width: 460px; margin: 0 auto;"></div>
                            </div>

                            <!-- File / Helper hidden container for html5-qrcode image scanning -->
                            <div id="barcodeImageReaderHelper" class="d-none"></div>

                            <!-- Lookup Status Message -->
                            <div id="barcodeLookupAlert" class="alert mt-2 mb-0 py-2 d-none" role="alert"></div>

                            <!-- Scanned Product Preview Card -->
                            <div id="scannedProductCard" class="card mt-3 border-success d-none">
                                <div class="card-header bg-success text-white py-2 d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold"><i class="fas fa-check-circle me-1"></i> Scanned Product Details</span>
                                    <span class="badge bg-light text-dark" id="spWarrantyBadge">Warranty: -</span>
                                </div>
                                <div class="card-body py-2 px-3">
                                    <div class="row g-2 small">
                                        <div class="col-md-6">
                                            <strong>Product:</strong> <span id="spName">-</span>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>Type:</strong> <span id="spType">-</span>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>Brand / Model:</strong> <span id="spBrandModel">-</span>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>Serial No:</strong> <code id="spSerial">-</code>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>Barcode:</strong> <code id="spBarcode">-</code>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>OS / Purchase Date:</strong> <span id="spOsPurchase">-</span>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>AMC Plan / Category:</strong> <span id="spAmcInfo">-</span>
                                        </div>
                                        <div class="col-md-6">
                                            <strong>Warranty Details:</strong> <span id="spWarrantyInfo">-</span>
                                        </div>
                                        <div class="col-12 d-none" id="spConditionWrap">
                                            <strong>Condition / Existing Notes:</strong> <span id="spConditionNotes"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <label for="ticketSubject" class="form-label">Subject <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="ticketSubject" name="subject" required
                                    placeholder="Enter issue subject (e.g., Fan making noise / Screen issue)">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="ticketPriority" class="form-label">Priority</label>
                                <select class="form-select" id="ticketPriority" name="priority">
                                    <option value="low">Low</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="ticketDescription" class="form-label">Description (Issue Faced)</label>
                            <textarea class="form-control" id="ticketDescription" name="description" rows="4"
                                placeholder="Describe the issue you are facing with this product in detail"></textarea>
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
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <script>
        $(document).ready(function() {
            var lookupUrl = "{{ route('my-account-amc.barcode-lookup', $amcService->id, false) }}";
            var storeTicketUrl = "{{ route('my-account-amc.ticket.store', [], false) }}";
            var html5CameraScanner = null;
            var isCameraRunning = false;

            function setLookupAlert(type, message) {
                var $alert = $('#barcodeLookupAlert');
                if (!message) {
                    $alert.addClass('d-none').removeClass('alert-danger alert-success alert-info').text('');
                    return;
                }
                $alert.removeClass('d-none alert-danger alert-success alert-info')
                    .addClass('alert-' + type)
                    .text(message);
            }

            function clearScannedProduct() {
                $('#ticketAmcProductId, #ticketQuotationProductId, #ticketBarcodeValue, #ticketSerialNumber, #ticketProductName, #ticketProductBrand, #ticketProductModel, #ticketProductType, #ticketWarrantyStatus').val('');
                $('#ticketBarcodeInput').val('');
                $('#scannedProductCard').addClass('d-none');
                $('#btnClearScannedProduct').addClass('d-none');
                setLookupAlert(null, '');
            }

            function populateScannedProduct(data) {
                $('#ticketAmcProductId').val(data.amc_product_id || '');
                $('#ticketQuotationProductId').val(data.quotation_product_id || '');
                $('#ticketBarcodeValue').val(data.barcode_value || '');
                $('#ticketSerialNumber').val(data.serial_number || '');
                $('#ticketProductName').val(data.product_name || '');
                $('#ticketProductBrand').val(data.brand || '');
                $('#ticketProductModel').val(data.model || '');
                $('#ticketProductType').val(data.device_type || '');
                $('#ticketWarrantyStatus').val(data.warranty_status || '');

                if (data.barcode_value) {
                    $('#ticketBarcodeInput').val(data.barcode_value);
                } else if (data.serial_number) {
                    $('#ticketBarcodeInput').val(data.serial_number);
                }

                $('#spName').text(data.product_name || '-');
                $('#spType').text(data.device_type || '-');
                var brandModel = [data.brand, data.model].filter(Boolean).join(' / ');
                $('#spBrandModel').text(brandModel || '-');
                $('#spSerial').text(data.serial_number || '-');
                $('#spBarcode').text(data.barcode_value || '-');

                var osPurchase = [data.os_version, data.purchase_date].filter(Boolean).join(' | ');
                $('#spOsPurchase').text(osPurchase || '-');

                var amcInfo = [data.amc_plan_name, data.amc_category].filter(Boolean).join(' - ');
                $('#spAmcInfo').text(amcInfo || '-');

                var warrantyLabel = data.warranty_status || 'Unknown';
                $('#spWarrantyBadge').text('Warranty: ' + warrantyLabel);
                var warrantyMeta = [data.warranty_type, data.warranty_provider, data.warranty_expiry_date ? 'Exp: ' + data.warranty_expiry_date : null]
                    .filter(Boolean).join(' | ');
                $('#spWarrantyInfo').text(warrantyMeta || warrantyLabel);

                var condNotes = [
                    data.physical_condition ? ('Condition: ' + data.physical_condition) : null,
                    data.existing_issues ? ('Prior Issues: ' + data.existing_issues) : null,
                    data.installed_software ? ('Software: ' + data.installed_software) : null
                ].filter(Boolean).join(' ; ');

                if (condNotes) {
                    $('#spConditionNotes').text(condNotes);
                    $('#spConditionWrap').removeClass('d-none');
                } else {
                    $('#spConditionWrap').addClass('d-none');
                }

                $('#scannedProductCard').removeClass('d-none');
                $('#btnClearScannedProduct').removeClass('d-none');

                // Auto-focus subject if empty
                if (!$('#ticketSubject').val().trim()) {
                    $('#ticketSubject').focus();
                }
            }

            function lookupBarcode(code) {
                var trimmed = (code || '').trim();
                if (!trimmed) {
                    setLookupAlert('danger', 'Please scan or enter a barcode or serial number.');
                    return;
                }

                var $btn = $('#btnLookupBarcode');
                var origHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');
                setLookupAlert('info', 'Looking up product details...');

                $.ajax({
                    url: lookupUrl,
                    type: 'GET',
                    data: { code: trimmed },
                    success: function(response) {
                        if (response.success && response.data) {
                            setLookupAlert(null, '');
                            populateScannedProduct(response.data);
                        } else {
                            setLookupAlert('danger', response.message || 'Product not found.');
                        }
                    },
                    error: function(xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : 'No product found matching "' + trimmed + '".';
                        setLookupAlert('danger', msg);
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html(origHtml);
                    }
                });
            }

            function stopCameraScanner() {
                if (html5CameraScanner && isCameraRunning) {
                    html5CameraScanner.stop().then(function() {
                        html5CameraScanner.clear();
                        isCameraRunning = false;
                        $('#barcodeCameraContainer').addClass('d-none');
                    }).catch(function() {
                        isCameraRunning = false;
                        $('#barcodeCameraContainer').addClass('d-none');
                    });
                } else {
                    $('#barcodeCameraContainer').addClass('d-none');
                }
            }

            $('#btnLookupBarcode').on('click', function() {
                lookupBarcode($('#ticketBarcodeInput').val());
            });

            // USB barcode scanners usually send Enter after scanning
            $('#ticketBarcodeInput').on('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    lookupBarcode($(this).val());
                }
            });

            $('#btnClearScannedProduct').on('click', function() {
                clearScannedProduct();
            });

            // Quick "Raise Ticket" button from AMC Products row
            $(document).on('click', '.btn-raise-product-ticket', function() {
                var code = $(this).data('code');
                clearScannedProduct();
                $('#raiseTicketModal').modal('show');
                if (code) {
                    $('#ticketBarcodeInput').val(code);
                    lookupBarcode(String(code));
                }
            });

            $('#btnToggleCameraScan').on('click', function() {
                if (isCameraRunning) {
                    stopCameraScanner();
                    return;
                }
                if (typeof Html5Qrcode === 'undefined') {
                    setLookupAlert('danger', 'Barcode scanner library could not load. Please enter barcode/serial manually or check internet connection.');
                    return;
                }

                setLookupAlert(null, '');
                $('#barcodeCameraContainer').removeClass('d-none');

                var formats = (typeof Html5QrcodeSupportedFormats !== 'undefined')
                    ? [
                        Html5QrcodeSupportedFormats.CODE_128,
                        Html5QrcodeSupportedFormats.CODE_39,
                        Html5QrcodeSupportedFormats.QR_CODE,
                        Html5QrcodeSupportedFormats.EAN_13,
                        Html5QrcodeSupportedFormats.EAN_8
                    ]
                    : undefined;

                html5CameraScanner = new Html5Qrcode('barcodeQrReader', formats ? { formatsToSupport: formats } : undefined);
                html5CameraScanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 280, height: 140 } },
                    function(decodedText) {
                        stopCameraScanner();
                        $('#ticketBarcodeInput').val(decodedText);
                        lookupBarcode(decodedText);
                    },
                    function() {
                        // ignore frame scan misses
                    }
                ).then(function() {
                    isCameraRunning = true;
                }).catch(function(err) {
                    isCameraRunning = false;
                    $('#barcodeCameraContainer').addClass('d-none');
                    setLookupAlert('danger', 'Camera unavailable (' + err + '). You can upload a barcode image or enter the barcode/serial manually.');
                });
            });

            $('#btnStopCameraScan').on('click', function() {
                stopCameraScanner();
            });

            $('#barcodeImageFile').on('change', function(e) {
                var file = e.target.files && e.target.files[0];
                if (!file) {
                    return;
                }
                if (typeof Html5Qrcode === 'undefined') {
                    setLookupAlert('danger', 'Barcode scanner library could not load.');
                    return;
                }
                setLookupAlert('info', 'Reading barcode from image...');
                var fileScanner = new Html5Qrcode('barcodeImageReaderHelper');
                fileScanner.scanFile(file, true).then(function(decodedText) {
                    fileScanner.clear();
                    $('#ticketBarcodeInput').val(decodedText);
                    lookupBarcode(decodedText);
                }).catch(function() {
                    setLookupAlert('danger', 'Could not detect a clear barcode from that image. Please try another image or enter the serial/barcode number.');
                });
                $(this).val('');
            });

            $('#raiseTicketModal').on('hidden.bs.modal', function() {
                stopCameraScanner();
            });

            $('#raiseTicketForm').on('submit', function(e) {
                e.preventDefault();

                var formData = $(this).serialize();
                var submitBtn = $(this).find('button[type="submit"]');
                var originalBtnText = submitBtn.html();

                submitBtn.prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Submitting...'
                );

                $.ajax({
                    url: storeTicketUrl,
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            stopCameraScanner();
                            $('#raiseTicketModal').modal('hide');
                            $('#raiseTicketForm')[0].reset();
                            clearScannedProduct();
                            alert(response.message + '\nTicket No: ' + response.ticket
                                .ticket_no);
                            window.location.reload();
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
