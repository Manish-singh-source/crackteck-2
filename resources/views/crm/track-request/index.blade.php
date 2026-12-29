@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="row pt-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Track Request</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('track-request.track') }}" method="POST" id="service-form">
                            @csrf
                            <div class="row g-3 align-items-end">
                                <div class="col-md-6">
                                    @include('components.form.input', [
                                        'label' => 'Tracking (Service) Id',
                                        'name' => 'service_id',
                                        'type' => 'text',
                                        'placeholder' => 'Enter Service Id',
                                        'required' => true,
                                        'value' => $serviceRequest->request_id ?? '',
                                    ])
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary px-4">View</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        @isset($serviceRequest)
            @php
                $label = fn ($v) => $v ? ucwords(str_replace('_', ' ', $v)) : 'N/A';
                $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d M Y') : 'N/A';
                $customer = $serviceRequest->customer;
                $company = $customer?->companyDetails;
                $join = fn (array $parts) => implode(', ', array_filter($parts)) ?: 'N/A';
                $address = $serviceRequest->addressDetail ?? $customer?->primaryAddress;
                $visit = $serviceRequest->amcScheduleMeetings->first();
                $amc = $visit?->amc;
                $plan = $amc?->amcPlan ?? $serviceRequest->amcPlan;
                $diagnoses = $serviceRequest->products->flatMap->diagnosisDetails;
                $photos = fn (string $column) => $diagnoses->pluck($column)->map(fn ($p) => is_string($p) ? json_decode($p, true) : $p)->flatten()->filter()->values();
                $caseUrl = $serviceRequest->service_type === 'amc'
                    ? route('service-request.view-amc-service-request', $serviceRequest->id)
                    : route('service-request.view-quick-service-request', $serviceRequest->id);
                $statusColor = ['completed' => 'success', 'cancelled' => 'danger', 'closed' => 'secondary', 'pending' => 'warning'][$serviceRequest->status] ?? 'info';
                $sections = [
                    'Customer Details' => [
                        'Customer Name' => trim(($customer?->first_name ?? '').' '.($customer?->last_name ?? '')) ?: 'N/A',
                        'Contact no' => $customer?->phone ?: 'N/A',
                        'Email' => $customer?->email ?: 'N/A',
                        'Customer Type' => $label($customer?->customer_type),
                        'Address' => $address ? $join([$address->address1, $address->address2, $address->city, $address->state, $address->pincode]) : 'N/A',
                        'Company Name' => $company?->company_name ?: 'N/A',
                        'Company Address' => $company ? $join([$company->comp_address1, $company->comp_address2, $company->comp_city, $company->comp_state, $company->comp_pincode]) : 'N/A',
                        'GST No' => $company?->gst_no ?: 'N/A',
                        'PAN No' => $customer?->panCardDetails?->pan_number ?: 'N/A',
                        'Feedback' => $feedback ? $feedback->rating.' / 5'.($feedback->comments ? ' - '.$feedback->comments : '') : 'No feedback yet',
                    ],
                    'Service Details' => [
                        'Service Id' => '#'.$serviceRequest->request_id,
                        'Service Type' => $label($serviceRequest->service_type),
                        'Request Date' => $date($serviceRequest->request_date),
                        'Visit Date' => $date($serviceRequest->reschedule_date ?? $serviceRequest->visit_date),
                        'Notes' => $serviceRequest->additional_notes ?: 'N/A',
                    ],
                ];
                if ($plan) {
                    $sections['AMC Details'] = [
                        'Plan Name' => $plan->plan_name,
                        'Plan Type' => $label($plan->support_type),
                        'Duration (Months)' => $plan->duration ?: 'N/A',
                        'Total Visits' => $plan->total_visits ?? 'N/A',
                        'Contract Start' => $date($amc?->contractStart()),
                        'Contract End' => $date($amc?->contractEnd()),
                        'Description' => $plan->description ?: 'N/A',
                    ];
                }
            @endphp

            <div class="row service-info">
                <div class="col-xl-8">
                    @foreach ($sections as $title => $fields)
                        <div class="card">
                            <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">{{ $title }}</h5>
                                @if ($title === 'Service Details')
                                    <span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }} fw-semibold">{{ $label($serviceRequest->status) }}</span>
                                @endif
                            </div>
                            <div class="card-body">
                                <dl class="row mb-0">
                                    @foreach ($fields as $name => $value)
                                        <dt class="col-sm-3 fw-semibold">{{ $name }}</dt>
                                        <dd class="col-sm-9 text-break">{{ $value }}</dd>
                                    @endforeach
                                </dl>
                            </div>
                        </div>
                    @endforeach

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Product Details</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-borderless align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Image</th>
                                            <th>Name</th>
                                            <th>Type</th>
                                            <th>Brand</th>
                                            <th>Model Number</th>
                                            <th>Purchase Date</th>
                                            <th>Issue</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($serviceRequest->products as $product)
                                            @php
                                                $images = is_string($product->images) ? (json_decode($product->images, true) ?? [$product->images]) : (array) $product->images;
                                                $image = array_values(array_filter($images))[0] ?? null;
                                            @endphp
                                            <tr>
                                                <td>
                                                    @if ($image)
                                                        <a href="{{ \App\Support\ApiMediaUrl::make($image) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($image) }}" alt="{{ $product->name }}" width="80" class="img-fluid"></a>
                                                    @else
                                                        N/A
                                                    @endif
                                                </td>
                                                <td>{{ $product->name }}</td>
                                                <td>{{ $product->typeLabel() }}</td>
                                                <td>{{ $product->brandLabel() }}</td>
                                                <td>{{ $product->model_no ?: 'N/A' }}</td>
                                                <td>{{ $date($product->purchase_date) }}</td>
                                                <td class="text-break">{{ $product->description ?: 'N/A' }}</td>
                                                <td>{{ $label($product->status) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="8" class="text-muted">No products on this request.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Assigned Engineer List</h5>
                        </div>
                        <ul class="list-group list-group-flush">
                            @forelse ($serviceRequest->assignedEngineers as $assigned)
                                <li class="list-group-item d-flex justify-content-between gap-3">
                                    <span>{{ $assigned->engineer ? trim($assigned->engineer->first_name.' '.$assigned->engineer->last_name) : 'N/A' }}</span>
                                    <span class="text-muted">{{ $assigned->status === 'active' ? 'Current' : 'Earlier' }}</span>
                                </li>
                            @empty
                                <li class="list-group-item">No engineers assigned yet.</li>
                            @endforelse
                        </ul>
                    </div>

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Engineer Report Details</h5>
                        </div>
                        <ul class="list-group list-group-flush">
                            @foreach (['Before Service' => 'before_photos', 'After Service' => 'after_photos'] as $title => $column)
                                <li class="list-group-item">
                                    <div class="fw-semibold mb-1">{{ $title }}</div>
                                    @forelse ($photos($column) as $photo)
                                        <a href="{{ \App\Support\ApiMediaUrl::make($photo) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($photo) }}" alt="{{ $title }}" height="60" class="rounded border me-1 mb-1"></a>
                                    @empty
                                        <span class="text-muted">No photos yet.</span>
                                    @endforelse
                                </li>
                            @endforeach
                            <li class="list-group-item">
                                <div class="fw-semibold mb-1">Service Report</div>
                                @forelse ($diagnoses->pluck('diagnosis_notes')->filter() as $note)
                                    <div class="text-break">{{ $note }}</div>
                                @empty
                                    <span class="text-muted">No report yet.</span>
                                @endforelse
                            </li>
                        </ul>
                    </div>

                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Latest Updates</h5>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0">
                                @foreach ($caseHistory as $event)
                                    <li class="border-start border-2 ps-3 pb-3">
                                        <div class="fw-semibold">{{ $event['title'] }}</div>
                                        <small class="text-muted">{{ $event['at']->format('d M Y, h:i A') }}@if ($event['by']) · By {{ $event['by'] }}@endif</small>
                                        @if ($event['detail'] !== '')
                                            <div class="small text-break">{{ $event['detail'] }}</div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            <a href="{{ $caseUrl }}#case-history" class="btn btn-sm btn-primary">View All History</a>
                        </div>
                    </div>
                </div>
            </div>
        @endisset
    </div>
</div>
@endsection
