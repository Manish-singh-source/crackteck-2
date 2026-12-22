@extends('crm.layouts.master')

@section('content')
@use('App\Models\ServiceRequestClosureRequest', 'Closure')
@php
    $name = fn ($p) => $p ? trim($p->first_name.' '.$p->last_name) : '—';
    $caseUrl = fn ($sr) => $sr ? route($sr->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request', $sr->id) : '#';
    $pretty = fn ($s) => ucwords(str_replace('_', ' ', (string) $s));
    $tabs = [
        'pending' => ['Pending Approval', $counts['pending'] ?? 0, 'warning'],
        'approved' => ['Approved', ($counts['approved'] ?? 0) + ($counts['reversed'] ?? 0), 'success'],
        'rejected' => ['Rejected', $counts['rejected'] ?? 0, 'danger'],
        'all' => ['All Requests', $counts->sum(), 'secondary'],
        'cases' => ['Cancelled & Closed Cases', $caseCounts->sum(), 'dark'],
    ];
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Cancel / Close Cases</h4>
                <div class="text-muted small">Every cancellation or closure needs approval from an authorised approver, who cannot be the person who requested it.</div>
            </div>
            <div>
                <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#raiseModal"><i class="las la-ban"></i> Request Cancel / Close</button>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif

        <div class="alert {{ $isApprover ? 'alert-success' : 'alert-light border' }} py-2 small d-flex flex-wrap gap-2 align-items-center">
            <i class="las la-user-shield fs-5"></i>
            @if ($isApprover)
                <span>You are an <strong>authorised approver</strong>. You can approve or reject requests raised by others, and reopen cancelled or closed cases.</span>
            @else
                <span>You can raise requests. They must be approved by:</span>
            @endif
            <span class="text-muted">Approvers: {{ $approvers->map(fn ($a) => $name($a))->implode(', ') ?: 'none configured' }}</span>
        </div>

        <ul class="nav nav-underline border-bottom mb-3">
            @foreach ($tabs as $key => [$label, $count, $tone])
                <li class="nav-item">
                    <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('case-closure.index', array_filter(['tab' => $key, 'type' => $type, 'search' => $search])) }}">
                        {{ $label }} <span class="badge bg-{{ $tone }}-subtle text-{{ $tone }} ms-1">{{ $count }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="card">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="col-md-4">
                        <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="Case ID, customer name or phone">
                    </div>
                    <div class="col-md-3">
                        <select name="type" class="form-select">
                            <option value="">Cancel &amp; Close</option>
                            <option value="cancel" @selected($type === 'cancel')>Cancel only</option>
                            <option value="close" @selected($type === 'close')>Close only</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button class="btn btn-primary flex-grow-1"><i class="las la-filter"></i> Filter</button>
                        @if ($type || $search)<a href="{{ route('case-closure.index', ['tab' => $tab]) }}" class="btn btn-light"><i class="las la-times"></i></a>@endif
                    </div>
                </form>

                @if ($tab === 'cases')
                    {{-- Cancelled / closed cases --}}
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Case</th><th>Customer</th><th>Status</th><th>Reason</th><th>Requested By</th><th>Approved By</th><th>When</th><th class="text-center">Action</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($cases as $sr)
                                    @php($ap = $sr->approvedClosure)
                                    <tr>
                                        <td class="fw-semibold"><a href="{{ $caseUrl($sr) }}">#{{ $sr->request_id }}</a><div class="small text-muted">{{ $pretty($sr->service_type) }}</div></td>
                                        <td>{{ $name($sr->customer) }}<div class="small text-muted">{{ $sr->customer->phone ?? '' }}</div></td>
                                        <td><span class="badge bg-{{ $sr->status === 'cancelled' ? 'danger' : 'dark' }}">{{ ucfirst($sr->status) }}</span></td>
                                        @if ($ap)
                                            <td style="max-width: 260px;"><div class="fw-semibold small">{{ $ap->reason_label }}</div><div class="small text-muted">{{ \Illuminate\Support\Str::limit($ap->reason, 90) }}</div></td>
                                            <td class="small">{{ $name($ap->requester) }}</td>
                                            <td class="small">{{ $name($ap->decider) }}@if ($ap->decision_remarks)<div class="text-muted">{{ \Illuminate\Support\Str::limit($ap->decision_remarks, 60) }}</div>@endif</td>
                                            <td class="small text-nowrap">{{ $ap->decided_at?->format('d M Y, h:i A') }}</td>
                                            <td class="text-center">
                                                @if ($isApprover)
                                                    <button class="btn btn-sm btn-outline-primary action-btn" data-action="reopen" data-url="{{ route('case-closure.reopen', $ap) }}" data-case="#{{ $sr->request_id }}" data-restore="{{ $pretty($ap->previous_status) }}"><i class="las la-undo"></i> Reopen</button>
                                                @endif
                                            </td>
                                        @else
                                            <td colspan="4" class="small text-danger"><i class="las la-exclamation-triangle"></i> No authorised request on record. Status was set outside this approval process (e.g. by the app or an older screen).</td>
                                            <td></td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center text-muted py-4">No cancelled or closed cases.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $cases->links() }}</div>
                @else
                    {{-- Requests --}}
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Case</th><th>Customer</th><th>Request</th><th>Reason</th><th>Requested</th><th>Status</th><th>Decision</th><th class="text-center">Action</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($requests as $r)
                                    @php($sr = $r->serviceRequest)
                                    @php($denied = $r->status === 'pending' ? $service->denialReason($me, $r) : null)
                                    <tr class="{{ $r->status === 'pending' ? 'table-warning' : '' }}">
                                        <td class="fw-semibold"><a href="{{ $caseUrl($sr) }}">#{{ $sr->request_id ?? '—' }}</a><div class="small text-muted">{{ $pretty($sr?->service_type) }} · was {{ $pretty($r->previous_status) }}</div></td>
                                        <td>{{ $name($sr?->customer) }}<div class="small text-muted">{{ $sr?->customer?->phone }}</div></td>
                                        <td><span class="badge bg-{{ $r->type === 'cancel' ? 'danger' : 'dark' }}">{{ $r->type_label }}</span></td>
                                        <td style="max-width: 280px;"><div class="fw-semibold small">{{ $r->reason_label }}</div><div class="small text-muted" style="white-space: pre-line;">{{ $r->reason }}</div></td>
                                        <td class="small">{{ $name($r->requester) }}<div class="text-muted text-nowrap">{{ $r->created_at->format('d M Y, h:i A') }}</div></td>
                                        <td><span class="badge bg-{{ Closure::STATUS_COLORS[$r->status] ?? 'secondary' }}">{{ Closure::STATUSES[$r->status] ?? $r->status }}</span></td>
                                        <td class="small" style="max-width: 220px;">
                                            @if ($r->decided_at)
                                                {{ $name($r->decider) }} · {{ $r->decided_at->format('d M, h:i A') }}
                                                @if ($r->decision_remarks)<div class="text-muted">{{ $r->decision_remarks }}</div>@endif
                                            @endif
                                            @if ($r->status === 'reversed')
                                                <div class="text-info mt-1">Reopened by {{ $name($r->reverser) }} · {{ $r->reversed_at?->format('d M, h:i A') }}@if ($r->reversal_remarks): {{ $r->reversal_remarks }}@endif</div>
                                            @endif
                                            @if (! $r->decided_at && $r->status === 'pending')<span class="text-muted">Waiting {{ $r->created_at->diffForHumans(null, true) }}</span>@endif
                                        </td>
                                        <td class="text-center text-nowrap">
                                            @if ($r->status === 'pending')
                                                @if (! $denied)
                                                    <button class="btn btn-sm btn-success action-btn" data-action="approve" data-url="{{ route('case-closure.approve', $r) }}" data-case="#{{ $sr->request_id ?? '' }}" data-type="{{ strtolower($r->type_label) }}" data-target="{{ $r->target_status }}"><i class="las la-check"></i> Approve</button>
                                                    <button class="btn btn-sm btn-outline-danger action-btn" data-action="reject" data-url="{{ route('case-closure.reject', $r) }}" data-case="#{{ $sr->request_id ?? '' }}" data-type="{{ strtolower($r->type_label) }}"><i class="las la-times"></i> Reject</button>
                                                @else
                                                    <span class="d-inline-block" tabindex="0" title="{{ $denied }}"><button class="btn btn-sm btn-light" disabled><i class="las la-lock"></i> Approve</button></span>
                                                @endif
                                                @if ((int) $r->requested_by === (int) $me->id || $isApprover)
                                                    <form method="POST" action="{{ route('case-closure.withdraw', $r) }}" class="d-inline" onsubmit="return confirm('Withdraw this request?')">
                                                        @csrf <input type="hidden" name="tab" value="{{ $tab }}">
                                                        <button class="btn btn-sm btn-light" title="Withdraw"><i class="las la-undo"></i></button>
                                                    </form>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center text-muted py-4">No requests here.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $requests->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Raise request --}}
<div class="modal fade" id="raiseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('case-closure.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Request Cancel / Close</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Case <span class="text-danger">*</span></label>
                    <select name="service_request_id" class="form-select" required>
                        <option value="">Select a case</option>
                        @foreach ($openCases as $oc)
                            <option value="{{ $oc->id }}" data-status="{{ $oc->status }}" @selected(old('service_request_id', $prefill) == $oc->id)>
                                #{{ $oc->request_id }} · {{ $name($oc->customer) }} · {{ $pretty($oc->service_type) }} · {{ $pretty($oc->status) }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Open cases without a pending request.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Action <span class="text-danger">*</span></label>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="type" id="typeCancel" value="cancel" @checked(old('type', 'cancel') === 'cancel')>
                            <label class="form-check-label" for="typeCancel"><strong>Cancel</strong> <span class="text-muted small">(work will not be done)</span></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="type" id="typeClose" value="close" @checked(old('type') === 'close')>
                            <label class="form-check-label" for="typeClose"><strong>Close</strong> <span class="text-muted small">(end the case without completing it)</span></label>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Reason <span class="text-danger">*</span></label>
                    <select name="reason_category" id="reasonCategory" class="form-select" required data-old="{{ old('reason_category') }}"></select>
                </div>
                <div>
                    <label class="form-label">Details <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control" rows="3" minlength="10" maxlength="2000" required placeholder="Explain why, for the approver">{{ old('reason') }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Submit for Approval</button>
            </div>
        </form>
    </div>
</div>

{{-- Approve / reject / reopen --}}
<div class="modal fade" id="actionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="actionForm" class="modal-content">
            @csrf
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="modal-header">
                <h5 class="modal-title" id="actionTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="actionText" class="mb-3"></p>
                <label class="form-label">Remarks <span class="text-danger d-none" id="remarksReq">*</span></label>
                <textarea name="remarks" id="actionRemarks" class="form-control" rows="3" maxlength="2000"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn" id="actionSubmit"></button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
(() => {
    const reasons = { cancel: @json(config('case_closure.cancel_reasons')), close: @json(config('case_closure.close_reasons')) };
    const reasonSelect = document.getElementById('reasonCategory');
    const fillReasons = () => {
        const type = document.querySelector('input[name="type"]:checked').value;
        const keep = reasonSelect.value || reasonSelect.dataset.old;
        reasonSelect.innerHTML = '<option value="">Select a reason</option>' + Object.entries(reasons[type]).map(([k, v]) => `<option value="${k}" ${k === keep ? 'selected' : ''}>${v}</option>`).join('');
    };
    document.querySelectorAll('input[name="type"]').forEach((r) => r.addEventListener('change', fillReasons));
    fillReasons();

    const modal = new bootstrap.Modal(document.getElementById('actionModal'));
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const cfg = {
        approve: (d) => ({ title: `Approve ${d.type} request`, text: `Case ${d.case} will be marked <strong>${d.target}</strong>.`, btn: 'Approve', cls: 'btn-success', required: false }),
        reject: (d) => ({ title: `Reject ${d.type} request`, text: `Case ${d.case} will stay open. The requester will be notified.`, btn: 'Reject', cls: 'btn-danger', required: true }),
        reopen: (d) => ({ title: `Reopen case ${d.case}`, text: `The case will go back to <strong>${d.restore}</strong>.`, btn: 'Reopen', cls: 'btn-primary', required: true }),
    };
    document.querySelectorAll('.action-btn').forEach((btn) => btn.addEventListener('click', () => {
        const d = Object.fromEntries(Object.entries(btn.dataset).map(([k, v]) => [k, esc(v)]));
        const c = cfg[btn.dataset.action](d);
        document.getElementById('actionForm').action = btn.dataset.url;
        document.getElementById('actionTitle').textContent = c.title;
        document.getElementById('actionText').innerHTML = c.text;
        const submit = document.getElementById('actionSubmit');
        submit.textContent = c.btn;
        submit.className = `btn ${c.cls}`;
        const remarks = document.getElementById('actionRemarks');
        remarks.value = '';
        remarks.required = c.required;
        document.getElementById('remarksReq').classList.toggle('d-none', !c.required);
        modal.show();
    }));

    @if (($errors->has('reason') || $errors->has('reason_category') || $errors->has('service_request_id') || $errors->has('type')) || $prefill)
        new bootstrap.Modal(document.getElementById('raiseModal')).show();
    @endif
})();
</script>
@endsection
