@extends('crm/layouts/master')

@section('content')
@php
    $name = fn ($p) => $p ? trim(($p->first_name ?? '').' '.($p->last_name ?? '')) : '';
    $ago = fn ($h) => $h >= 24 ? intdiv($h, 24).'d '.($h % 24).'h' : max($h, 0).'h';
    $caseUrl = fn ($sr) => $sr ? route(($sr->service_type ?? '') === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request', $sr->id) : '#';
    $tabs = [
        'active' => ['All Active', $summary['active'], 'primary'],
        'needs_action' => ['Needs Action', $summary['needs_action'], 'danger'],
    ];
    foreach ($stages as $key => $s) {
        $tabs[$key] = [$s['label'], $counts[$key] ?? 0, $s['color']];
    }
    $tabs['all'] = ['All', $counts->sum(), 'secondary'];
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Pickup Requests</h4>
                <div class="text-muted small">Track every product pickup from engineer request to receipt at the service centre.</div>
            </div>
        </div>

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        {{-- Summary --}}
        <div class="row g-3 mb-3">
            @foreach ([
                ['Active Pickups', $summary['active'], 'primary', ['stage' => 'active'], 'la-truck'],
                ['Needs Admin Action', $summary['needs_action'], 'danger', ['stage' => 'needs_action'], 'la-hand-paper'],
                ['Stuck > '.$stuckHours.'h', $summary['stuck'], 'warning', ['stage' => 'active', 'stuck' => 1], 'la-hourglass-end'],
                ['Ready to Assign', $counts['customer_approved'] ?? 0, 'info', ['stage' => 'customer_approved'], 'la-user-plus'],
                ['In Transit', $counts['picked'] ?? 0, 'primary', ['stage' => 'picked'], 'la-shipping-fast'],
                ['Received', $counts['received'] ?? 0, 'success', ['stage' => 'received'], 'la-box'],
            ] as [$label, $value, $tone, $params, $icon])
                <div class="col-6 col-md-4 col-xl-2">
                    <a href="{{ route('pickup-requests.index', $params) }}" class="text-decoration-none">
                        <div class="card mb-0 h-100">
                            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="text-muted small">{{ $label }}</div>
                                    <div class="fs-22 fw-bold text-{{ $tone }}">{{ $value }}</div>
                                </div>
                                <i class="las {{ $icon }} fs-2 text-{{ $tone }} opacity-50"></i>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap gap-1 mb-3">
                    @foreach ($tabs as $key => [$label, $count, $tone])
                        <a href="{{ route('pickup-requests.index', array_filter(['stage' => $key, 'search' => $search])) }}"
                           class="btn btn-sm {{ $stage === $key ? 'btn-'.$tone : 'btn-light' }}">
                            {{ $label }} <span class="badge {{ $stage === $key ? 'bg-white text-'.$tone : 'bg-'.$tone.'-subtle text-'.$tone }} ms-1">{{ $count }}</span>
                        </a>
                    @endforeach
                </div>

                <form method="GET" class="row g-2 align-items-center mb-3">
                    <input type="hidden" name="stage" value="{{ $stage }}">
                    <div class="col-md-4">
                        <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="Case ID, customer, phone, product or pickup person">
                    </div>
                    <div class="col-auto">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="stuck" value="1" id="stuckOnly" @checked($stuckOnly) onchange="this.form.submit()">
                            <label class="form-check-label" for="stuckOnly">Only stuck (&gt; {{ $stuckHours }}h in stage)</label>
                        </div>
                    </div>
                    <div class="col-auto d-flex gap-1">
                        <button class="btn btn-primary"><i class="las la-search"></i> Search</button>
                        @if ($search || $stuckOnly)<a href="{{ route('pickup-requests.index', ['stage' => $stage]) }}" class="btn btn-light">Clear</a>@endif
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Case</th>
                                <th>Customer</th>
                                <th>Product</th>
                                <th>Requested By</th>
                                <th>Pickup Person</th>
                                <th>Stage</th>
                                <th>In Stage</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($pickups as $p)
                                @php($st = $stages[$p->status] ?? ['label' => ucfirst((string) $p->status), 'color' => 'secondary'])
                                @php($sr = $p->serviceRequest)
                                <tr class="{{ $p->is_stuck ? 'table-warning' : '' }}">
                                    <td class="fw-semibold">
                                        <a href="{{ $caseUrl($sr) }}">#{{ $sr->request_id ?? 'N/A' }}</a>
                                        <div class="small text-muted">{{ ucwords(str_replace('_', ' ', (string) ($sr->service_type ?? ''))) }} · {{ $p->created_at?->format('d M Y') }}</div>
                                    </td>
                                    <td>{{ $name($sr?->customer) ?: 'N/A' }}<div class="small text-muted">{{ $sr?->customer?->phone }}</div></td>
                                    <td style="max-width: 200px;">
                                        {{ $p->serviceRequestProduct->name ?? 'Product #'.$p->product_id }}
                                        <div class="small text-muted">{{ trim(($p->serviceRequestProduct->brand ?? '').' '.($p->serviceRequestProduct->model_no ?? '')) }}</div>
                                        @if ($p->reason)<div class="small text-muted text-truncate" title="{{ $p->reason }}">{{ $p->reason }}</div>@endif
                                    </td>
                                    <td class="small">{{ $name($p->assignedEngineer?->engineer) ?: 'N/A' }}</td>
                                    <td class="small">
                                        @if ($p->assignedPerson)
                                            {{ $name($p->assignedPerson) }}
                                            <div><span class="badge bg-{{ $p->assigned_person_type === 'engineer' ? 'primary' : 'info' }}-subtle text-{{ $p->assigned_person_type === 'engineer' ? 'primary' : 'info' }}">{{ $p->assigned_person_type === 'engineer' ? 'Engineer' : 'Delivery Man' }}</span></div>
                                        @else
                                            <span class="text-muted">Not assigned</span>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-{{ $st['color'] }}">{{ $st['label'] }}</span></td>
                                    <td class="small text-nowrap">
                                        @if ($p->is_open)
                                            <span class="{{ $p->is_stuck ? 'text-danger fw-semibold' : '' }}">{{ $ago($p->stage_hours) }}</span>
                                            @if ($p->is_stuck)<i class="las la-exclamation-triangle text-danger" title="Waiting longer than {{ $stuckHours }}h"></i>@endif
                                        @else
                                            <span class="text-muted">{{ $p->stage_since?->format('d M Y') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center text-nowrap">
                                        @switch($p->next_action)
                                            @case('approve')
                                                <button class="btn btn-sm btn-success pk-action" data-kind="admin" data-action="approved" data-id="{{ $p->id }}" title="Approve pickup"><i class="las la-check"></i></button>
                                                <button class="btn btn-sm btn-outline-danger pk-action" data-kind="admin" data-action="cancelled" data-id="{{ $p->id }}" title="Cancel pickup"><i class="las la-times"></i></button>
                                                @break
                                            @case('assign')
                                                <button class="btn btn-sm btn-primary pk-assign" data-sr="{{ $p->request_id }}" data-case="#{{ $sr->request_id ?? '' }}" title="Assign pickup person"><i class="las la-user-plus"></i> Assign</button>
                                                @break
                                            @case('receive')
                                                <button class="btn btn-sm btn-success pk-action" data-kind="receive" data-id="{{ $p->id }}" title="Mark received at service centre"><i class="las la-box"></i> Received</button>
                                                @break
                                            @case('review')
                                                <a href="{{ $caseUrl($sr) }}" class="btn btn-sm btn-outline-danger" title="Customer rejected the pickup: review the case"><i class="las la-eye"></i> Review</a>
                                                @break
                                        @endswitch
                                        <button class="btn btn-sm btn-light pk-track" title="Track"
                                            data-case="#{{ $sr->request_id ?? '' }}"
                                            data-steps="{{ json_encode([
                                                ['Requested by engineer', $p->created_at?->format('d M Y, h:i A')],
                                                ['Approved by admin', $p->admin_approved_at?->format('d M Y, h:i A')],
                                                [$p->customer_rejected_at ? 'Rejected by customer' : 'Approved by customer', ($p->customer_rejected_at ?? $p->customer_approved_at)?->format('d M Y, h:i A')],
                                                ['Assigned to '.($name($p->assignedPerson) ?: 'pickup person'), $p->assigned_at?->format('d M Y, h:i A')],
                                                ['Picked from customer', $p->picked_at?->format('d M Y, h:i A')],
                                                ['Received at service centre', $p->received_at?->format('d M Y, h:i A')],
                                                ['Returned', $p->returned_at?->format('d M Y, h:i A')],
                                                ['Cancelled', $p->cancelled_at?->format('d M Y, h:i A')],
                                            ]) }}"><i class="las la-route"></i></button>
                                        @if (in_array($p->status, $p::COLLECTED, true))
                                            @canroute('service-request.pickup-slip')
                                                <a href="{{ route('service-request.pickup-slip', $p->id) }}" target="_blank" class="btn btn-sm btn-light" title="Print pickup slip"><i class="las la-print"></i></a>
                                            @endcanroute
                                        @endif
                                        <a href="{{ route('pickup-requests.view', $p->id) }}" class="btn btn-sm btn-light" title="Pickup details, photos and earthing check"><i class="las la-eye"></i></a>
                                        <a href="{{ $caseUrl($sr) }}" class="btn btn-sm btn-light" title="Open case"><i class="las la-external-link-alt"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">No pickups in this view.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Assign modal --}}
