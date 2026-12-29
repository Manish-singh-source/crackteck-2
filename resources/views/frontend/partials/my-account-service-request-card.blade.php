{{-- One service request. Expects $serviceRequest and $approvals (items awaiting the customer). --}}
@php
    $engineer = $serviceRequest->activeAssignment?->engineer;
    $isClosed = in_array($serviceRequest->status, ['completed', 'closed', 'cancelled'], true);
    $partStatus = [
        'pending' => 'Under review',
        'admin_approved' => 'Waiting for your approval',
        'warehouse_approved' => 'Waiting for your approval',
        'admin_rejected' => 'Not approved',
        'customer_approved' => 'Approved by you',
        'customer_rejected' => 'Rejected by you',
        'assigned' => 'Being arranged',
        'ap_approved' => 'Being arranged',
    ];
    $pickupStatus = [
        'pending' => 'Requested, under review',
        'admin_approved' => 'Waiting for your approval',
        'customer_approved' => 'Approved by you',
        'customer_rejected' => 'Rejected by you',
        'assigned' => 'Pickup person assigned',
        'approved' => 'Pickup scheduled',
        'picked' => 'Device picked up',
        'received' => 'Received at service centre',
    ];
    $diagnosisStatus = [
        'working' => ['Working', 'success'],
        'not_working' => ['Not working', 'danger'],
        'picking' => ['Needs pickup', 'warning'],
        'stock_in_hand' => ['Part replacement', 'warning'],
        'request_part' => ['Part required', 'warning'],
        'used' => ['Part replaced', 'success'],
    ];
@endphp

