<div class="mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="fw-semibold mb-0">Product Warranties &amp; Claim Time</h4>
    </div>

    @if ($warranties->isEmpty())
        <div class="alert alert-info mb-0">
            No product warranties or warranty claims found for your account yet.
        </div>
    @else
        @foreach ($warranties as $warranty)
            @php
                $product = $warranty->product;
                $openClaim = $warranty->openClaim;
            @endphp
            <div class="card mb-3">
                <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-semibold">{{ $product->product_name ?? 'Product' }}</span>
                        <span class="text-muted small ms-2">({{ $warranty->warranty_number }})</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @if ($openClaim)
                            <span class="badge {{ $openClaim->status_badge }}">
                                Claim {{ $openClaim->claim_number }}: {{ $openClaim->status_label }}
                            </span>
                        @endif
                        <span class="badge {{ $warranty->status_badge }}">{{ $warranty->status_label }}</span>
                    </div>
                </div>

                <div class="card-body">
                    {{-- Product & Warranty Details --}}
                    <div class="row g-3 align-items-start">
                        @if ($product && $product->main_product_image)
                            <div class="col-md-2 text-center">
                                <img src="{{ asset($product->main_product_image) }}"
                                    alt="{{ $product->product_name }}"
                                    class="img-fluid rounded border"
                                    style="max-height: 90px; object-fit: contain;">
                            </div>
                        @endif
                        <div class="{{ $product && $product->main_product_image ? 'col-md-10' : 'col-12' }}">
                            <div class="row g-2 small">
                                <div class="col-md-4 col-sm-6">
                                    <strong>Product:</strong> {{ $product->product_name ?? 'N/A' }}
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>Brand:</strong> {{ $product->brand->name ?? 'N/A' }}
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>Category:</strong>
                                    {{ $product->parentCategorie->name ?? 'N/A' }}
                                    @if ($product?->subCategorie?->name)
                                        / {{ $product->subCategorie->name }}
                                    @endif
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>SKU:</strong> {{ $product->sku ?? 'N/A' }}
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>Model No:</strong> {{ $product->model_no ?? 'N/A' }}
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>HSN Code:</strong> {{ $product->hsn_code ?? 'N/A' }}
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>Current Serial:</strong>
                                    <code>{{ $warranty->serial_number ?? 'Not assigned' }}</code>
                                    @if ($warranty->original_serial_number && $warranty->original_serial_number !== $warranty->serial_number)
                                        <span class="text-muted">(Orig: {{ $warranty->original_serial_number }})</span>
                                    @endif
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>Warranty Period:</strong>
                                    {{ $warranty->warranty_months }} months
                                    @if ($product?->brand_warranty)
                                        <span class="text-muted">(Brand: {{ $product->brand_warranty }})</span>
                                    @endif
                                </div>
                                <div class="col-md-4 col-sm-6">
                                    <strong>Valid:</strong>
                                    {{ $warranty->start_date->format('d M Y') }} &ndash; {{ $warranty->end_date->format('d M Y') }}
                                    @if ($warranty->status === 'active')
                                        <span class="text-success fw-semibold">({{ $warranty->days_left }} days left)</span>
                                    @endif
                                </div>
                                @if ($warranty->order)
                                    <div class="col-md-4 col-sm-6">
                                        <strong>Order No:</strong> {{ $warranty->order->order_number }}
                                    </div>
                                @endif
                                <div class="col-md-4 col-sm-6">
                                    <strong>Total Repairs:</strong> {{ $warranty->repair_count }}
                                </div>
                                @if ($product?->short_description)
                                    <div class="col-12 text-muted mt-1">
                                        <strong>Product Info:</strong> {{ \Illuminate\Support\Str::limit(strip_tags($product->short_description), 220) }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Active Claim Turnaround Banner --}}
                    @if ($openClaim)
                        @php
                            $expectedReturn = $openClaim->effective_expected_return_date;
                            $remainingDays = $openClaim->remaining_days;
                        @endphp
                        <div class="alert alert-light border mt-3 mb-2">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <strong>Active Warranty Claim ({{ $openClaim->claim_number }}):</strong>
                                    {{ $openClaim->issue_description }}
                                    <div class="small text-muted mt-1">
                                        Received on {{ $openClaim->received_date->format('d M Y') }}
                                        @if ($openClaim->service_center_name)
                                            &bull; Service Center: {{ $openClaim->service_center_name }}
                                            @if ($openClaim->service_center_phone)
                                                ({{ $openClaim->service_center_phone }})
                                            @endif
                                        @endif
                                        @if ($openClaim->sent_for_repair_date)
                                            &bull; Sent on {{ $openClaim->sent_for_repair_date->format('d M Y') }}
                                        @endif
                                    </div>
                                </div>
                                <div class="text-md-end">
                                    @if ($openClaim->estimated_days || $expectedReturn)
                                        <div class="fw-semibold">
                                            Estimated Return Time:
                                            @if ($openClaim->estimated_days)
                                                {{ $openClaim->estimated_days }} {{ $openClaim->estimated_days === 1 ? 'day' : 'days' }}
                                            @endif
                                        </div>
                                        @if ($expectedReturn)
                                            <div class="small text-muted">Expected by {{ $expectedReturn->format('d M Y') }}</div>
                                        @endif
                                        @if ($remainingDays !== null)
                                            @if ($remainingDays > 0)
                                                <span class="badge bg-info text-dark mt-1">{{ $remainingDays }} {{ $remainingDays === 1 ? 'day' : 'days' }} left</span>
                                            @elseif ($remainingDays === 0)
                                                <span class="badge bg-warning text-dark mt-1">Expected today</span>
                                            @else
                                                <span class="badge bg-danger mt-1">{{ abs($remainingDays) }} {{ abs($remainingDays) === 1 ? 'day' : 'days' }} overdue</span>
                                            @endif
                                        @endif
                                    @else
                                        <span class="text-muted small">Estimated return time pending</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Claim History Table --}}
                    <div class="mt-3">
                        <h6 class="fw-semibold mb-2">Warranty Claim History ({{ $warranty->claims->count() }})</h6>
                        @if ($warranty->claims->isEmpty())
                            <p class="text-muted small mb-0">No warranty claims recorded for this product.</p>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Claim No</th>
                                            <th>Issue</th>
                                            <th>Received</th>
                                            <th>Service Center</th>
                                            <th>Serial</th>
                                            <th>Warranty Claim Time</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($warranty->claims as $claim)
                                            @php
                                                $claimExpected = $claim->effective_expected_return_date;
                                                $claimRemaining = $claim->remaining_days;
                                                $claimSuccessDays = $claim->successful_turnaround_days;
                                            @endphp
                                            <tr>
                                                <td class="fw-semibold">{{ $claim->claim_number }}</td>
                                                <td>{{ $claim->issue_description }}</td>
                                                <td>{{ $claim->received_date->format('d M Y') }}</td>
                                                <td>
                                                    @if ($claim->service_center_name)
                                                        {{ $claim->service_center_name }}
                                                        @if ($claim->sent_for_repair_date)
                                                            <div class="small text-muted">Sent {{ $claim->sent_for_repair_date->format('d M Y') }}</div>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if ($claim->new_serial_number)
                                                        {{ $claim->old_serial_number }} &rarr; <strong>{{ $claim->new_serial_number }}</strong>
                                                    @else
                                                        {{ $claim->old_serial_number ?? '-' }}
                                                    @endif
                                                </td>
                                                <td>
                                                    @if ($claimSuccessDays !== null)
                                                        <span class="badge bg-success-subtle text-success">
                                                            Completed in {{ $claimSuccessDays }} {{ $claimSuccessDays === 1 ? 'day' : 'days' }}
                                                        </span>
                                                        <div class="small text-muted mt-1">
                                                            {{ $claim->received_date->format('d M') }} &rarr; {{ $claim->repaired_date->format('d M Y') }}
                                                        </div>
                                                        @if ($claim->estimated_days)
                                                            <div class="small text-muted">Est: {{ $claim->estimated_days }} {{ $claim->estimated_days === 1 ? 'day' : 'days' }}</div>
                                                        @endif
                                                    @elseif (in_array($claim->status, ['received', 'in_repair'], true) && ($claim->estimated_days || $claimExpected))
                                                        @if ($claim->estimated_days)
                                                            <div>Est: {{ $claim->estimated_days }} {{ $claim->estimated_days === 1 ? 'day' : 'days' }}</div>
                                                        @endif
                                                        @if ($claimExpected)
                                                            <div class="small text-muted">Return: {{ $claimExpected->format('d M Y') }}</div>
                                                        @endif
                                                        @if ($claimRemaining !== null)
                                                            <div class="small mt-1">
                                                                @if ($claimRemaining > 0)
                                                                    <span class="text-info fw-semibold">{{ $claimRemaining }} {{ $claimRemaining === 1 ? 'day' : 'days' }} left</span>
                                                                @elseif ($claimRemaining === 0)
                                                                    <span class="text-warning fw-semibold">Expected today</span>
                                                                @else
                                                                    <span class="text-danger fw-semibold">{{ abs($claimRemaining) }} {{ abs($claimRemaining) === 1 ? 'day' : 'days' }} overdue</span>
                                                                @endif
                                                            </div>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <span class="badge {{ $claim->status_badge }}">{{ $claim->status_label }}</span>
                                                    @if ($claim->rejection_reason)
                                                        <div class="small text-danger mt-1">{{ $claim->rejection_reason }}</div>
                                                    @endif
                                                    @if ($claim->repair_notes)
                                                        <div class="small text-muted mt-1">{{ $claim->repair_notes }}</div>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    @endif
</div>
