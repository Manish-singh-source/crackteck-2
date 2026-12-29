{{--
    Spare part: quotation to customer -> customer approval -> payment -> warehouse issuance (serials + stock).
    Expects $stockRequests (ServiceRequestProductRequestPart).
--}}
@php
    $part = $stockRequests;
    $catalog = $part->product;
    $qty = max(1, (int) $part->requested_quantity);
    $quotable = in_array($part->status, \App\Services\SparePartWorkflowService::QUOTABLE, true) && ! $part->customer_approved_at && ! $part->customer_rejected_at;
    $serialTracked = $catalog?->isSerialized() ?? false;
    $handover = \App\Models\EngineerHandover::where('request_part_id', $part->id)->whereIn('status', \App\Models\EngineerHandover::OPEN)->latest('id')->first();
    $availableSerials = $serialTracked ? \App\Models\ProductSerial::where('product_id', $catalog->id)->where('status', 'active')->limit(8)->get(['auto_generated_serial', 'manual_serial']) : collect();
    $steps = [
        'Quotation sent' => (bool) $part->quote_sent_at,
        'Customer approved' => (bool) $part->customer_approved_at,
        'Payment' => in_array($part->payment_status, ['paid', 'not_required']),
        'Issued from warehouse' => (bool) $part->issued_at || ! $part->needsIssuance(),
        'OTP handover' => (bool) $part->delivered_at,
        'Used on case' => (bool) $part->used_at,
    ];
