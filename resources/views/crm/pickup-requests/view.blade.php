@extends('crm/layouts/master')

@section('content')
@php
    $name = fn ($p) => $p ? trim(($p->first_name ?? '').' '.($p->last_name ?? '')) : '';
    $sr = $pickup->serviceRequest;
    $product = $pickup->serviceRequestProduct;
    $caseUrl = $sr ? route($sr->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request', $sr->id) : null;
    $when = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y, h:i A') : null;
    $results = [
        'working' => ['Working', 'success'],
        'not_working' => ['Not Working', 'danger'],
        'used' => ['Part Used', 'success'],
    ];
    $result = fn ($s) => $results[$s] ?? [$s ? ucwords(str_replace('_', ' ', $s)) : 'Pending', 'warning'];
    $images = $product ? (json_decode((string) $product->getRawOriginal('images'), true) ?: []) : [];
    $earthingBadge = match ($earthing['status'] ?? null) {
        'working' => ['OK', 'success'],
        'not_working' => ['Problem Found', 'danger'],
        default => [$earthing ? $result($earthing['status'] ?? null)[0] : 'Not Checked', 'warning'],
    };
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h4 class="fs-18 fw-semibold m-0">Pickup Request #{{ $pickup->id }}</h4>
            <a href="{{ route('pickup-requests.index') }}" class="btn btn-sm btn-light">Back to list</a>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="row">
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header border-bottom-dashed d-flex align-items-center justify-content-between gap-2">
                        <h5 class="card-title mb-0">Pickup Details</h5>
                        <div class="d-flex gap-1">
                            @if ($stage['action'] === 'approve')
                                @canroute('service-request.pickup-admin-action')
                                    <button type="button" class="btn btn-sm btn-success pk-action" data-action="approved" data-confirm="Approve this pickup?">Approve</button>
                                    <button type="button" class="btn btn-sm btn-danger pk-action" data-action="cancelled" data-confirm="Cancel this pickup?">Cancel Pickup</button>
                                @endcanroute
                            @elseif ($stage['action'] === 'receive')
                                @canroute('service-request.pickup-received')
                                    <button type="button" class="btn btn-sm btn-success pk-action" data-action="received" data-confirm="Mark this pickup as received at the service centre?">Mark Received</button>
                                @endcanroute
                            @endif
                        </div>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless mb-0">
                            <tr><th style="width: 35%">Service ID</th><td>@if ($caseUrl)<a href="{{ $caseUrl }}">#{{ $sr->request_id }}</a>@else N/A @endif</td></tr>
                            <tr><th>Status</th><td><span class="badge bg-{{ $stage['color'] }}-subtle text-{{ $stage['color'] }} fw-semibold">{{ $stage['label'] }}</span></td></tr>
                            <tr><th>Requested By</th><td>{{ $name($pickup->assignedEngineer?->engineer) ?: 'N/A' }}</td></tr>
                            <tr><th>Pickup Person</th><td>{{ $name($pickup->assignedPerson) ?: 'Not assigned' }}</td></tr>
                            <tr><th>Pickup Reason</th><td class="text-break">{{ $pickup->reason ?: 'N/A' }}</td></tr>
                            <tr><th>Requested On</th><td>{{ $when($pickup->created_at) ?? 'N/A' }}</td></tr>
                            @if ($pickup->received_at)<tr><th>Received On</th><td>{{ $when($pickup->received_at) }}</td></tr>@endif
                        </table>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Device Details</h5></div>
                    <div class="card-body table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Image</th><th>Name</th><th>Type</th><th>Brand</th><th>Model Number</th><th>Serial / MAC</th></tr></thead>
                            <tbody>
                                <tr>
                                    <td>@if ($images)<img src="{{ \App\Support\ApiMediaUrl::make($images[0]) }}" alt="Device" class="rounded border" style="width: 64px; height: 64px; object-fit: cover">@else <span class="text-muted">No image</span>@endif</td>
                                    <td>{{ $product?->name ?? 'N/A' }}</td>
                                    <td>{{ $product ? ucfirst($product->typeLabel()) : 'N/A' }}</td>
                                    <td>{{ $product?->brandLabel() ?? 'N/A' }}</td>
                                    <td>{{ $product?->model_no ?: 'N/A' }}</td>
                                    <td>{{ $product?->mac_address ?: 'N/A' }}</td>
                                </tr>
                            </tbody>
                        </table>
                        @if ($product?->description)<p class="mt-3 mb-0"><span class="fw-semibold">Reported issue:</span> {{ $product->description }}</p>@endif
                    </div>
                </div>

                <div class="card" id="device-intake">
                    <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Pickup Photos &amp; Slip</h5></div>
                    <div class="card-body">
                        @if (in_array($pickup->status, $pickup::COLLECTED, true))
                            @include('crm.service-request.partials.intake', ['pickups' => collect([$pickup]), 'showErrors' => false])
                        @else
                            <p class="text-muted mb-0">{{ $pickup->status === 'cancelled' ? 'This pickup is cancelled.' : 'Photos and the pickup slip are available once the device has been picked up.' }}</p>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Diagnosis Details</h5></div>
                    <div class="card-body table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Check</th><th>Remarks</th><th>Engineer</th><th>Result</th></tr></thead>
                            <tbody>
                                @php($shown = 0)
                                @foreach ($diagnoses as $d)
                                    @foreach ($d->items() as $item)
                                        @continue(! is_array($item))
                                        @php($shown++)
                                        @php([$label, $color] = $result($item['status'] ?? null))
                                        <tr>
                                            <td class="fw-semibold">{{ $item['name'] ?? 'N/A' }}</td>
                                            <td class="text-break">{{ $item['report'] ?? '' }}</td>
                                            <td>{{ ($item['checked_by'] ?? '') ?: ($name($d->assignedEngineer?->engineer) ?: 'N/A') }}</td>
                                            <td><span class="badge bg-{{ $color }}-subtle text-{{ $color }} fw-semibold">{{ $label }}</span></td>
                                        </tr>
                                    @endforeach
                                @endforeach
                                @if (! $shown)
                                    <tr><td colspan="4" class="text-center text-muted">No diagnosis recorded yet.</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card" id="earthing-check">
                    <div class="card-header border-bottom-dashed d-flex align-items-center justify-content-between">
                        <h5 class="card-title mb-0">Earthing Check</h5>
                        <span class="badge bg-{{ $earthingBadge[1] }}-subtle text-{{ $earthingBadge[1] }} fw-semibold" data-earthing="{{ $earthing['status'] ?? 'none' }}">{{ $earthingBadge[0] }}</span>
                    </div>
                    <div class="card-body">
                        @if ($earthing)
                            <p class="mb-1 text-break">{{ $earthing['report'] ?? '' }}</p>
                            @if (! empty($earthing['checked_at']))
                                <p class="small text-muted">Recorded by {{ ($earthing['checked_by'] ?? '') ?: 'N/A' }} on {{ $when($earthing['checked_at']) }}</p>
                            @endif
                        @endif

                        @if ($pickup->status === 'cancelled')
                            <p class="text-muted mb-0">This pickup is cancelled.</p>
                        @elseif ($diagnoses->isEmpty())
                            <p class="text-muted mb-0">The earthing check can be recorded once the engineer has started the diagnosis.</p>
                        @else
                            @canroute('pickup-requests.earthing-check')
                                <form method="POST" action="{{ route('pickup-requests.earthing-check', $pickup->id) }}">
                                    @csrf
                                    @php($selected = old('result', $earthing['status'] ?? ''))
                                    <div class="mb-2">
                                        <label class="form-label" for="earthingResult">Result <span class="text-danger">*</span></label>
                                        <select name="result" id="earthingResult" class="form-select" required>
                                            <option value="">Select result</option>
                                            <option value="working" @selected($selected === 'working')>Earthing OK</option>
                                            <option value="not_working" @selected($selected === 'not_working')>Problem found</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label" for="earthingVoltage">Neutral-earth voltage (V)</label>
                                        <input type="number" step="0.1" min="0" max="500" name="voltage" id="earthingVoltage" class="form-control" value="{{ old('voltage', $earthing['voltage'] ?? '') }}">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="earthingRemarks">Remarks</label>
                                        <textarea name="remarks" id="earthingRemarks" rows="2" maxlength="500" class="form-control" placeholder="Required if a problem is found">{{ old('remarks', $earthing['remarks'] ?? $earthing['report'] ?? '') }}</textarea>
                                    </div>
                                    <button class="btn btn-primary w-100">{{ $earthing ? 'Update' : 'Save' }} Earthing Check</button>
                                </form>
                            @endcanroute
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Customer Details</h5></div>
                    <div class="card-body">
                        <table class="table table-borderless mb-0">
                            <tr><th>Name</th><td>{{ $name($sr?->customer) ?: 'N/A' }}</td></tr>
                            <tr><th>Contact No</th><td>{{ $sr?->customer?->phone ?: 'N/A' }}</td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    // Same endpoints and rules as the pickup list and the case page.
    document.querySelectorAll('.pk-action').forEach((btn) => btn.addEventListener('click', async () => {
        if (!confirm(btn.dataset.confirm)) return;
        const received = btn.dataset.action === 'received';
        btn.disabled = true;
        try {
            const res = await fetch(received ? @json(route('service-request.pickup-received')) : @json(route('service-request.pickup-admin-action')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify(received ? { pickup_id: @json($pickup->id), status: 'received' } : { pickup_id: @json($pickup->id), action: btn.dataset.action }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || data.success === false) throw new Error(data.message || `Request failed (${res.status})`);
            location.reload();
        } catch (e) {
            alert(e.message);
            btn.disabled = false;
        }
    }));
</script>
@endsection