<div class="card mb-3 {{ $approvals ? 'border-warning border-2' : '' }}">
    <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="fw-semibold">#{{ $serviceRequest->request_id }}</span>
            <span class="text-muted small ms-2">{{ Str::headline($serviceRequest->service_type) }} &middot;
                {{ $serviceRequest->created_at?->format('d M Y') }}</span>
        </div>
        <div>
            @if ($approvals)
                <span class="badge bg-warning text-dark">Action needed</span>
            @endif
            <span class="badge {{ $isClosed ? 'bg-secondary' : 'bg-primary' }}">{{ Str::headline($serviceRequest->status) }}</span>
        </div>
    </div>

    <div class="card-body">
        @if ($serviceRequest->status !== 'cancelled')
            @php
                $devices = $serviceRequest->products;
                $diagnosed = $devices->contains(fn ($p) => $p->diagnosisDetails->isNotEmpty());
                $hasItems = $devices->contains(fn ($p) => $p->requestParts->isNotEmpty() || $p->pickups->isNotEmpty() || $p->repairEstimates->isNotEmpty());
                $finished = in_array($serviceRequest->status, ['completed', 'closed'], true);
                $steps = ['Request received' => true, 'Engineer assigned' => $engineer || $diagnosed || $finished, 'Diagnosis' => $diagnosed || $finished]
                    + ($hasItems ? ['Parts / pickup / approval' => $finished || ($diagnosed && ! $approvals)] : [])
                    + ['Completed' => $finished];
            @endphp
            <div class="d-flex flex-wrap align-items-center gap-1 mb-3">
                @foreach ($steps as $step => $done)
                    <span class="badge {{ $done ? 'bg-success' : 'bg-light text-muted border' }}">{{ $done ? '✓ ' : '' }}{{ $step }}</span>
                    @unless ($loop->last) <span class="text-muted small">&rarr;</span> @endunless
                @endforeach
            </div>
        @endif

        @if ($engineer || $serviceRequest->visit_date || $serviceRequest->reschedule_date)
            <p class="small mb-3">
                @if ($engineer)
                    Engineer: <strong>{{ trim($engineer->first_name . ' ' . $engineer->last_name) }}</strong>
                @endif
                @if ($serviceRequest->reschedule_date ?: $serviceRequest->visit_date)
                    <span class="ms-3">Visit date:
                        <strong>{{ \Carbon\Carbon::parse($serviceRequest->reschedule_date ?: $serviceRequest->visit_date)->format('d M Y') }}</strong></span>
                @endif
            </p>
        @endif

        @foreach ($serviceRequest->products as $product)
            @php
                $returns = $serviceRequest->productReturns->where('product_id', $product->id);
            @endphp
            <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <span class="fw-semibold">{{ $product->name }}
                        <span class="text-muted small fw-normal">{{ $product->model_no }}</span></span>
                    <span class="badge bg-info text-dark">{{ Str::headline($product->status) }}</span>
                </div>
                @if ($product->description)
                    <p class="small text-muted mb-2">Reported issue: {{ $product->description }}</p>
                @endif

                {{-- Diagnosis --}}
                @foreach ($product->diagnosisDetails as $diagnosis)
                    @php
                        $lines = json_decode((string) $diagnosis->diagnosis_list, true) ?: [];
                    @endphp
                    <div class="mt-2">
                        <div class="small fw-semibold">Diagnosis
                            <span class="text-muted fw-normal">{{ $diagnosis->completed_at ? \Carbon\Carbon::parse($diagnosis->completed_at)->format('d M Y') : '' }}</span>
                        </div>
                        <ul class="small mb-1">
                            @foreach ($lines as $line)
                                @if (is_array($line))
                                    @php
                                        [$label, $colour] = $diagnosisStatus[$line['status'] ?? ''] ?? [Str::headline($line['status'] ?? ''), 'secondary'];
                                    @endphp
                                    <li>
                                        {{ $line['name'] ?? 'Check' }}
                                        @if ($label)
                                            <span class="text-{{ $colour }} fw-semibold">- {{ $label }}</span>
                                        @endif
                                        @if (!empty($line['report']))
                                            <span class="text-muted">({{ $line['report'] }})</span>
                                        @endif
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                        @if ($diagnosis->diagnosis_notes)
                            <p class="small mb-1">Engineer notes: {{ $diagnosis->diagnosis_notes }}</p>
                        @endif
                    </div>
                @endforeach

                {{-- Spare parts --}}
                @foreach ($product->requestParts as $part)
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small mt-2 p-2 border rounded">
                        <div>
                            <div class="fw-semibold">Spare part: {{ $part->product?->product_name ?? 'Part' }} &times;
                                {{ $part->requested_quantity ?: 1 }}</div>
                            <div>
                                {{ $part->awaitingCustomer() ? 'Waiting for your approval' : ($partStatus[$part->status] ?? Str::headline($part->status)) }}
                                @if ($part->quote_sent_at)
                                    &middot;
                                    {{ (float) $part->quoted_amount > 0 ? '₹' . number_format((float) $part->quoted_amount, 2) . ' incl. tax' : 'No charge (covered)' }}
                                @elseif ($part->product?->final_price)
                                    &middot; List price ₹{{ number_format((float) $part->product->final_price, 2) }}
                                @endif
                            </div>
                            @if ($part->quote_note)
                                <div class="text-muted">{{ $part->quote_note }}</div>
                            @endif
                        </div>
                        @if (!$isClosed && $part->awaitingCustomer())
                            <form method="POST" action="{{ route('my-account.service-part.decision', $part->id) }}"
                                class="d-flex gap-2">
                                @csrf
                                <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                                <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger"
                                    onclick="return confirm('Reject this spare part?')">Reject</button>
                            </form>
                        @endif
                    </div>
                @endforeach

                {{-- Pickup --}}
                @foreach ($product->pickups as $pickup)
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small mt-2 p-2 border rounded">
                        <div>
                            <div class="fw-semibold">Device pickup</div>
                            <div>{{ $pickupStatus[$pickup->status] ?? Str::headline($pickup->status) }}</div>
                            @if ($pickup->reason)
                                <div class="text-muted">Reason: {{ $pickup->reason }}</div>
                            @endif
                        </div>
                        @if (!$isClosed && $pickup->status === 'admin_approved')
                            <form method="POST" action="{{ route('my-account.service-pickup.decision', $pickup->id) }}"
                                class="d-flex gap-2">
                                @csrf
                                <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve Pickup</button>
                                <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger"
                                    onclick="return confirm('Reject this pickup?')">Reject</button>
                            </form>
                        @endif
                    </div>
                @endforeach

                {{-- Repair estimates --}}
                @foreach ($product->repairEstimates as $estimate)
                    <div class="small mt-2 p-2 border rounded">
                        <div class="fw-semibold">Repair estimate {{ $estimate->estimate_number }} -
                            ₹{{ number_format((float) $estimate->grand_total, 2) }}</div>
                        <div>
                            {{ \App\Models\RepairEstimate::STATUS_LABELS[$estimate->status][0] ?? Str::headline($estimate->status) }}
                            @if ($estimate->status === 'approved')
                                &middot; Repair: {{ Str::headline($estimate->repair_status) }}
                            @endif
                            @if ($estimate->awaitingCustomer() && $estimate->valid_until)
                                &middot; Valid until {{ $estimate->valid_until->format('d M Y') }}
                            @endif
                        </div>
                        <ul class="mb-1">
                            @foreach ($estimate->items ?? [] as $item)
                                <li>{{ $item['description'] ?? '' }} &times; {{ $item['quantity'] ?? 1 }} -
                                    ₹{{ number_format((float) ($item['amount'] ?? 0), 2) }}</li>
                            @endforeach
                        </ul>
                        @if ((float) $estimate->tax_amount > 0)
                            <div>Tax: ₹{{ number_format((float) $estimate->tax_amount, 2) }}</div>
                        @endif
                        @if ($estimate->notes)
                            <div class="text-muted">{{ $estimate->notes }}</div>
                        @endif
                        @if (!$isClosed && $estimate->awaitingCustomer())
                            <form method="POST" action="{{ route('my-account.repair-estimate.decision', $estimate->id) }}"
                                class="d-flex flex-wrap gap-2 mt-2">
                                @csrf
                                <input type="text" name="note" maxlength="900" class="form-control form-control-sm w-auto flex-grow-1"
                                    placeholder="Comment (required to reject)">
                                <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                                <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger">Reject</button>
                            </form>
                        @endif
                    </div>
                @endforeach

                {{-- Return of the device --}}
                @foreach ($returns as $return)
                    <div class="small mt-2 p-2 border rounded">
                        <span class="fw-semibold">Device return:</span> {{ Str::headline($return->status) }}
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
</div>
