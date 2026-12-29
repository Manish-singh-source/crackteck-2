@extends('crm/layouts/master')

@section('content')

    <div class="content">
        <div class="container-fluid">

            <div class="row pt-3">
                <div class="col-xl-12 mx-auto">

                    @if (session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if (session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if (isset($errors) && $errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex">
                                <h5 class="card-title flex-grow-1 mb-0">
                                    Customer Details
                                </h5>
                                <div class="fw-bold text-dark">
                                    {{ $quotation->quote_number }}
                                </div>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="row">


                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">

                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Customer Name :
                                            </span>
                                            <span>
                                                {{ $quotation->leadDetails->customer->first_name }}
                                                {{ $quotation->leadDetails->customer->last_name }}
                                            </span>
                                        </li>

                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Contact no :
                                            </span>
                                            <span>
                                                {{ $quotation->leadDetails->customer->phone }}
                                            </span>
                                        </li>

                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">

                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Email :
                                            </span>
                                            <span>
                                                {{ $quotation->leadDetails->customer->email }}
                                            </span>
                                        </li>

                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Company Name :
                                            </span>
                                            <span>
                                                {{ $quotation->leadDetails->companyDetails->company_name ?? 'N/A' }}
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex">
                                <h5 class="card-title flex-grow-1 mb-0">
                                    Address/Branch Details
                                </h5>

                            </div>
                        </div>

                        <div class="card-body">
                            @if ($quotation->leadDetails->customerAddress)
                                @php
                                    $branch = $quotation->leadDetails->customerAddress;
                                @endphp
                                <div class="row mb-3">
                                    <div class="col-lg-6">
                                        <ul class="list-group list-group-flush ">
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Branch Name :
                                                </span>
                                                <span>
                                                    {{ $branch->branch_name ?? 'N/A' }}
                                                </span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Address Line 1 :
                                                </span>
                                                <span>
                                                    {{ $branch->address1 ?? 'N/A' }}
                                                </span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">City :
                                                </span>
                                                <span>
                                                    {{ $branch->city ?? 'N/A' }}
                                                </span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Country :
                                                </span>
                                                <span>
                                                    {{ $branch->country ?? 'N/A' }}
                                                </span>
                                            </li>
                                        </ul>
                                    </div>
                                    <div class="col-lg-6">
                                        <ul class="list-group list-group-flush ">
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">
                                                </span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Address Line 2 :
                                                </span>
                                                <span>
                                                    {{ $branch->address2 ?? 'N/A' }}
                                                </span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">State :
                                                </span>
                                                <span>
                                                    {{ $branch->state ?? 'N/A' }}
                                                </span>
                                            </li>
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Pincode :
                                                </span>
                                                <span>
                                                    {{ $branch->pincode ?? 'N/A' }}
                                                </span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            @else
                                <div class="row">
                                    <div class="col-12">
                                        <p class="text-muted">No branch details available.</p>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex">
                                <h5 class="card-title flex-grow-1 mb-0">
                                    Quotation Status
                                </h5>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                @if ($quotation->status !== 'accepted' && $quotation->status !== 'rejected' && $quotation->status !== 'expired')
                                    <div class="col-lg-6">
                                        <div class="mb-3">
                                            <label for="quotationStatus" class="form-label fw-semibold">Update
                                                Status:</label>
                                            <div class="d-flex gap-2">
                                                <select id="quotationStatus" class="form-select form-select-sm"
                                                    style="max-width: 200px;">
                                                    <option value="">-- Select Status --</option>
                                                    <option value="draft"
                                                        {{ $quotation->status === 'draft' ? 'selected' : '' }}>Draft
                                                    </option>
                                                    <option value="sent"
                                                        {{ $quotation->status === 'sent' ? 'selected' : '' }}>Sent
                                                    </option>
                                                    {{-- Customer accepted offline (phone/visit): same workflow as accepting in the app (lead becomes Won) --}}
                                                    <option value="accepted"
                                                        {{ $quotation->status === 'accepted' ? 'selected' : '' }}>Accepted by Customer
                                                    </option>
                                                    <option value="converted"
                                                        {{ $quotation->status === 'converted' ? 'selected' : '' }}>
                                                        Converted
                                                    </option>
                                                </select>
                                                <button type="button" class="btn btn-primary btn-sm"
                                                    id="updateStatusBtn">Update Status</button>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                                <div class="col-lg-6">
                                    <div class="mt-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <ul class="list-group list-group-flush">
                                            <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Current Status:</span>
                                                <span>
                                                    <span
                                                        class="badge bg-info">{{ ucfirst($quotation->status) ?? 'N/A' }}</span>
                                                </span>
                                                @if ($quotation->sent_at)
                                                    <small class="text-muted">Sent: {{ \Carbon\Carbon::parse($quotation->sent_at)->format('d M Y, h:i A') }}</small>
                                                @endif
                                                @if ($quotation->accepted_at)
                                                    <small class="text-success">Accepted: {{ \Carbon\Carbon::parse($quotation->accepted_at)->format('d M Y, h:i A') }}</small>
                                                @endif
                                            </li>
                                        </ul>
                                        <div class="d-flex flex-wrap gap-2">
                                            <a href="{{ route('quotation.downloadPdf', $quotation->id) }}" class="btn btn-outline-danger btn-sm">
                                                <i class="mdi mdi-file-pdf-box me-1"></i> Download PDF
                                            </a>
                                            @if (in_array($quotation->status, ['accepted', 'converted']))
                                                <a href="{{ route('quotation.barcodes.print', $quotation->id) }}" class="btn btn-outline-dark btn-sm">
                                                    <i class="mdi mdi-barcode me-1"></i> Print Barcodes
                                                </a>
                                                <a href="{{ route('quotation.barcodes.pdf', $quotation->id) }}" class="btn btn-outline-danger btn-sm">
                                                    <i class="mdi mdi-file-pdf-box me-1"></i> Barcodes PDF
                                                </a>
                                                <a href="{{ route('quotation.barcodes.word', $quotation->id) }}" class="btn btn-outline-primary btn-sm">
                                                    <i class="mdi mdi-file-word-box me-1"></i> Barcodes Word
                                                </a>
                                                @if ($quotation->leadDetails?->amc_id)
                                                    <a href="{{ route('amcs-request.view', $quotation->leadDetails->amc_id) }}" class="btn btn-success btn-sm">
                                                        <i class="mdi mdi-shield-check me-1"></i> View AMC
                                                    </a>
                                                @endif
                                            @endif
                                            @if (in_array($quotation->status, ['draft', 'sent']))
                                                <form action="{{ route('quotation.send', $quotation->id) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-warning btn-sm">
                                                        <i class="mdi mdi-send me-1"></i>
                                                        {{ $quotation->status === 'sent' ? 'Resend to Customer (Web & App)' : 'Send to Customer (Web & App)' }}
                                                    </button>
                                                </form>
                                            @endif
                                            <div class="w-100 mt-2 p-3 border rounded bg-light">
                                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                                    <strong>Customer Purchase Order</strong>
                                                    @if ($quotation->customer_po_path)
                                                        <a href="{{ asset($quotation->customer_po_path) }}" target="_blank" class="btn btn-outline-success btn-sm">
                                                            <i class="mdi mdi-file-download-outline me-1"></i> View uploaded PO
                                                        </a>
                                                    @endif
                                                </div>
                                                @if ($quotation->customer_po_path)
                                                    <div class="small text-muted mb-2">
                                                        {{ $quotation->customer_po_number ? 'PO No. '.$quotation->customer_po_number.' · ' : '' }}
                                                        Uploaded {{ optional($quotation->customer_po_uploaded_at)->format('d M Y, h:i A') }}
                                                    </div>
                                                @endif
                                                @canroute('quotation.customer-po.upload')
                                                    <form action="{{ route('quotation.customer-po.upload', $quotation->id) }}" method="POST" enctype="multipart/form-data" class="row g-2 align-items-end">
                                                        @csrf
                                                        <div class="col-md-4">
                                                            <label class="form-label small mb-1">Customer PO number</label>
                                                            <input type="text" name="customer_po_number" class="form-control form-control-sm" value="{{ $quotation->customer_po_number }}" maxlength="100" placeholder="Optional">
                                                        </div>
                                                        <div class="col-md-5">
                                                            <label class="form-label small mb-1">PO file</label>
                                                            <input type="file" name="customer_po" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>
                                                        </div>
                                                        <div class="col-md-3"><button class="btn btn-primary btn-sm w-100">{{ $quotation->customer_po_path ? 'Replace PO' : 'Upload PO' }}</button></div>
                                                    </form>
                                                    <div class="small text-muted mt-1">PDF or JPG/PNG, maximum 10 MB.</div>
                                                @endcanroute
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @if ($quotation->status === 'accepted' && !$invoice)
                                    <div class="col-lg-6">
                                        <div class="mt-2">
                                            <a href="{{ route('quotation.generateInvoice', $quotation->id) }}"
                                                class="btn btn-success btn-sm">Generate Invoice</a>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if (isset($invoice))
                        <div class="card">
                            <div class="card-header border-bottom-dashed">
                                <div class="d-flex">
                                    <h5 class="card-title flex-grow-1 mb-0">
                                        Invoice Status
                                    </h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-lg-6">
                                        <div class="mt-2">
                                            <ul class="list-group list-group-flush">
                                                <li
                                                    class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                    <span class="fw-semibold text-break">Current Status:</span>
                                                    <span>
                                                        <span
                                                            class="badge bg-info">{{ ucfirst($invoice->status ?? 'N/A') }}</span>
                                                    </span>
                                                </li>
                                                <li
                                                    class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                                    <span class="fw-semibold text-break">Payment Status:</span>
                                                    <span>
                                                        <span
                                                            class="badge bg-info">{{ ucfirst($invoice->payment_status ?? 'N/A') }}</span>
                                                    </span>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>

                                    @if ($invoice->status === 'draft')
                                        <div class="col-lg-6">
                                            <div class="mt-2">
                                                <a href="{{ route('quotation.editInvoice', $quotation->id) }}"
                                                    class="btn btn-warning btn-sm">Edit Invoice</a>
                                            </div>
                                        </div>
                                    @else
                                        <div class="col-lg-6">
                                            <div class="mt-2">
                                                <a href="{{ route('quotation.viewInvoice', $quotation->id) }}"
                                                    class="btn btn-primary btn-sm">View Invoice</a>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed">
                        <div class="d-flex">
                            <h5 class="card-title flex-grow-1 mb-0">
                                Quotation Details
                            </h5>

                            <div>
                                {{ $quotation->lead_id }}
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        @if ($quotation)
                            <div class="row">
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">
                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Quotation No. :
                                            </span>
                                            <span>
                                                {{ $quotation->quote_number ?? 'N/A' }}
                                            </span>
                                        </li>

                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Expiry Date:
                                            </span>
                                            <span>
                                                {{ $quotation->expiry_date ? \Carbon\Carbon::parse($quotation->expiry_date)->format('Y-m-d h:i A') : 'N/A' }}
                                            </span>
                                        </li>
                                        
                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Currency :
                                            </span>
                                            <span>
                                                {{ $quotation->currency ?? 'N/A' }}
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">
                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Quotation Date :
                                            </span>
                                            <span>
                                                {{ $quotation->quote_date ?? 'N/A' }}
                                            </span>
                                        </li>

                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Total Items :
                                            </span>
                                            <span>
                                                {{ $quotation->total_items ?? 'N/A' }}
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                                {{-- <div class="col-lg-6">
                                    <ul class="list-group list-group-flush">

                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Subtotal :
                                            </span>
                                            <span>
                                                ₹{{ number_format($quotation->subtotal ?? 0, 2) }}
                                            </span>
                                        </li>

                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Discount Amount :
                                            </span>
                                            <span>
                                                ₹{{ number_format($quotation->discount_amount ?? 0, 2) }}
                                            </span>
                                        </li>
                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Tax Amount :
                                            </span>
                                            <span>
                                                ₹{{ number_format($quotation->tax_amount ?? 0, 2) }}
                                            </span>
                                        </li>
                                        <li
                                            class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Total Amount :
                                            </span>
                                            <span>
                                                {{ $quotation->total_amount ?? 'N/A' }}
                                            </span>
                                        </li>
                                    </ul>
                                </div> --}}
                            </div>
                        @else
                            <div class="row">
                                <div class="col-12">
                                    <p class="text-muted">No Quotation Details Available.</p>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed">
                        <div class="d-flex">
                            <h5 class="card-title flex-grow-1 mb-0">
                                AMC Details
                            </h5>
                        </div>
                    </div>

                    <div class="card-body">
                        @if ($quotation->amcDetail)
                            @foreach ($quotation->amcDetail as $amcDetail)
                                <div class="row">
                                    <div class="col-lg-6">
                                        <ul class="list-group list-group-flush">
                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Plan Name:
                                                </span>
                                                <span>
                                                    {{ $amcDetail->amcPlan->plan_name ?? 'N/A' }}
                                                </span>
                                            </li>

                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Duration (Months) :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->plan_duration ?? 'N/A' }}
                                                </span>
                                            </li>

                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Start From :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->plan_start_date ? \Carbon\Carbon::parse($amcDetail->plan_start_date)->format('Y-m-d h:i A') : 'N/A' }}
                                                </span>
                                            </li>
                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Total Visits :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->amcPlan->total_visits ?? 'N/A' }}
                                                </span>
                                            </li>
                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Priority Level :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->priority_level ?? 'N/A' }}
                                                </span>
                                            </li>
                                        </ul>
                                    </div>
                                    <div class="col-lg-6">
                                        <ul class="list-group list-group-flush">

                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Plan Type :
                                                </span>
                                                <span>
                                                    AMC
                                                </span>
                                            </li>

                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Description :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->amcPlan->description ?? 'N/A' }}
                                                </span>
                                            </li>

                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">End From :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->plan_end_date ? \Carbon\Carbon::parse($amcDetail->plan_end_date)->format('Y-m-d h:i A') : 'N/A' }}
                                                </span>
                                            </li>
                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Total Amount :
                                                </span>
                                                <span>
                                                    ₹{{ number_format($amcDetail->total_amount ?? 0, 2) }}
                                                </span>
                                            </li>
                                            <li
                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                <span class="fw-semibold text-break">Additional Notes :
                                                </span>
                                                <span>
                                                    {{ $amcDetail->additional_notes ?? 'N/A' }}
                                                </span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <div class="row">
                                <div class="col-12">
                                    <p class="text-muted">No AMC details available.</p>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed">
                        <div class="d-flex">
                            <h5 class="card-title flex-grow-1 mb-0">
                                Product Details
                            </h5>
                        </div>
                    </div>
                    <div class="card-body">
                        <table class="table table-striped table-borderless dt-responsive nowrap">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Type</th>
                                    <th>Brand / Model</th>
                                    <th>Serial No.</th>
                                    <th>Warranty</th>
                                    <th>Barcode</th>
                                    <th>Qty</th>
                                    <th>Unit Price</th>
                                    <th>Tax %</th>
                                    <th>Line Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if ($quotation->products && $quotation->products->count() > 0)
                                    @foreach ($quotation->products as $product)
                                        <tr class="align-middle">
                                            <td>
                                                <div>{{ $product->name ?? 'N/A' }}</div>
                                                @if ($product->existing_issues)
                                                    <small class="text-danger">{{ $product->existing_issues }}</small>
                                                @endif
                                            </td>
                                            <td>{{ $product->type ?? ($product->device_type ?? 'N/A') }}</td>
                                            <td>
                                                {{ $product->brand ?? 'N/A' }}
                                                @if ($product->model_no)
                                                    <br><small class="text-muted">{{ $product->model_no }}</small>
                                                @endif
                                            </td>
                                            <td><code>{{ $product->serial_number ?? '—' }}</code></td>
                                            <td>
                                                @if ($product->warranty_status === 'in_warranty')
                                                    <span class="badge bg-success">In Warranty</span>
                                                @elseif ($product->warranty_status === 'expired')
                                                    <span class="badge bg-danger">Expired</span>
                                                @else
                                                    <span class="badge bg-secondary">{{ ucfirst($product->warranty_status ?? 'Unknown') }}</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($product->barcode_value)
                                                    @if ($product->barcode_image_url)
                                                        <img src="{{ asset($product->barcode_image_url) }}" alt="{{ $product->barcode_value }}" style="height: 28px; width: auto;" class="d-block mb-1">
                                                    @endif
                                                    <div class="d-flex align-items-center gap-2">
                                                        <code class="small">{{ $product->barcode_value }}</code>
                                                        <a href="{{ route('quotation.product.barcode.download', $product->id) }}"
                                                           class="btn btn-xs btn-outline-primary py-0 px-2" style="font-size: 11px;">
                                                            <i class="mdi mdi-download"></i> Download
                                                        </a>
                                                    </div>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>{{ $product->quantity }}</td>
                                            <td>₹{{ number_format($product->unit_price ?? 0, 2) }}</td>
                                            <td>{{ number_format($product->tax_rate ?? 0, 2) }}%</td>
                                            <td><strong>₹{{ number_format($product->line_total ?? 0, 2) }}</strong></td>
                                        </tr>
                                    @endforeach
                                @else
                                    <tr>
                                        <td colspan="10" class="text-center text-muted">No products available.</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>

                    @if ($quotation->products && $quotation->products->count() > 0)
                        <div class="card-footer">
                            <div class="row">
                                <div class="col-md-6"></div>
                                <div class="col-md-6">
                                    <table class="table table-sm table-borderless mb-0">
                                        <tr>
                                            <td class="fw-semibold">Subtotal:</td>
                                            <td class="text-end fw-semibold">₹{{ number_format($quotation->subtotal ?? 0, 2) }}</td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold">Total Discount:</td>
                                            <td class="text-end fw-semibold text-danger">- ₹{{ number_format($quotation->discount_amount ?? 0, 2) }}</td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold">Total Tax:</td>
                                            <td class="text-end fw-semibold">₹{{ number_format($quotation->tax_amount ?? 0, 2) }}</td>
                                        </tr>
                                        <tr class="border-top">
                                            <td class="fw-semibold">Grand Total:</td>
                                            <td class="text-end fw-semibold text-success">₹{{ number_format($quotation->total_amount ?? 0, 2) }}</td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Customer Messages & Communication --}}
                <div class="card mt-3">
                    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            Customer Messages
                            <span class="badge bg-primary ms-1">{{ $quotation->messages->count() }}</span>
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3" style="max-height: 320px; overflow-y: auto;">
                            @forelse ($quotation->messages as $msg)
                                <div class="p-3 mb-2 rounded border {{ $msg->sender_type === 'customer' ? 'bg-light border-info' : 'bg-white' }}">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="fw-semibold">
                                            {{ $msg->sender_name ?? ($msg->sender_type === 'customer' ? 'Customer' : 'CRM Staff') }}
                                            <span class="badge {{ $msg->sender_type === 'customer' ? 'bg-info' : 'bg-secondary' }} ms-1">
                                                {{ ucfirst($msg->sender_type) }}
                                            </span>
                                        </span>
                                        <small class="text-muted">{{ $msg->created_at ? $msg->created_at->format('d M Y, h:i A') : '' }}</small>
                                    </div>
                                    <div>{{ $msg->message }}</div>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No messages from the customer yet.</p>
                            @endforelse
                        </div>

                        <form action="{{ route('quotation.message.store', $quotation->id) }}" method="POST">
                            @csrf
                            <div class="mb-2">
                                <label for="crm_quotation_message" class="form-label fw-semibold">Reply to Customer</label>
                                <textarea name="message" id="crm_quotation_message" class="form-control" rows="2" required placeholder="Type a message visible on Customer My Account & Mobile App..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="mdi mdi-send me-1"></i> Send Message
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>
@endsection

