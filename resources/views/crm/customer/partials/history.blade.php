@include('crm.customer.partials.timeline')

@php
    $label = fn ($value) => $value ? ucwords(str_replace('_', ' ', $value)) : 'N/A';
    $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d M Y') : 'N/A';
    $color = fn ($value) => match ($value) {
        'completed', 'delivered', 'active', 'paid' => 'success',
        'cancelled', 'rejected', 'failed', 'expired', 'missed' => 'danger',
        'pending', 'partial' => 'warning',
        default => 'info',
    };
@endphp

{{-- Order history --}}
<div class="card">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0">Order History ({{ $orders->count() }})</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="text-muted table-light">
                    <tr class="text-uppercase">
                        <th>Order Number</th>
                        <th>Products &amp; HSN</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td><a href="{{ route('order.view', $order->id) }}" class="fw-semibold link-primary">#{{ $order->order_number }}</a></td>
                            <td>
                                @foreach ($order->orderItems as $item)
                                    <div>
                                        {{ $item->product_name }} &times; {{ $item->quantity }}
                                        <small class="text-muted">(HSN: {{ $item->hsn_code ?: 'N/A' }}, ₹{{ number_format($item->line_total, 2) }})</small>
                                    </div>
                                @endforeach
                            </td>
                            <td>₹{{ number_format($order->total_amount, 2) }}</td>
                            <td>
                                {{ $label($order->orderPayments->sortByDesc('id')->first()?->payment_method ?? $order->payments->sortByDesc('id')->first()?->method) }}
                                <br><span class="badge bg-{{ $color($order->payment_status) }}">{{ $label($order->payment_status) }}</span>
                            </td>
                            <td><span class="badge bg-{{ $color($order->status) }}">{{ $label($order->status) }}</span></td>
                            <td>{{ $date($order->created_at) }}</td>
                            <td>
                                <a href="{{ route('order.view', $order->id) }}" class="btn btn-sm btn-outline-info" title="View order"><i class="mdi mdi-eye-outline"></i></a>
                                <a href="{{ route('order.invoice', $order->id) }}" class="btn btn-sm btn-outline-success" title="Invoice" target="_blank"><i class="mdi mdi-file-pdf-box"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No orders found for this customer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Service history --}}
<div class="card">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0">Service History ({{ $serviceRequests->count() }})</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="text-muted table-light">
                    <tr class="text-uppercase">
                        <th>Service ID</th>
                        <th>Service Type</th>
                        <th>Products</th>
                        <th>Source</th>
                        <th>Request Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($serviceRequests as $serviceRequest)
                        @php
                            $url = route($serviceRequest->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request', $serviceRequest->id);
                        @endphp
                        <tr>
                            <td><a href="{{ $url }}" class="fw-semibold link-primary">#{{ $serviceRequest->request_id }}</a></td>
                            <td>{{ $serviceRequest->service_type === 'amc' ? 'AMC' : $label($serviceRequest->service_type) }}</td>
                            <td>{{ $serviceRequest->products->pluck('name')->filter()->implode(', ') ?: 'N/A' }}</td>
                            <td>{{ $label($serviceRequest->request_source) }}</td>
                            <td>{{ $date($serviceRequest->request_date ?? $serviceRequest->created_at) }}</td>
                            <td><span class="badge bg-{{ $color($serviceRequest->status) }}">{{ $label($serviceRequest->status) }}</span></td>
                            <td><a href="{{ $url }}" class="btn btn-sm btn-outline-info" title="View service request"><i class="mdi mdi-eye-outline"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No service requests found for this customer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- AMC history --}}
<div class="card">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0">AMC History ({{ $amcs->count() }})</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="text-muted table-light">
                    <tr class="text-uppercase">
                        <th>AMC ID</th>
                        <th>Plan</th>
                        <th>Period</th>
                        <th>Products</th>
                        <th>Visits Done</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($amcs as $amc)
                        <tr>
                            <td><a href="{{ route('amcs-request.view', $amc->id) }}" class="fw-semibold link-primary">#{{ $amc->request_id }}</a></td>
                            <td>
                                {{ $amc->amcPlan?->plan_name ?? 'N/A' }}
                                <br><small class="text-muted">{{ $label($amc->amc_type) }}</small>
                            </td>
                            <td>{{ $amc->start_date ?? 'N/A' }} – {{ $amc->end_date ?? 'N/A' }}</td>
                            <td>{{ $amc->amcProducts->count() }}</td>
                            <td>{{ $amc->amcScheduleMeetings->where('status', 'completed')->count() }} / {{ $amc->amcScheduleMeetings->count() }}</td>
                            <td>
                                ₹{{ number_format((float) $amc->payment_amount, 2) }}
                                <br><span class="badge bg-{{ $color($amc->payment_status) }}">{{ $label($amc->payment_status) }}</span>
                            </td>
                            <td><span class="badge bg-{{ $color($amc->status) }}">{{ $label($amc->status) }}</span></td>
                            <td><a href="{{ route('amcs-request.view', $amc->id) }}" class="btn btn-sm btn-outline-info" title="View AMC"><i class="mdi mdi-eye-outline"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No AMC records found for this customer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>


{{-- Call history --}}
<div class="card">
    <div class="card-header border-bottom-dashed d-flex justify-content-between">
        <h5 class="card-title mb-0">Call History ({{ $callLogs->count() }})</h5>
        <a href="{{ route('call-logs.index', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-primary">Log a Call</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="text-muted table-light">
                    <tr class="text-uppercase"><th>Call Time</th><th>Direction</th><th>Subject</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse ($callLogs as $log)
                        <tr>
                            <td>{{ $log->called_at->format('d M Y, h:i A') }}</td>
                            <td>{{ $label($log->direction) }}</td>
                            <td>{{ $log->subject }}</td>
                            <td>{{ $label($log->status) }}</td>
                            <td><a href="{{ route('call-logs.view', $log->id) }}" class="btn btn-sm btn-outline-info" title="View call"><i class="mdi mdi-eye-outline"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No calls logged for this customer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>