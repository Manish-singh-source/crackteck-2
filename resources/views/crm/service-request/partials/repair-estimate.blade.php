{{--
    In-house repair: estimate -> customer approval -> repair completed.
    Expects: $request (ServiceRequest), $product (ServiceRequestProduct), $estimates (Collection<RepairEstimate>, newest first), $repairParts.
--}}
@php
    $estimates = $estimates ?? collect();
    $open = $estimates->first(fn ($e) => in_array($e->status, ['draft', 'sent', 'approved']) && $e->repair_status !== 'completed');
    $inQc = $estimates->first(fn ($e) => $e->status === 'approved' && $e->repair_status === 'completed' && $e->qc_status === 'pending');
    $done = $estimates->first(fn ($e) => $e->status === 'approved' && $e->repair_status === 'completed' && $e->qc_status !== 'pending');
    $workshopEngineers = \App\Models\Staff::where('staff_role', 'engineer')->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
    $released = $done || in_array($product->status, ['completed', 'diagnosis_completed']);
    $awaiting = in_array($product->status, \App\Services\RepairEstimateService::ESTIMATE_ELIGIBLE_STATUSES, true);
    $badge = ['draft' => 'secondary', 'sent' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'dark'];
    $uid = 'p' . $product->id;
@endphp

<div class="mt-3 p-3 border rounded bg-light" id="repairEstimateSection_{{ $product->id }}">
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <h6 class="fw-semibold mb-0">
            <i class="mdi mdi-wrench text-primary"></i> In-house Repair - {{ $product->name ?? 'N/A' }}
        </h6>
        <span class="badge bg-{{ $released ? 'success' : ($inQc ? 'primary' : ($open?->status === 'approved' ? 'info' : ($awaiting ? 'warning' : 'secondary'))) }}">
            @if ($released)
                Ready for return
            @elseif ($inQc)
                Testing / QC pending
            @elseif ($open?->status === 'approved')
                Repair in progress
            @elseif ($open?->status === 'sent')
                Waiting for customer approval
            @elseif ($awaiting)
                Diagnosed - estimate needed
            @else
                {{ ucwords(str_replace('_', ' ', $product->status)) }}
            @endif
        </span>
    </div>

    {{-- Step tracker --}}
    @php
        $step = $released ? 5 : ($inQc ? 4
            : ($open?->status === 'approved' ? 3 : ($open?->status === 'sent' ? 2 : 1)));
    @endphp
    <div class="d-flex gap-2 small mb-3 flex-wrap">
        @foreach ([1 => 'Diagnosed', 2 => 'Estimate sent', 3 => 'Approved / repairing', 4 => 'Testing / QC', 5 => 'Ready for return'] as $n => $label)
            <span class="badge rounded-pill {{ $step >= $n ? 'bg-primary' : 'bg-light text-muted border' }}">{{ $n }}. {{ $label }}</span>
        @endforeach
    </div>

    @include('crm.service-request.partials.device-history', ['product' => $product])

    {{-- Workshop (in-house) engineer --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
        <span class="text-muted"><i class="mdi mdi-account-wrench"></i> Repair engineer:</span>
        @if ($product->workshopEngineer)
            <strong>{{ trim($product->workshopEngineer->first_name.' '.$product->workshopEngineer->last_name) }}</strong>
            <span class="text-muted">since {{ $product->workshop_assigned_at?->format('d M Y, h:i A') }}</span>
        @else
            <span class="text-danger">Not assigned</span>
        @endif
        @if (! $released)
            @canroute('service-request.repair-assign-engineer')
                <form method="POST" action="{{ route('service-request.repair-assign-engineer', $product->id) }}" class="d-flex gap-1 ms-md-2">
                    @csrf
                    <select name="workshop_engineer_id" class="form-select form-select-sm" style="width:auto" required>
                        <option value="">Select engineer...</option>
                        @foreach ($workshopEngineers as $eng)
                            <option value="{{ $eng->id }}" @selected($product->workshop_engineer_id == $eng->id)>{{ trim($eng->first_name.' '.$eng->last_name) }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-outline-primary text-nowrap">{{ $product->workshopEngineer ? 'Reassign' : 'Assign' }}</button>
                </form>
            @endcanroute
        @endif
    </div>

    {{-- Estimate history --}}
    @foreach ($estimates as $estimate)
        <div class="border rounded bg-white p-2 mb-2">
            <div class="d-flex justify-content-between flex-wrap gap-2">
                <div>
                    <strong>{{ $estimate->estimate_number }}</strong>
                    <span class="badge bg-{{ $badge[$estimate->status] ?? 'secondary' }}">{{ \App\Models\RepairEstimate::STATUS_LABELS[$estimate->status][0] ?? $estimate->status }}</span>
                    @if ($estimate->status === 'approved')
                        <span class="badge bg-{{ $estimate->repair_status === 'completed' ? 'success' : 'info' }}">Repair: {{ ucwords(str_replace('_', ' ', $estimate->repair_status)) }}</span>
                    @endif
                    <div class="small text-muted">
                        Created {{ $estimate->created_at->format('d M Y, h:i A') }} by {{ $estimate->creator?->first_name ?? 'staff' }}
                        @if ($estimate->sent_at) · Sent {{ $estimate->sent_at->format('d M Y, h:i A') }} @endif
                        @if ($estimate->valid_until) · Valid until {{ $estimate->valid_until->format('d M Y') }} @endif
                    </div>
                </div>
                <div class="text-end">
                    <div class="fs-5 fw-semibold">₹{{ number_format($estimate->grand_total, 2) }}</div>
                    <a href="{{ route('service-request.repair-estimate-print', $estimate->id) }}" target="_blank" class="small">Print / PDF</a>
                </div>
            </div>

            <table class="table table-sm mb-1 mt-2">
                <thead class="table-light">
                    <tr><th>Type</th><th>Description</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr>
                </thead>
                <tbody>
                    @foreach ($estimate->items ?? [] as $line)
                        <tr>
                            <td><span class="badge bg-{{ $line['type'] === 'part' ? 'primary' : 'secondary' }}">{{ ucfirst($line['type']) }}</span></td>
                            <td>{{ $line['description'] }}</td>
                            <td class="text-end">{{ $line['quantity'] }}</td>
                            <td class="text-end">₹{{ number_format($line['unit_price'], 2) }}</td>
                            <td class="text-end">₹{{ number_format($line['amount'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="small">
                    <tr><td colspan="4" class="text-end">Parts</td><td class="text-end">₹{{ number_format($estimate->parts_total, 2) }}</td></tr>
                    <tr><td colspan="4" class="text-end">Labour</td><td class="text-end">₹{{ number_format($estimate->labour_total, 2) }}</td></tr>
                    <tr><td colspan="4" class="text-end">Tax ({{ rtrim(rtrim(number_format($estimate->tax_percent, 2), '0'), '.') }}%)</td><td class="text-end">₹{{ number_format($estimate->tax_amount, 2) }}</td></tr>
                </tfoot>
            </table>

            @if ($estimate->notes)
                <div class="small"><strong>Notes:</strong> {{ $estimate->notes }}</div>
            @endif
            @if ($estimate->responded_at)
                <div class="small mt-1">
                    <strong>Customer {{ $estimate->status }}</strong> on {{ $estimate->responded_at->format('d M Y, h:i A') }}
                    {{ $estimate->responded_via === 'customer_app' ? 'in the customer app' : 'recorded by ' . ($estimate->respondedBy?->first_name ?? 'staff') }}
                    @if ($estimate->response_note) - "{{ $estimate->response_note }}" @endif
                </div>
            @endif
            @if ($estimate->repair_completed_at)
                <div class="small mt-1 text-success">
                    <strong>Repair completed</strong> {{ $estimate->repair_completed_at->format('d M Y, h:i A') }} by {{ $estimate->completedBy?->first_name ?? 'staff' }}
                    @if ($estimate->parts_deducted_at) · parts deducted from stock @endif
                    <div class="text-body">{{ $estimate->repair_notes }}</div>
                </div>
            @endif
            @if ($estimate->qc_status)
                <div class="small mt-1 {{ $estimate->qc_status === 'passed' ? 'text-success' : ($estimate->qc_status === 'failed' ? 'text-danger' : 'text-primary') }}">
                    <strong>QC: {{ ucfirst($estimate->qc_status) }}</strong>
                    @if ($estimate->qc_at) {{ $estimate->qc_at->format('d M Y, h:i A') }} by {{ $estimate->qcBy?->first_name ?? 'staff' }} @endif
                    @if ($estimate->qc_failed_count) · QC failures: {{ $estimate->qc_failed_count }} @endif
                    @foreach (array_reverse($estimate->qcAttempts()) as $check)
                        <div class="text-body text-break">
                            <span class="fw-semibold {{ $check['result'] === 'failed' ? 'text-danger' : 'text-success' }}">{{ ucfirst($check['result']) }}</span>
                            <span class="text-muted">{{ \Carbon\Carbon::parse($check['at'])->format('d M Y, h:i A') }}:</span> {{ $check['notes'] }}
                            @if ($check['result'] === 'failed' && ! empty($check['repair_notes']))<span class="text-muted">(repair done before this check: {{ $check['repair_notes'] }})</span>@endif
                        </div>
                    @endforeach
                    @if ($estimate->qc_checklist)
                        <div>@foreach ($estimate->qc_checklist as $key => $ok)<span class="badge {{ $ok ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} me-1">{{ $ok ? '✔' : '✘' }} {{ \App\Models\RepairEstimate::QC_CHECKS[$key] ?? $key }}</span>@endforeach</div>
                    @endif
                </div>
            @endif

            {{-- Actions for this estimate --}}
            <div class="d-flex gap-2 flex-wrap mt-2">
                @if ($estimate->status === 'draft')
                    @canroute('service-request.repair-estimate-send')
                        <form method="POST" action="{{ route('service-request.repair-estimate-send', $estimate->id) }}">@csrf
                            <button class="btn btn-sm btn-primary"><i class="mdi mdi-send"></i> Send to customer</button>
                        </form>
                    @endcanroute
                @endif

                @if ($estimate->status === 'sent')
                    @canroute('service-request.repair-estimate-approval')
                        <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="collapse" data-bs-target="#decision_{{ $estimate->id }}">
                            <i class="mdi mdi-phone-check"></i> Record customer decision
                        </button>
                    @endcanroute
                @endif

                @if (in_array($estimate->status, ['draft', 'sent', 'rejected']))
                    @canroute('service-request.repair-estimate-cancel')
                        <form method="POST" action="{{ route('service-request.repair-estimate-cancel', $estimate->id) }}"
                            onsubmit="return confirm('Cancel estimate {{ $estimate->estimate_number }}?')">@csrf
                            <button class="btn btn-sm btn-outline-danger"><i class="mdi mdi-close"></i> Cancel estimate</button>
                        </form>
                    @endcanroute
                @endif

                @if ($estimate->status === 'approved' && $estimate->repair_status !== 'completed')
                    @canroute('service-request.repair-estimate-complete')
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#complete_{{ $estimate->id }}">
                            <i class="mdi mdi-check-decagram"></i> Mark repair completed
                        </button>
                    @endcanroute
                @endif
            </div>

            @if ($estimate->status === 'sent')
                <div class="collapse mt-2" id="decision_{{ $estimate->id }}">
                    <form method="POST" action="{{ route('service-request.repair-estimate-approval', $estimate->id) }}" class="border rounded p-2 bg-success-subtle">
                        @csrf
                        <div class="small text-muted mb-2">Use this when the customer replies by phone, e-mail or in person. Customers can also approve or reject in the app.</div>
                        <div class="row g-2">
                            <div class="col-md-3">
                                <select name="decision" class="form-select form-select-sm" required>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <input name="response_note" class="form-control form-control-sm" required maxlength="1000" placeholder="How / who confirmed (e.g. approved on call with customer)">
                            </div>
                            <div class="col-md-3"><button class="btn btn-sm btn-success w-100">Save decision</button></div>
                        </div>
                    </form>
                </div>
            @endif

            @if ($estimate->repair_status === 'completed' && $estimate->qc_status === 'pending')
                @canroute('service-request.repair-estimate-qc')
                    <form method="POST" action="{{ route('service-request.repair-estimate-qc', $estimate->id) }}" class="border rounded p-2 mt-2 bg-primary-subtle qc-form">
                        @csrf
                        <div class="fw-semibold small mb-1"><i class="mdi mdi-clipboard-check-outline"></i> Testing / quality check</div>
                        <div class="row">
                            @foreach (\App\Models\RepairEstimate::QC_CHECKS as $key => $label)
                                <div class="col-md-6"><div class="form-check small">
                                    <input class="form-check-input" type="checkbox" name="checks[]" value="{{ $key }}" id="qc_{{ $estimate->id }}_{{ $key }}">
                                    <label class="form-check-label" for="qc_{{ $estimate->id }}_{{ $key }}">{{ $label }}</label>
                                </div></div>
                            @endforeach
                        </div>
                        <textarea name="qc_notes" class="form-control form-control-sm my-2" rows="2" required maxlength="2000" placeholder="Tests done and results (e.g. 2h stress test, max temp 72°C)"></textarea>
                        <div class="d-flex gap-2">
                            <button name="result" value="passed" class="btn btn-sm btn-success"><i class="mdi mdi-check"></i> QC passed - release for return</button>
                            <button name="result" value="failed" class="btn btn-sm btn-outline-danger" formnovalidate onclick="return this.form.qc_notes.value.trim() ? true : (alert('Describe what failed.'), false)"><i class="mdi mdi-close"></i> QC failed - send back for rework</button>
                        </div>
                    </form>
                @endcanroute
            @endif

            @if ($estimate->status === 'approved' && $estimate->repair_status !== 'completed')
                <div class="collapse mt-2" id="complete_{{ $estimate->id }}">
                    <form method="POST" action="{{ route('service-request.repair-estimate-complete', $estimate->id) }}" class="border rounded p-2 bg-success-subtle">
                        @csrf
                        <label class="form-label small fw-semibold">Work performed</label>
                        <textarea name="repair_notes" class="form-control form-control-sm mb-2" rows="2" required maxlength="5000" placeholder="What was repaired / replaced, test results..."></textarea>
                        @if (count($estimate->partLines()))
                            <div class="small text-muted mb-2">
                                Parts to be deducted from stock:
                                @foreach ($estimate->partLines() as $line)
                                    @php $stockPart = $repairParts->firstWhere('id', $line['product_id']); @endphp
                                    <span class="badge bg-light text-dark border">{{ $line['description'] }} × {{ $line['quantity'] }}
                                        (in stock: {{ $stockPart?->stock_quantity ?? '?' }})</span>
                                @endforeach
                            </div>
                        @endif
                        <button class="btn btn-sm btn-success">Repair done - send to testing / QC</button>
                    </form>
                </div>
            @endif
        </div>
    @endforeach

    {{-- New estimate / release without repair --}}
    @if ($awaiting && !$open)
        @canroute('service-request.repair-estimate-store')
            <form method="POST" action="{{ route('service-request.repair-estimate-store') }}" class="border rounded bg-white p-2 mt-2 repair-estimate-form" id="estimateForm_{{ $uid }}">
                @csrf
                <input type="hidden" name="service_request_product_id" value="{{ $product->id }}">
                <h6 class="fw-semibold">{{ $estimates->isEmpty() ? 'Prepare repair estimate' : 'Prepare revised estimate' }}</h6>

                <table class="table table-sm align-middle mb-2">
                    <thead class="table-light">
                        <tr><th style="width:110px">Type</th><th>Part / description</th><th style="width:80px">Qty</th><th style="width:120px">Rate (₹)</th><th style="width:110px" class="text-end">Amount</th><th style="width:40px"></th></tr>
                    </thead>
                    <tbody class="estimate-lines"></tbody>
                </table>
                <div class="d-flex gap-2 mb-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="repairEstimateAddLine('{{ $uid }}', 'part')"><i class="mdi mdi-plus"></i> Part</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="repairEstimateAddLine('{{ $uid }}', 'labour')"><i class="mdi mdi-plus"></i> Labour</button>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small mb-0">Tax %</label>
                        <input type="number" step="0.01" min="0" max="100" name="tax_percent" value="18" class="form-control form-control-sm estimate-tax" oninput="repairEstimateTotal('{{ $uid }}')">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-0">Valid until</label>
                        <input type="date" name="valid_until" value="{{ now()->addDays(7)->toDateString() }}" min="{{ now()->toDateString() }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small mb-0">Notes for the customer</label>
                        <input name="notes" maxlength="2000" class="form-control form-control-sm" placeholder="Fault found, turnaround time, warranty on parts...">
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
                    <div class="fw-semibold">Total incl. tax: ₹<span class="estimate-total">0.00</span></div>
                    <div class="d-flex gap-2">
                        <button name="send_now" value="0" class="btn btn-sm btn-outline-primary">Save draft</button>
                        <button name="send_now" value="1" class="btn btn-sm btn-primary"><i class="mdi mdi-send"></i> Save &amp; send to customer</button>
                    </div>
                </div>
            </form>
        @endcanroute

        @canroute('service-request.repair-release')
            <details class="mt-2">
                <summary class="small text-muted">No repair needed / customer declined - release device for return</summary>
                <form method="POST" action="{{ route('service-request.repair-release', $product->id) }}" class="mt-2 d-flex gap-2"
                    onsubmit="return confirm('Release this device for return without repair?')">
                    @csrf
                    <input name="reason" class="form-control form-control-sm" required maxlength="2000" placeholder="Reason (e.g. no fault found / customer declined estimate)">
                    <button class="btn btn-sm btn-outline-dark text-nowrap">Release for return</button>
                </form>
            </details>
        @endcanroute
    @endif
</div>

@once
    @php
        $repairPartOptions = $repairParts->map(fn ($p) => [
            'id' => $p->id,
            'label' => $p->product_name . ($p->sku ? " ({$p->sku})" : '') . ' - stock ' . (int) $p->stock_quantity,
            'price' => (float) ($p->selling_price ?: $p->final_price ?: 0),
        ])->values();
    @endphp
    <script>
        window.repairPartOptions = @json($repairPartOptions);
        window.repairLineIndex = 0;

        function repairEstimateAddLine(uid, type) {
            const form = document.getElementById('estimateForm_' + uid);
            const i = window.repairLineIndex++;
            const tr = document.createElement('tr');
            const partSelect = '<select name="items[' + i + '][product_id]" class="form-select form-select-sm" required onchange="repairEstimatePickPart(this, \'' + uid + '\')">' +
                '<option value="">Select part...</option>' +
                window.repairPartOptions.map(p => '<option value="' + p.id + '" data-price="' + p.price + '">' + p.label.replace(/</g, '&lt;') + '</option>').join('') +
                '</select>';
            tr.innerHTML =
                '<td><input type="hidden" name="items[' + i + '][type]" value="' + type + '"><span class="badge bg-' + (type === 'part' ? 'primary' : 'secondary') + '">' + (type === 'part' ? 'Part' : 'Labour') + '</span></td>' +
                '<td>' + (type === 'part' ? partSelect : '<input name="items[' + i + '][description]" class="form-control form-control-sm" required maxlength="255" placeholder="e.g. Motherboard repair labour">') + '</td>' +
                '<td><input type="number" min="1" value="1" name="items[' + i + '][quantity]" class="form-control form-control-sm line-qty" required oninput="repairEstimateTotal(\'' + uid + '\')"></td>' +
                '<td><input type="number" min="0" step="0.01" value="0" name="items[' + i + '][unit_price]" class="form-control form-control-sm line-rate" required oninput="repairEstimateTotal(\'' + uid + '\')"></td>' +
                '<td class="text-end line-amount">0.00</td>' +
                '<td><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest(\'tr\').remove(); repairEstimateTotal(\'' + uid + '\')"><i class="mdi mdi-delete"></i></button></td>';
            form.querySelector('.estimate-lines').appendChild(tr);
        }

        function repairEstimatePickPart(select, uid) {
            const price = select.selectedOptions[0]?.dataset.price;
            if (price !== undefined) select.closest('tr').querySelector('.line-rate').value = price;
            repairEstimateTotal(uid);
        }

        function repairEstimateTotal(uid) {
            const form = document.getElementById('estimateForm_' + uid);
            let subtotal = 0;
            form.querySelectorAll('.estimate-lines tr').forEach(tr => {
                const amount = (parseFloat(tr.querySelector('.line-qty').value) || 0) * (parseFloat(tr.querySelector('.line-rate').value) || 0);
                tr.querySelector('.line-amount').textContent = amount.toFixed(2);
                subtotal += amount;
            });
            const tax = parseFloat(form.querySelector('.estimate-tax').value) || 0;
            form.querySelector('.estimate-total').textContent = (subtotal * (1 + tax / 100)).toFixed(2);
        }

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.repair-estimate-form').forEach(form => {
                const uid = form.id.replace('estimateForm_', '');
                repairEstimateAddLine(uid, 'part');
                repairEstimateAddLine(uid, 'labour');
            });
        });
    </script>
@endonce