@endphp
<div class="card mt-3" id="partWorkflow">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0"><i class="mdi mdi-file-document-check-outline"></i> Customer Quotation &amp; Issuance</h5>
    </div>
    <div class="card-body">
        @if ($errors->hasAny(['quote', 'decision', 'payment', 'issue', 'serials']))
            <div class="alert alert-danger py-2 small">{{ $errors->first('quote') ?: $errors->first('decision') ?: $errors->first('payment') ?: $errors->first('issue') ?: $errors->first('serials') }}</div>
        @endif

        <ol class="list-unstyled small mb-3">
            @foreach ($steps as $label => $ok)
                <li class="{{ $ok ? 'text-success' : 'text-muted' }}"><i class="mdi {{ $ok ? 'mdi-check-circle' : 'mdi-circle-outline' }}"></i> {{ $label }}</li>
            @endforeach
        </ol>

        {{-- 1. Quotation --}}
        <h6 class="fw-semibold small text-uppercase text-muted">1. Quotation to customer</h6>
        @if ($part->quote_sent_at)
            <div class="small mb-2">
                {{ $catalog->product_name ?? 'Part' }} × {{ $qty }}
                @if ((float) $part->quoted_amount > 0)
                    @ ₹{{ number_format($part->unit_price, 2) }} + {{ rtrim(rtrim(number_format($part->tax_percent, 2), '0'), '.') }}% tax = <strong>₹{{ number_format($part->quoted_amount, 2) }}</strong>
                @else
                    · <strong>No charge</strong> (covered)
                @endif
                <div class="text-muted">Sent {{ $part->quote_sent_at->format('d M Y, h:i A') }}@if ($part->quote_note) · {{ $part->quote_note }}@endif</div>
            </div>
        @endif
        @if ($quotable)
            @canroute('spare-parts.quote')
                <form method="POST" action="{{ route('spare-parts.quote', $part->id) }}" class="border rounded p-2 mb-3 small">
                    @csrf
                    <div class="d-flex gap-3 mb-2">
                        <label><input type="radio" name="chargeable" value="1" checked onchange="this.form.querySelector('.price-fields').classList.remove('d-none')"> Chargeable</label>
                        <label><input type="radio" name="chargeable" value="0" onchange="this.form.querySelector('.price-fields').classList.add('d-none')"> Covered (AMC / warranty)</label>
                    </div>
                    <div class="row g-2 price-fields">
                        <div class="col-6"><label class="form-label mb-0">Unit price (₹)</label><input type="number" step="0.01" min="0" name="unit_price" class="form-control form-control-sm" value="{{ old('unit_price', $part->unit_price ?? ($catalog->final_price ?: $catalog->selling_price ?? 0)) }}"></div>
                        <div class="col-6"><label class="form-label mb-0">Tax %</label><input type="number" step="0.01" min="0" max="100" name="tax_percent" class="form-control form-control-sm" value="{{ old('tax_percent', $part->tax_percent ?? 18) }}"></div>
                    </div>
                    <input name="quote_note" class="form-control form-control-sm mt-2" maxlength="1000" placeholder="Note for the customer (optional)">
                    <button class="btn btn-sm btn-primary w-100 mt-2"><i class="mdi mdi-send"></i> {{ $part->quote_sent_at ? 'Re-send quotation' : 'Send quotation to customer' }}</button>
                </form>
            @endcanroute
        @elseif ($part->status === 'pending')
            <div class="small text-muted mb-3">Approve the request in the warehouse first. Then the quotation can be sent.</div>
        @elseif (! $part->quote_sent_at)
            <div class="small text-muted mb-3">No quotation was sent.</div>
        @endif

        {{-- 2. Customer approval --}}
        <h6 class="fw-semibold small text-uppercase text-muted">2. Customer approval</h6>
        @if ($part->customer_approved_at || $part->customer_rejected_at)
            <div class="small mb-3 {{ $part->customer_approved_at ? 'text-success' : 'text-danger' }}">
                <strong>{{ $part->customer_approved_at ? 'Approved' : 'Rejected' }}</strong>
                {{ ($part->customer_approved_at ?? $part->customer_rejected_at)?->format('d M Y, h:i A') }}
                · {{ match ($part->customer_decision_via) { 'staff' => 'recorded by staff', 'customer_web' => 'on the website', default => 'in the customer app' } }}
                @if ($part->customer_decision_note)<div class="text-body">{{ $part->customer_decision_note }}</div>@endif
            </div>
        @elseif ($part->quote_sent_at && $quotable)
            <div class="small text-muted mb-1">Waiting for the customer to approve in the app, or record their answer:</div>
            @canroute('spare-parts.customer-decision')
                <form method="POST" action="{{ route('spare-parts.customer-decision', $part->id) }}" class="d-flex flex-wrap gap-1 mb-3">
                    @csrf
                    <select name="decision" class="form-select form-select-sm" style="width:auto"><option value="approved">Approved</option><option value="rejected">Rejected</option></select>
                    <input name="decision_note" class="form-control form-control-sm" style="flex:1 1 140px" required maxlength="1000" placeholder="e.g. approved on call">
                    <button class="btn btn-sm btn-outline-success">Save</button>
                </form>
            @endcanroute
        @else
            <div class="small text-muted mb-3">{{ $part->quote_sent_at ? 'Waiting for the warehouse approval.' : 'Send the quotation first.' }}</div>
        @endif

        {{-- 3. Payment --}}
        <h6 class="fw-semibold small text-uppercase text-muted">3. Payment</h6>
        @if ($part->payment_status === 'paid')
            <div class="small text-success mb-3"><strong>Paid ₹{{ number_format($part->paid_amount, 2) }}</strong> by {{ \App\Models\ServiceRequestProductRequestPart::PAYMENT_MODES[$part->payment_mode] ?? $part->payment_mode }}@if ($part->payment_reference) · ref {{ $part->payment_reference }}@endif · {{ $part->paid_at?->format('d M Y, h:i A') }} ({{ $part->paymentConfirmedBy?->first_name ?? 'staff' }})</div>
        @elseif ($part->payment_status === 'not_required')
            <div class="small text-muted mb-3">Not required (covered).</div>
        @elseif ($part->payment_status === 'pending' && $part->customer_approved_at)
            @canroute('spare-parts.payment')
                <form method="POST" action="{{ route('spare-parts.payment', $part->id) }}" class="row g-1 mb-3 small">
                    @csrf
                    <div class="col-6"><select name="payment_mode" class="form-select form-select-sm">@foreach (\App\Models\ServiceRequestProductRequestPart::PAYMENT_MODES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-6"><input type="number" step="0.01" min="0" name="paid_amount" class="form-control form-control-sm" value="{{ $part->quoted_amount }}" required></div>
                    <div class="col-12"><input name="payment_reference" class="form-control form-control-sm" maxlength="100" placeholder="Transaction / receipt ref (optional)"></div>
                    <div class="col-12"><button class="btn btn-sm btn-success w-100"><i class="mdi mdi-cash-check"></i> Confirm payment received</button></div>
                </form>
            @endcanroute
        @elseif ($part->payment_status === 'pending')
            <div class="small text-muted mb-3">₹{{ number_format($part->quoted_amount, 2) }} due after the customer approves.</div>
        @else
            <div class="small text-muted mb-3">Set by the quotation.</div>
        @endif

        {{-- 4. Issue from warehouse --}}
        <h6 class="fw-semibold small text-uppercase text-muted">4. Issue from warehouse</h6>
        @if (! $part->needsIssuance())
            <div class="small text-muted">Engineer already holds this part (stock in hand); no issuance needed.</div>
        @elseif ($part->issued_at)
            <div class="small text-success">
                <strong>Issued</strong> {{ $part->issued_at->format('d M Y, h:i A') }} by {{ $part->issuedBy?->first_name ?? 'staff' }} · stock deducted
                @if ($part->issued_serials)<div class="text-body">Serials: @foreach ($part->issued_serials as $s)<span class="badge bg-light text-dark border">{{ $s['serial'] }}</span> @endforeach</div>@endif
            </div>
        @elseif ($handover)
            <div class="small"><strong>{{ $handover->handover_number }}</strong>: {{ \App\Models\EngineerHandover::STATUSES[$handover->status][0] }}. Stock goes down when the warehouse confirms the handover.
                @canroute('engineer-stock.handover')<a href="{{ route('engineer-stock.handover', $handover->id) }}">Open handover</a>@endcanroute</div>
        @elseif ($part->customer_approved_at && $part->payment_status !== 'pending' && ! in_array($part->status, ['customer_rejected', 'picked', 'delivered', 'used']))
            @canroute('spare-parts.issue')
                <form method="POST" action="{{ route('spare-parts.issue', $part->id) }}" class="small">
                    @csrf
                    <div class="mb-1">In stock: <strong>{{ (int) ($catalog->stock_quantity ?? 0) }}</strong> · issuing {{ $qty }}</div>
                    @php $whStock = $catalog ? \App\Models\WarehouseStock::with('warehouse.branch')->where('product_id', $catalog->id)->get() : collect(); @endphp
                    <label class="form-label mb-0">Issue from warehouse / branch</label>
                    <select name="warehouse_id" class="form-select form-select-sm mb-1">
                        <option value="">Where the serials are (automatic)</option>
                        @foreach ($whStock as $ws)
                            <option value="{{ $ws->warehouse_id }}" @selected(old('warehouse_id') == $ws->warehouse_id) @disabled($ws->quantity < $qty)>{{ $ws->warehouse?->name }}{{ $ws->warehouse?->branch ? ' · '.$ws->warehouse->branch->name : '' }} ({{ $ws->quantity }} in stock)</option>
                        @endforeach
                    </select>
                    @if ($serialTracked)
                        <label class="form-label mb-0">Scan / enter {{ $qty }} serial number(s) <span class="text-danger">*</span></label>
                        <textarea name="serials" class="form-control form-control-sm" rows="2" required placeholder="One per line or comma separated">{{ old('serials') }}</textarea>
                        @if ($availableSerials->isNotEmpty())<div class="text-muted mt-1">Available e.g.: {{ $availableSerials->map(fn ($s) => $s->final_serial)->implode(', ') }}</div>@endif
                    @else
                        <div class="text-muted">This part is not tracked by serial number.</div>
                    @endif
                    <button class="btn btn-sm btn-dark w-100 mt-2"><i class="mdi mdi-barcode-scan"></i> Verify serials and send handover OTP</button>
                </form>
            @endcanroute
        @else
            <div class="small text-muted">Available once the customer has approved{{ $part->payment_status === 'pending' ? ' and payment is confirmed' : '' }}.</div>
        @endif

        @if ($part->delivered_at || $part->used_at)
            <hr class="my-2">
            <div class="small">
                @if ($part->delivered_at)<div><i class="mdi mdi-lock-check text-success"></i> Handed over with OTP {{ $part->delivered_at }}</div>@endif
                @if ($part->used_at)<div><i class="mdi mdi-wrench-check text-success"></i> Used {{ $part->used_quantity }} on case #{{ $part->serviceRequest?->request_id }} · {{ $part->used_at }}</div>@endif
            </div>
        @endif
    </div>
</div>