<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="assignForm">
            <div class="modal-header">
                <h5 class="modal-title">Assign Pickup: <span id="assignCase"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="service_request_id" id="assignSr">
                <div class="mb-3">
                    <label class="form-label">Assign To</label>
                    <select name="assigned_person_id" id="assignPerson" class="form-select" required>
                        <option value="">Select a person</option>
                        @foreach (['delivery_man' => 'Delivery Men', 'engineer' => 'Engineers'] as $role => $label)
                            <optgroup label="{{ $label }}">
                                @foreach ($people->where('staff_role', $role) as $person)
                                    <option value="{{ $person->id }}" data-type="{{ $role }}">{{ $name($person) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="alert alert-danger d-none mb-0" id="assignError"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Assign</button>
            </div>
        </form>
    </div>
</div>

{{-- Track modal --}}
<div class="modal fade" id="trackModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pickup Timeline: <span id="trackCase"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"><ul class="list-unstyled mb-0" id="trackSteps"></ul></div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const urls = {
        admin: @json(route('service-request.pickup-admin-action')),
        receive: @json(route('service-request.pickup-received')),
        assign: @json(route('service-request.assign-pickup')),
    };

    async function post(url, body) {
        const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.success === false) throw new Error(data.message || `Request failed (${res.status})`);
        return data;
    }

    // Approve / cancel / mark received: existing endpoints, same rules as the case page.
    document.querySelectorAll('.pk-action').forEach((btn) => btn.addEventListener('click', async () => {
        const kind = btn.dataset.kind;
        const label = kind === 'receive' ? 'mark this pickup as received at the service centre' : (btn.dataset.action === 'approved' ? 'approve this pickup' : 'cancel this pickup');
        if (!confirm(`Are you sure you want to ${label}?`)) return;
        btn.disabled = true;
        try {
            const data = kind === 'receive'
                ? await post(urls.receive, { pickup_id: btn.dataset.id, status: 'received' })
                : await post(urls.admin, { pickup_id: btn.dataset.id, action: btn.dataset.action });
            alert(data.message || 'Done.');
            location.reload();
        } catch (e) {
            alert(e.message);
            btn.disabled = false;
        }
    }));

    const assignModal = new bootstrap.Modal(document.getElementById('assignModal'));
    document.querySelectorAll('.pk-assign').forEach((btn) => btn.addEventListener('click', () => {
        document.getElementById('assignSr').value = btn.dataset.sr;
        document.getElementById('assignCase').textContent = btn.dataset.case;
        document.getElementById('assignError').classList.add('d-none');
        assignModal.show();
    }));
    document.getElementById('assignForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const person = document.getElementById('assignPerson');
        const opt = person.selectedOptions[0];
        const err = document.getElementById('assignError');
        try {
            await post(urls.assign, { service_request_id: document.getElementById('assignSr').value, assigned_person_id: person.value, assigned_person_type: opt?.dataset.type });
            location.reload();
        } catch (ex) {
            err.textContent = ex.message;
            err.classList.remove('d-none');
        }
    });

    const trackModal = new bootstrap.Modal(document.getElementById('trackModal'));
    document.querySelectorAll('.pk-track').forEach((btn) => btn.addEventListener('click', () => {
        const steps = JSON.parse(btn.dataset.steps).filter(([label, at], i) => at || i < 6); // hide returned/cancelled unless they happened
        document.getElementById('trackCase').textContent = btn.dataset.case;
        document.getElementById('trackSteps').innerHTML = steps.map(([label, at]) => `
            <li class="d-flex gap-2 mb-2">
                <i class="las ${at ? 'la-check-circle text-success' : 'la-circle text-muted'} fs-5"></i>
                <div><div class="${at ? 'fw-semibold' : 'text-muted'}">${esc(label)}</div><div class="small text-muted">${at ? esc(at) : 'Not yet'}</div></div>
            </li>`).join('');
        trackModal.show();
    }));
})();
</script>
@endsection