@section('scripts')
    <script>
        $(document).ready(function() { // Update Quotation Status
            $('#updateStatusBtn').click(function() {
                const selectedStatus = $('#quotationStatus').val();

                if (!selectedStatus) {
                    alert('Please select a status');
                    return;
                }

                $.ajax({
                    url: '{{ route('quotation.updateStatus', $quotation->id) }}',
                    method: 'PUT',
                    data: {
                        _token: '{{ csrf_token() }}',
                        status: selectedStatus,
                    },
                    success: function(response) {
                        if (response.success) {
                            alert(response.message);
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function(xhr) {
                        const error = xhr.responseJSON?.message ||
                            'Error updating status. Please try again.';
                        alert(error);
                    }
                });
            });
            // Toggle between Individual and Group sections
            $('input[name="assignment_type"]').change(function() {
                if ($(this).val() === 'Individual') {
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
                if (assignmentType === 'Individual') {
                    if (!$('#engineer_id').val()) {
                        alert('Please select an engineer');
                        return;
                    }
                } else if (assignmentType === 'Group') {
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

                $.ajax({
                    url: '{{ route('quotation.assign-engineer') }}',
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
                        const error = xhr.responseJSON?.message ||
                            'Error assigning engineer. Please try again.';
                        alert(error);
                    }
                });
            });
        });
    </script>
@endsection
