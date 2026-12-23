@extends('crm/layouts/master')

@section('content')
    <style>
        #popupOverlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(0, 0, 0, 0.8);
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }

        #popupOverlay img {
            max-width: 90%;
            max-height: 90%;
            box-shadow: 0 0 10px #fff;
        }

        #popupOverlay .closeBtn {
            position: absolute;
            top: 20px;
            right: 30px;
            font-size: 30px;
            color: white;
            cursor: pointer;
        }

        button {
            padding: 10px 20px;
            font-size: 16px;
            cursor: pointer;
        }
    </style>
    <div class="content">
        <div class="container-fluid">

            <div class="row pt-3">
                <div class="col mx-auto">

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

                    {{-- Lead & audit quick actions --}}
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('audit.create') }}?lead_id={{ $lead->id }}" class="btn btn-warning btn-sm">
                                <i class="fas fa-clipboard-list me-1"></i> Assign Audit
                            </a>
                            <a href="{{ route('audit.index') }}" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-list me-1"></i> All Audits
                            </a>
                            @if ($lead->amc_id)
                                <a href="{{ route('amcs-request.view', $lead->amc_id) }}" class="btn btn-success btn-sm">
                                    <i class="mdi mdi-shield-check me-1"></i> View AMC
                                </a>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#assignLeadModal">
                                <i class="mdi mdi-account-plus me-1"></i> Assign
                            </button>
                            <button type="button" class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#changeStatusModal">
                                <i class="mdi mdi-swap-horizontal me-1"></i> Change Status
                            </button>
                            <a href="{{ route('leads.edit', $lead->id) }}" class="btn btn-outline-primary btn-sm">
                                <i class="mdi mdi-pencil me-1"></i> Edit Lead
                            </a>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex">
                                <h5 class="card-title flex-grow-1 mb-0">
                                    Customer Details
                                </h5>
                            </div>
                        </div>

                        @php
                            $leadNotes = is_string($lead->notes)
                                ? json_decode($lead->notes, true)
                                : (is_array($lead->notes) ? $lead->notes : null);
                            $noteSource = is_array($leadNotes) ? ($leadNotes['source'] ?? null) : null;
                            $isOnsiteAmcLead = is_array($leadNotes) && (
                                in_array($noteSource, ['website_onsite_amc', 'mobile_onsite_amc', 'app_onsite_amc'], true)
                                || (!isset($leadNotes['lead_category']) && (
                                    isset($leadNotes['amc_type'])
                                    || isset($leadNotes['amc_plan_id'])
                                    || isset($leadNotes['amc_plan_name'])
                                    || !empty($leadNotes['products'])
                                ))
                            );
                            $isStructuredLead = is_array($leadNotes) && isset($leadNotes['lead_category']);
                            $isGenericJsonNotes = is_array($leadNotes) && !$isOnsiteAmcLead && !$isStructuredLead;
                            $deviceTypeMap = $deviceTypes ?? [];
                        @endphp

                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Customer Code :
                                            </span>
                                            <span>
                                                {{ $lead->customer->customer_code }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Customer Name :
                                            </span>
                                            <span>
                                                {{ $lead->customer->first_name }} {{ $lead->customer->last_name }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Contact No :
                                            </span>
                                            <span>
                                                {{ $lead->customer->phone }}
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
                                                {{ $lead->customer->email }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Gender :
                                            </span>
                                            <span>
                                                {{ $lead->customer->gender }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Date of Birth :
                                            </span>
                                            <span>
                                                {{ $lead->customer->dob }}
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
                            <div class="row">
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Branch Name :
                                            </span>
                                            <span>
                                                {{ $lead->customerAddress->branch_name ?? 'N/A' }}
                                            </span>
                                        </li>
                                        
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Address Line 2 :
                                            </span>
                                            <span>
                                                {{ $lead->customerAddress->address2 ?? 'N/A' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">State :
                                            </span>
                                            <span>
                                                {{ $lead->customerAddress->state ?? 'N/A' }}
                                            </span>
                                        </li>                                        
                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Address Line 1 :
                                            </span>
                                            <span>
                                                {{ $lead->customerAddress->address1 ?? 'N/A' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">City :
                                            </span>
                                            <span>
                                                {{ $lead->customerAddress->city ?? 'N/A' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Pincode :
                                            </span>
                                            <span>
                                                {{ $lead->customerAddress->pincode ?? 'N/A' }}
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
                                    Lead Details
                                </h5>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="row">
                                {{-- lead_number
                                requirement_type
                                budget_range
                                urgency
                                status
                                estimated_value
                                notes --}}

                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Lead Number :
                                            </span>
                                            <span>
                                                {{ $lead->lead_number }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Requirement Type :
                                            </span>
                                            <span>
                                                {{ $lead->requirement_type }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Budget Range :
                                            </span>
                                            <span>
                                                {{ $lead->budget_range ?? 'N/A' }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Assigned Sales Person :
                                            </span>
                                            <span>
                                                @if ($lead->staff)
                                                    {{ $lead->staff->first_name }} {{ $lead->staff->last_name }}
                                                @else
                                                    <span class="badge bg-secondary-subtle text-secondary">Unassigned</span>
                                                @endif
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                                <div class="col-lg-6">
                                    <ul class="list-group list-group-flush ">
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Urgency :
                                            </span>
                                            @php
                                                $urgencyTypes = [
                                                    'low' => 'Low',
                                                    'medium' => 'Medium',
                                                    'high' => 'High',
                                                    'critical' => 'Critical',
                                                ];
                                                $urgencyBadgeClass = match ($lead->urgency) {
                                                    'low' => 'bg-success-subtle text-success',
                                                    'medium' => 'bg-warning-subtle text-warning',
                                                    'high' => 'bg-danger-subtle text-danger',
                                                    'critical' => 'bg-danger-subtle text-danger',
                                                    default => 'bg-secondary-subtle text-secondary',
                                                };
                                            @endphp
                                            <span class="badge {{ $urgencyBadgeClass }} fw-semibold">
                                                {{ $urgencyTypes[$lead->urgency] ?? ucfirst($lead->urgency ?? 'N/A') }}
                                            </span>
                                        </li>
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Status :
                                            </span>
                                            @php
                                                $statusTypes = [
                                                    'new' => 'New',
                                                    'contacted' => 'Contacted',
                                                    'qualified' => 'Qualified',
                                                    'proposal' => 'Proposal',
                                                    'won' => 'Won',
                                                    'lost' => 'Lost',
                                                    'nurture' => 'Nurtured',
                                                ];
                                                $statusBadgeClass = match ($lead->status) {
                                                    'new' => 'bg-success-subtle text-success',
                                                    'contacted' => 'bg-warning-subtle text-warning',
                                                    'qualified' => 'bg-primary-subtle text-primary',
                                                    'proposal' => 'bg-info-subtle text-info',
                                                    'won' => 'bg-success-subtle text-success',
                                                    'lost' => 'bg-danger-subtle text-danger',
                                                    'nurture' => 'bg-secondary-subtle text-secondary',
                                                    default => 'bg-secondary-subtle text-secondary',
                                                };
                                            @endphp
                                            <span class="badge {{ $statusBadgeClass }} fw-semibold">
                                                {{ $statusTypes[$lead->status] ?? ucfirst($lead->status ?? 'N/A') }}
                                            </span>
                                        </li>
                                        @if (!empty($statusHistory) && $statusHistory->isNotEmpty())
                                            <li class="list-group-item border-0">
                                                <span class="fw-semibold">Status History :</span>
                                                <ul class="list-unstyled mb-0 mt-2 small">
                                                    @foreach ($statusHistory as $step)
                                                        <li class="mb-1">
                                                            <span class="text-muted">{{ $step['at']->format('d M Y, h:i A') }}</span>
                                                            &mdash;
                                                            @if ($step['from'])
                                                                {{ $statusTypes[$step['from']] ?? ucfirst($step['from']) }} &rarr;
                                                            @else
                                                                Created as
                                                            @endif
                                                            <strong>{{ $statusTypes[$step['to']] ?? ucfirst($step['to']) }}</strong>
                                                            @if ($step['by'])
                                                                <span class="text-muted">by {{ $step['by'] }}</span>
                                                            @endif
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </li>
                                        @endif
                                        <li class="list-group-item border-0 d-flex align-items-center gap-3 flex-wrap">
                                            <span class="fw-semibold text-break">Estimated Value :
                                            </span>
                                            <span>
                                                {{ $lead->estimated_value }}
                                            </span>
                                        </li>
                                        
                                    </ul>
                                </div>
                            </div>

                            @if ($isOnsiteAmcLead)
                                @php
                                    $onsiteTitle = match ($noteSource) {
                                        'mobile_onsite_amc', 'app_onsite_amc' => 'Mobile App Onsite AMC Request',
                                        'website_onsite_amc' => 'Website Onsite AMC Request',
                                        default => 'Onsite AMC Request',
                                    };
                                    $sourceBadge = match ($noteSource) {
                                        'mobile_onsite_amc', 'app_onsite_amc' => 'Mobile App',
                                        'website_onsite_amc' => 'Website',
                                        default => $noteSource ? ucwords(str_replace('_', ' ', $noteSource)) : 'AMC Request',
                                    };
                                @endphp
                                <div class="border-top mt-3 pt-3">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                        <h6 class="fw-semibold mb-0">{{ $onsiteTitle }}</h6>
                                        <span class="badge bg-info-subtle text-info fw-semibold">{{ $sourceBadge }}</span>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <div class="text-muted small">AMC Plan</div>
                                            <div class="fw-semibold">
                                                {{ $leadNotes['amc_plan_name'] ?? 'N/A' }}
                                                @if (!empty($leadNotes['amc_plan_id']))
                                                    <span class="text-muted small fw-normal">(#{{ $leadNotes['amc_plan_id'] }})</span>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="text-muted small">AMC Type</div>
                                            <div class="fw-semibold">{{ ucfirst($leadNotes['amc_type'] ?? 'onsite') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="text-muted small">Preferred Start Date</div>
                                            <div class="fw-semibold">{{ $leadNotes['preferred_start_date'] ?? 'Not specified' }}</div>
                                        </div>
                                        <div class="col-12">
                                            <div class="text-muted small">Additional Notes</div>
                                            <div>{{ !empty($leadNotes['additional_notes']) ? $leadNotes['additional_notes'] : 'No additional notes' }}</div>
                                        </div>
                                    </div>

                                    @if (!empty($leadNotes['products']) && is_array($leadNotes['products']))
                                        <div class="mt-3">
                                            <div class="text-muted small fw-semibold mb-2">Submitted Products / Devices ({{ count($leadNotes['products']) }})</div>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered align-middle mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>#</th>
                                                            <th>Product</th>
                                                            <th>Type</th>
                                                            <th>Brand</th>
                                                            <th>Model No.</th>
                                                            <th>Serial / MAC Address</th>
                                                            <th>Purchase Date</th>
                                                            <th>Description / Issues</th>
                                                            <th>Images</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach ($leadNotes['products'] as $idx => $product)
                                                            @php
                                                                $rawProductType = $product['product_type'] ?? ($product['type'] ?? null);
                                                                $resolvedProductType = is_numeric($rawProductType)
                                                                    ? ($deviceTypeMap[(int) $rawProductType] ?? $rawProductType)
                                                                    : $rawProductType;
                                                                $rawPurchaseDate = $product['purchase_date'] ?? null;
                                                                $formattedPurchaseDate = 'N/A';
                                                                if (!empty($rawPurchaseDate)) {
                                                                    try {
                                                                        $formattedPurchaseDate = \Carbon\Carbon::parse($rawPurchaseDate)->format('d M Y');
                                                                    } catch (\Throwable $e) {
                                                                        $formattedPurchaseDate = $rawPurchaseDate;
                                                                    }
                                                                }
                                                                $prodImages = is_array($product['images'] ?? null) ? $product['images'] : [];
                                                            @endphp
                                                            <tr>
                                                                <td>{{ $idx + 1 }}</td>
                                                                <td class="fw-semibold">{{ $product['product_name'] ?? ($product['name'] ?? 'N/A') }}</td>
                                                                <td>{{ $resolvedProductType ?: 'N/A' }}</td>
                                                                <td>{{ $product['brand_name'] ?? ($product['brand'] ?? 'N/A') }}</td>
                                                                <td>{{ $product['model_number'] ?? ($product['model_no'] ?? 'N/A') }}</td>
                                                                <td><code>{{ $product['mac_address'] ?? ($product['serial_number'] ?? 'N/A') }}</code></td>
                                                                <td>{{ $formattedPurchaseDate }}</td>
                                                                <td>{{ !empty($product['description']) ? $product['description'] : 'N/A' }}</td>
                                                                <td>
                                                                    @if (!empty($prodImages))
                                                                        <div class="d-flex flex-wrap gap-1">
                                                                            @foreach ($prodImages as $img)
                                                                                @php
                                                                                    $imgUrl = \Illuminate\Support\Str::startsWith($img, ['http://', 'https://', '/'])
                                                                                        ? $img
                                                                                        : asset($img);
                                                                                @endphp
                                                                                <img src="{{ $imgUrl }}" alt="Product Image"
                                                                                    style="width: 40px; height: 40px; object-fit: cover; cursor: pointer;"
                                                                                    class="rounded border"
                                                                                    onclick="showImagePopup('{{ $imgUrl }}')">
                                                                            @endforeach
                                                                        </div>
                                                                    @else
                                                                        <span class="text-muted">N/A</span>
                                                                    @endif
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @elseif ($isStructuredLead)
                                <div class="border-top mt-3 pt-3">
                                    <h6 class="fw-semibold mb-3">{{ ucfirst($leadNotes['lead_category']) }} Lead Details</h6>
                                    @if (($leadNotes['lead_category'] ?? null) === 'product')
                                        <div class="row g-3">
                                            <div class="col-md-3"><div class="text-muted small">Product Name</div><div>{{ $leadNotes['product']['name'] ?? 'N/A' }}</div></div>
                                            <div class="col-md-3"><div class="text-muted small">Brand</div><div>{{ $leadNotes['product']['brand'] ?? 'N/A' }}</div></div>
                                            <div class="col-md-3"><div class="text-muted small">Model</div><div>{{ $leadNotes['product']['model'] ?? 'N/A' }}</div></div>
                                            <div class="col-md-3"><div class="text-muted small">Quantity</div><div>{{ $leadNotes['product']['quantity'] ?? 'N/A' }}</div></div>
                                            <div class="col-12"><div class="text-muted small">Product Requirements</div><div>{{ $leadNotes['product']['requirements'] ?? 'No product requirements' }}</div></div>
                                        </div>
                                    @else
                                        <div class="row g-3">
                                            <div class="col-md-3"><div class="text-muted small">Service Type</div><div>{{ ucfirst($leadNotes['service']['type'] ?? 'N/A') }}</div></div>
                                            <div class="col-md-3"><div class="text-muted small">Service Name</div><div>{{ $leadNotes['service']['name'] ?? 'N/A' }}</div></div>
                                            <div class="col-md-3"><div class="text-muted small">Location</div><div>{{ $leadNotes['service']['location'] ?? 'N/A' }}</div></div>
                                            <div class="col-md-3"><div class="text-muted small">Preferred Date</div><div>{{ $leadNotes['service']['preferred_date'] ?? 'N/A' }}</div></div>
                                            <div class="col-12"><div class="text-muted small">Service Requirements</div><div>{{ $leadNotes['service']['requirements'] ?? 'No service requirements' }}</div></div>
                                        </div>
                                        @if (!empty($leadNotes['products']) && is_array($leadNotes['products']))
                                            <div class="table-responsive mt-3"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Product</th><th>Type</th><th>Brand</th><th>Model</th><th>MAC / Serial</th><th>Purchase Date</th></tr></thead><tbody>
                                                @foreach ($leadNotes['products'] as $product)
                                                    <tr><td>{{ $product['product_name'] ?? $product['name'] ?? 'N/A' }}</td><td>{{ $product['product_type'] ?? $product['type'] ?? 'N/A' }}</td><td>{{ $product['brand_name'] ?? $product['brand'] ?? 'N/A' }}</td><td>{{ $product['model_number'] ?? $product['model_no'] ?? 'N/A' }}</td><td>{{ $product['mac_address'] ?? 'N/A' }}</td><td>{{ $product['purchase_date'] ?? 'N/A' }}</td></tr>
                                                @endforeach
                                            </tbody></table></div>
                                        @endif
                                    @endif
                                    <div class="mt-3"><div class="text-muted small">Additional Notes</div><div>{{ $leadNotes['additional_notes'] ?? 'No additional notes' }}</div></div>
                                </div>
                            @elseif ($isGenericJsonNotes)
                                <div class="border-top mt-3 pt-3">
                                    <h6 class="fw-semibold mb-3">Lead Details &amp; Notes</h6>
                                    <div class="row g-3">
                                        @foreach ($leadNotes as $noteKey => $noteVal)
                                            @continue($noteVal === null || $noteVal === '')
                                            <div class="{{ is_array($noteVal) ? 'col-12' : 'col-md-4' }}">
                                                <div class="text-muted small">{{ ucwords(str_replace('_', ' ', (string) $noteKey)) }}</div>
                                                @if (is_array($noteVal))
                                                    <div class="small bg-light p-2 rounded border mt-1">
                                                        @foreach ($noteVal as $subKey => $subVal)
                                                            <div>
                                                                <strong>{{ ucwords(str_replace('_', ' ', (string) $subKey)) }}:</strong>
                                                                {{ is_array($subVal) ? implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $subVal)) : (string) $subVal }}
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <div class="fw-semibold">{{ (string) $noteVal }}</div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @elseif (!empty($lead->notes))
                                <div class="border-top mt-3 pt-3">
                                    <div class="text-muted small">Notes</div>
                                    <div>{{ $lead->notes }}</div>
                                </div>
                            @endif
                        </div>

                    </div>

                    {{-- Products belong to an AMC, not to a newly-created lead. --}}
                    @php $amcProducts = optional($lead->amcs)->amcProducts ?? collect(); @endphp
                    @if($amcProducts->isNotEmpty())
                    <div class="card mt-3">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">AMC Covered Products</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Sr No</th>
                                            <th>Product Image</th>
                                            <th>Product Name</th>
                                            <th>MAC Address</th>
                                            <th>Type</th>
                                            <th>Model No</th>
                                            <th>Purchase Date</th>
                                            <th>Brand</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $srNo = 1; @endphp
                                        @foreach($amcProducts as $product)
                                                <tr>
                                                    <td>{{ $srNo++ }}</td>
                                                    <td>
                                                        @if(!empty($product->images) && is_array($product->images))
                                                            @php $firstImage = $product->images[0]; @endphp
                                                            <img src="{{ asset('storage/' . $firstImage) }}" alt="{{ $product->name }}" style="width: 50px; height: 50px; object-fit: cover; cursor: pointer;" onclick="showImagePopup('{{ asset('storage/' . $firstImage) }}')">
                                                        @else
                                                            <span class="text-muted">N/A</span>
                                                        @endif
                                                    </td>
                                                    <td>{{ $product->name ?? 'N/A' }}</td>
                                                    <td>{{ $product->mac_address ?? 'N/A' }}</td>
                                                    <td>{{ $product->type ?? 'N/A' }}</td>
                                                    <td>{{ $product->model_no ?? 'N/A' }}</td>
                                                    <td>{{ $product->purchase_date ?? 'N/A' }}</td>
                                                    <td>{{ $product->brand ?? 'N/A' }}</td>
                                                </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    @endif

                </div>
            </div>
        </div>
    </div>

    {{-- Assign Sales Person Modal --}}
    <div class="modal fade" id="assignLeadModal" tabindex="-1" aria-labelledby="assignLeadModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="{{ route('leads.assign', $lead->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-header px-4 py-3 border-bottom">
                        <h5 class="modal-title fw-semibold" id="assignLeadModalLabel">Assign Sales Person</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div>
                            <label for="assign_staff_id" class="form-label fw-semibold">Select Sales Person <span class="text-danger">*</span></label>
                            <select name="staff_id" id="assign_staff_id" class="form-select" required>
                                <option value="">-- Select Sales Person --</option>
                                @foreach ($salesPersons as $person)
                                    <option value="{{ $person->id }}" {{ (string) $lead->staff_id === (string) $person->id ? 'selected' : '' }}>
                                        {{ $person->first_name }} {{ $person->last_name }} ({{ $person->staff_role }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer px-4 py-3 border-top bg-light">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Assign</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Change Lead Status Modal --}}
    <div class="modal fade" id="changeStatusModal" tabindex="-1" aria-labelledby="changeStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="{{ route('leads.update-status', $lead->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-header px-4 py-3 border-bottom">
                        <h5 class="modal-title fw-semibold" id="changeStatusModalLabel">Change Lead Status</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div>
                            <label for="lead_status_select" class="form-label fw-semibold">Lead Status <span class="text-danger">*</span></label>
                            <select name="status" id="lead_status_select" class="form-select" required>
                                @foreach ($statusTypes as $key => $label)
                                    <option value="{{ $key }}" {{ $lead->status === $key ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer px-4 py-3 border-top bg-light">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-info text-white">Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="popupOverlay" onclick="closeImagePopup()">
        <span class="closeBtn" onclick="closeImagePopup()">&times;</span>
        <img id="popupImage" src="" alt="Preview" onclick="event.stopPropagation()">
    </div>

    <script>
        function showImagePopup(src) {
            var overlay = document.getElementById('popupOverlay');
            var img = document.getElementById('popupImage');
            if (overlay && img) {
                img.src = src;
                overlay.style.display = 'flex';
            }
        }
        function closeImagePopup() {
            var overlay = document.getElementById('popupOverlay');
            if (overlay) {
                overlay.style.display = 'none';
            }
        }
    </script>
@endsection
