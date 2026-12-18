@extends('warehouse/layouts/master')

@section('content')
    @php
        $openClaim = $warranty->claims->first(fn ($c) => in_array($c->status, ['received', 'in_repair']));
    @endphp
    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">
                        Warranty {{ $warranty->warranty_number }}
                        <span class="badge {{ $warranty->status_badge }} fs-13 align-middle ms-1">{{ $warranty->status_label }}</span>
                    </h4>
                </div>
                <a href="{{ route('warranty-master.index') }}" class="btn btn-light"><i class="fas fa-arrow-left me-1"></i> Back</a>
            </div>

            @include('warehouse.warranty-master._alerts')

            <div class="row">
                {{-- LEFT: unit + warranty details --}}
                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Unit & Warranty</h5></div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-5">Product</dt>
                                <dd class="col-7">{{ $warranty->product->product_name ?? '-' }} <span class="text-muted">({{ $warranty->product->sku ?? '' }})</span></dd>

                                <dt class="col-5">Current Serial</dt>
                                <dd class="col-7 fw-semibold">{{ $warranty->serial_number ?? 'Not set' }}</dd>

                                <dt class="col-5">Original Serial</dt>
                                <dd class="col-7">{{ $warranty->original_serial_number ?? '-' }}</dd>

                                <dt class="col-5">Duration</dt>
                                <dd class="col-7">{{ $warranty->warranty_months }} months</dd>

                                <dt class="col-5">Valid From</dt>
                                <dd class="col-7">{{ $warranty->start_date->format('d M Y') }}</dd>

                                <dt class="col-5">Valid Until</dt>
                                <dd class="col-7">
                                    {{ $warranty->end_date->format('d M Y') }}
                                    @if ($warranty->status === 'active')
                                        <span class="text-muted">({{ $warranty->days_left }} days left)</span>
                                    @endif
                                </dd>

                                <dt class="col-5">Repairs</dt>
                                <dd class="col-7">{{ $warranty->repair_count }}</dd>

                                <dt class="col-5">Source</dt>
                                <dd class="col-7">
                                    @if ($warranty->order)
                                        Order {{ $warranty->order->order_number }}
                                        <span class="text-muted">({{ $warranty->source === 'order' ? 'auto-created on delivery' : 'registered manually' }})</span>
                                    @else
                                        Registered manually (old entry)
                                    @endif
                                </dd>

                                <dt class="col-5">Customer</dt>
                                <dd class="col-7">{{ $warranty->customer_name ?? '-' }}<br><span class="text-muted">{{ $warranty->customer_phone }}</span></dd>

                                @if ($warranty->notes)
                                    <dt class="col-5">Notes</dt>
                                    <dd class="col-7">{{ $warranty->notes }}</dd>
                                @endif
                            </dl>
                            @if ($warranty->repair_count > 0)
                                <p class="fs-12 text-muted mt-3 mb-0">After a repair the unit gets a new serial number. The warranty keeps its original end date.</p>
                            @endif
                        </div>
                    </div>

                    @if ($warranty->serial_number)
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">Serial Barcode</h5>
                                @if ($barcode)
                                    <div class="d-flex gap-2">
                                        <a href="data:image/png;base64,{{ $barcode }}" download="barcode-{{ $warranty->serial_number }}.png"
                                            class="btn btn-sm btn-light"><i class="fas fa-download me-1"></i> PNG</a>
                                        <a href="{{ route('warranty-master.barcode', $warranty->id) }}" target="_blank"
                                            class="btn btn-sm btn-primary"><i class="fas fa-print me-1"></i> Print Label</a>
                                    </div>
                                @endif
                            </div>
                            <div class="card-body text-center">
                                @if ($barcode)
                                    <img src="data:image/png;base64,{{ $barcode }}" alt="Barcode for {{ $warranty->serial_number }}"
                                        class="img-fluid" style="max-height: 80px;">
                                    <div class="fw-semibold mt-2 font-monospace">{{ $warranty->serial_number }}</div>
                                    @if ($warranty->repair_count > 0)
                                        <p class="fs-12 text-warning mt-2 mb-0">
                                            <i class="fas fa-exclamation-triangle me-1"></i>
                                            The serial changed after repair. Replace the old label
                                            ({{ $warranty->original_serial_number }}) on the unit with this one.
                                        </p>
                                    @endif
                                @else
                                    <p class="text-danger mb-0 fs-13">This serial contains characters that cannot be shown as a barcode.</p>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if (! $warranty->serial_number)
                        <div class="card border-warning">
                            <div class="card-header"><h5 class="card-title mb-0">Add Serial Number</h5></div>
                            <div class="card-body">
                                <p class="fs-13 text-muted">This warranty was created from a website order without a serial. Enter the serial printed on the delivered unit.</p>
                                <form method="post" action="{{ route('warranty-master.serial', $warranty->id) }}" class="d-flex gap-2">
                                    @csrf
                                    <input type="text" name="serial_number" class="form-control" placeholder="Serial number" required>
                                    <button class="btn btn-warning">Save</button>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- RIGHT: service center flow --}}
                <div class="col-lg-7">
                    @if ($openClaim)
                        {{-- Step 2/3: unit is at the service center --}}
                        <div class="card border-primary">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">Open Claim: {{ $openClaim->claim_number }}</h5>
                                <span class="badge {{ $openClaim->status_badge }}">{{ $openClaim->status_label }}</span>
                            </div>
                            <div class="card-body">
                                <p class="mb-1"><strong>Received:</strong> {{ $openClaim->received_date->format('d M Y') }}</p>
                                <p class="mb-1"><strong>Issue:</strong> {{ $openClaim->issue_description }}</p>
                                @php
                                    $expectedReturn = $openClaim->effective_expected_return_date;
                                    $remainingDays = $openClaim->remaining_days;
                                @endphp
                                <p class="mb-3">
                                    <strong>Estimated Return Time:</strong>
                                    @if ($openClaim->estimated_days || $expectedReturn)
                                        @if ($openClaim->estimated_days)
                                            {{ $openClaim->estimated_days }} {{ $openClaim->estimated_days === 1 ? 'day' : 'days' }}
                                        @endif
                                        @if ($expectedReturn)
                                            <span class="text-muted">(Expected: {{ $expectedReturn->format('d M Y') }})</span>
                                        @endif
                                        @if ($remainingDays !== null)
                                            @if ($remainingDays > 0)
                                                <span class="badge bg-info-subtle text-info ms-1">{{ $remainingDays }} {{ $remainingDays === 1 ? 'day' : 'days' }} left</span>
                                            @elseif ($remainingDays === 0)
                                                <span class="badge bg-warning-subtle text-warning ms-1">Expected today</span>
                                            @else
                                                <span class="badge bg-danger-subtle text-danger ms-1">{{ abs($remainingDays) }} {{ abs($remainingDays) === 1 ? 'day' : 'days' }} overdue</span>
                                            @endif
                                        @endif
                                    @else
                                        <span class="text-muted">Not set</span>
                                    @endif
                                </p>

                                @php
                                    $sent = $openClaim->status === 'in_repair' && $openClaim->service_center_name;
                                @endphp

                                {{-- Where the unit is being repaired --}}
                                @if ($sent)
                                    <div class="border rounded p-3 mb-3 bg-light">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fs-12 text-muted text-uppercase fw-semibold mb-1">
                                                    <i class="fas fa-tools me-1"></i> Sent for repair to
                                                </div>
                                                <div class="fw-semibold">{{ $openClaim->service_center_name }}</div>
                                                @if ($openClaim->service_center_phone)
                                                    <div class="fs-13"><i class="fas fa-phone-alt me-1 text-muted"></i>{{ $openClaim->service_center_phone }}</div>
                                                @endif
                                                @if ($openClaim->service_center_address)
                                                    <div class="fs-13 text-muted">{{ $openClaim->service_center_address }}</div>
                                                @endif
                                                <div class="fs-12 text-muted mt-1">
                                                    Sent on {{ $openClaim->sent_for_repair_date?->format('d M Y') ?? '-' }}
                                                    @if ($openClaim->estimated_days)
                                                        &bull; Est. time: {{ $openClaim->estimated_days }} {{ $openClaim->estimated_days === 1 ? 'day' : 'days' }}
                                                    @endif
                                                    @if ($expectedReturn)
                                                        &bull; Expected return: {{ $expectedReturn->format('d M Y') }}
                                                    @endif
                                                </div>
                                            </div>
                                            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse"
                                                data-bs-target="#service_center_form">Change</button>
                                        </div>
                                    </div>
                                @endif

                                @if ($openClaim->status === 'received' || $openClaim->status === 'in_repair')
                                    <div class="{{ $sent && ! $errors->hasAny(['service_center_name', 'service_center_phone', 'service_center_address', 'sent_for_repair_date', 'estimated_days', 'expected_return_date']) ? 'collapse' : '' }} mb-3"
                                        id="service_center_form">
                                        <h6 class="fw-semibold">{{ $sent ? 'Change Service Center' : 'Send for Repair' }}</h6>
                                        @unless ($sent)
                                            <p class="fs-12 text-muted mb-2">Enter the service center the unit is sent to. This starts the repair.</p>
                                        @endunless
                                        <form method="post" action="{{ route('warranty-master.claims.service-center', $openClaim->id) }}" class="row g-2">
                                            @csrf
                                            <div class="col-md-6">
                                                <input type="text" name="service_center_name" class="form-control" required maxlength="255"
                                                    value="{{ old('service_center_name', $openClaim->service_center_name) }}"
                                                    placeholder="Service center name *">
                                            </div>
                                            <div class="col-md-6">
                                                <input type="text" name="service_center_phone" class="form-control" maxlength="20"
                                                    value="{{ old('service_center_phone', $openClaim->service_center_phone) }}"
                                                    placeholder="Phone">
                                            </div>
                                            <div class="col-md-8">
                                                <input type="text" name="service_center_address" class="form-control" maxlength="1000"
                                                    value="{{ old('service_center_address', $openClaim->service_center_address) }}"
                                                    placeholder="Address">
                                            </div>
                                            <div class="col-md-4">
                                                <input type="date" name="sent_for_repair_date" id="sent_for_repair_date" class="form-control" required
                                                    value="{{ old('sent_for_repair_date', $openClaim->sent_for_repair_date?->toDateString() ?? now()->toDateString()) }}"
                                                    min="{{ $openClaim->received_date->toDateString() }}" max="{{ now()->toDateString() }}"
                                                    title="Date sent for repair">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fs-12 mb-1">Estimated Warranty Time (Days)</label>
                                                <input type="number" name="estimated_days" id="sc_estimated_days" class="form-control" min="1" max="365"
                                                    value="{{ old('estimated_days', $openClaim->estimated_days) }}"
                                                    placeholder="e.g. 7 days">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fs-12 mb-1">Expected Return Date</label>
                                                <input type="date" name="expected_return_date" id="sc_expected_return_date" class="form-control"
                                                    value="{{ old('expected_return_date', $openClaim->effective_expected_return_date?->toDateString()) }}"
                                                    min="{{ $openClaim->received_date->toDateString() }}">
                                            </div>
                                            <div class="col-12">
                                                <button class="btn btn-warning btn-sm">
                                                    <i class="fas fa-shipping-fast me-1"></i> {{ $sent ? 'Save Service Center' : 'Send for Repair' }}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                @endif

                                @if ($openClaim->status === 'in_repair')
                                <h6 class="fw-semibold">Mark as Repaired</h6>
                                <form method="post" action="{{ route('warranty-master.claims.repair', $openClaim->id) }}" class="row g-2">
                                    @csrf
                                    <div class="col-12">
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="serial_mode" id="mode_manual" value="manual"
                                                {{ old('serial_mode', 'manual') === 'manual' ? 'checked' : '' }}>
                                            <label class="form-check-label" for="mode_manual">Enter new serial</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="serial_mode" id="mode_auto" value="auto"
                                                {{ old('serial_mode') === 'auto' ? 'checked' : '' }}>
                                            <label class="form-check-label" for="mode_auto">Generate automatically</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6" id="new_serial_wrap">
                                        <input type="text" name="new_serial_number" class="form-control" value="{{ old('new_serial_number') }}"
                                            placeholder="New serial number">
                                    </div>
                                    <div class="col-md-6">
                                        <input type="date" name="repaired_date" class="form-control"
                                            value="{{ old('repaired_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                                    </div>
                                    <div class="col-12">
                                        <textarea name="repair_notes" rows="2" class="form-control" placeholder="Repair notes (optional)">{{ old('repair_notes') }}</textarea>
                                    </div>
                                    <div class="col-12">
                                        <p class="fs-12 text-muted mb-2">
                                            Serial {{ $openClaim->old_serial_number }} will be replaced. Warranty stays valid until
                                            {{ $warranty->end_date->format('d M Y') }}.
                                        </p>
                                        <button class="btn btn-success"><i class="fas fa-check me-1"></i> Repaired: Update Serial</button>
                                    </div>
                                </form>
                                @endif

                                {{-- Cannot be repaired: scrap the damaged unit, give the customer a replacement --}}
                                @php
                                    $scrapErrors = $errors->hasAny(['scrap_reason', 'replacement_source', 'replacement_serial_id', 'replacement_serial', 'replaced_date', 'replace_notes']);
                                    $source = old('replacement_source', $replacementUnits->isNotEmpty() ? 'stock' : 'manual');
                                @endphp
                                <hr>
                                <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#scrap_replace_form">
                                    <i class="fas fa-recycle me-1"></i> Not repairable: Scrap &amp; Replace
                                </button>
                                <div class="collapse {{ $scrapErrors ? 'show' : '' }} mt-3" id="scrap_replace_form">
                                    <div class="border border-primary-subtle rounded p-3">
                                        <p class="fs-12 text-muted mb-2">
                                            The damaged unit ({{ $openClaim->old_serial_number }}) is moved to <strong>Scrap Items</strong> and the customer gets a
                                            replacement. The warranty moves to the replacement and stays valid until {{ $warranty->end_date->format('d M Y') }}.
                                        </p>
                                        <form method="post" action="{{ route('warranty-master.claims.scrap-replace', $openClaim->id) }}" class="row g-2">
                                            @csrf
                                            <div class="col-12">
                                                <input type="text" name="scrap_reason" class="form-control" required maxlength="255"
                                                    value="{{ old('scrap_reason') }}" placeholder="Scrap reason * (e.g. motherboard burnt, beyond repair)">
                                            </div>
                                            <div class="col-12">
                                                <span class="fs-13 fw-semibold me-2">Replacement unit:</span>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="replacement_source" id="rep_stock" value="stock"
                                                        {{ $source === 'stock' ? 'checked' : '' }} {{ $replacementUnits->isEmpty() ? 'disabled' : '' }}>
                                                    <label class="form-check-label" for="rep_stock">From stock ({{ $replacementUnits->count() }} available)</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="replacement_source" id="rep_manual" value="manual"
                                                        {{ $source === 'manual' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="rep_manual">Enter serial (e.g. sent by brand)</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6" id="rep_stock_wrap">
                                                <select name="replacement_serial_id" class="form-select">
                                                    <option value="">Select in-stock unit</option>
                                                    @foreach ($replacementUnits as $unit)
                                                        <option value="{{ $unit->id }}" {{ old('replacement_serial_id') == $unit->id ? 'selected' : '' }}>
                                                            {{ $unit->manual_serial ?: $unit->auto_generated_serial }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6" id="rep_manual_wrap">
                                                <input type="text" name="replacement_serial" class="form-control" maxlength="255"
                                                    value="{{ old('replacement_serial') }}" placeholder="Replacement serial number">
                                            </div>
                                            <div class="col-md-6">
                                                <input type="date" name="replaced_date" class="form-control" required
                                                    value="{{ old('replaced_date', now()->toDateString()) }}"
                                                    min="{{ $openClaim->received_date->toDateString() }}" max="{{ now()->toDateString() }}"
                                                    title="Replacement date">
                                            </div>
                                            <div class="col-12">
                                                <textarea name="replace_notes" rows="2" class="form-control" placeholder="Notes (optional)">{{ old('replace_notes') }}</textarea>
                                            </div>
                                            <div class="col-12">
                                                <button class="btn btn-primary"
                                                    onclick="return confirm('Move unit {{ $openClaim->old_serial_number }} to Scrap Items and replace it? This cannot be undone.')">
                                                    <i class="fas fa-recycle me-1"></i> Scrap &amp; Replace Unit
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>

                                <hr>
                                <form method="post" action="{{ route('warranty-master.claims.status', $openClaim->id) }}" class="row g-2">
                                    @csrf
                                    <input type="hidden" name="status" value="rejected">
                                    <div class="col-md-8">
                                        <input type="text" name="rejection_reason" class="form-control form-control-sm"
                                            placeholder="Reason (e.g. physical damage not covered)" required>
                                    </div>
                                    <div class="col-md-4">
                                        <button class="btn btn-outline-danger btn-sm w-100">Reject Claim</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @elseif ($warranty->serial_number)
                        {{-- Step 1: customer brings the unit in --}}
                        <div class="card">
                            <div class="card-header"><h5 class="card-title mb-0">Receive Unit at Service Center</h5></div>
                            <div class="card-body">
                                @if ($warranty->status === 'expired')
                                    <div class="alert alert-danger py-2">
                                        Warranty expired on {{ $warranty->end_date->format('d M Y') }}. A claim logged now will be rejected automatically.
                                    </div>
                                @else
                                    <div class="alert alert-success py-2">
                                        In warranty until {{ $warranty->end_date->format('d M Y') }}. This unit can be repaired under warranty.
                                    </div>
                                @endif
                                <form method="post" action="{{ route('warranty-master.claims.store', $warranty->id) }}" class="row g-2">
                                    @csrf
                                    <div class="col-md-4">
                                        <label class="form-label">Received On</label>
                                        <input type="date" name="received_date" class="form-control"
                                            value="{{ old('received_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label">Issue Reported</label>
                                        <input type="text" name="issue_description" class="form-control" value="{{ old('issue_description') }}"
                                            placeholder="What is wrong with the unit?" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Est. Time (Days)</label>
                                        <input type="number" name="estimated_days" class="form-control" min="1" max="365"
                                            value="{{ old('estimated_days') }}" placeholder="e.g. 7">
                                    </div>
                                    <div class="col-12">
                                        <button class="btn btn-primary"><i class="fas fa-inbox me-1"></i> Log Claim & Check Warranty</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif

                    {{-- History --}}
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Service History</h5></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-borderless table-striped mb-0 align-middle">
                                    <thead>
                                        <tr>
                                            <th>Claim</th>
                                            <th>Received</th>
                                            <th>Serial</th>
                                            <th>Service Center</th>
                                            <th>Warranty Time</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($warranty->claims as $claim)
                                            <tr>
                                                <td>
                                                    {{ $claim->claim_number }}
                                                    <div class="fs-12 text-muted">{{ $claim->issue_description }}</div>
                                                </td>
                                                <td>{{ $claim->received_date->format('d M Y') }}</td>
                                                <td>
                                                    @if ($claim->new_serial_number)
                                                        {{ $claim->old_serial_number }} <i class="fas fa-arrow-right mx-1 text-muted"></i>
                                                        <strong>{{ $claim->new_serial_number }}</strong>
                                                    @else
                                                        {{ $claim->old_serial_number }}
                                                    @endif
                                                </td>
                                                <td>
                                                    @if ($claim->service_center_name)
                                                        {{ $claim->service_center_name }}
                                                        @if ($claim->service_center_phone)
                                                            <div class="fs-12 text-muted">{{ $claim->service_center_phone }}</div>
                                                        @endif
                                                        @if ($claim->sent_for_repair_date)
                                                            <div class="fs-12 text-muted">Sent {{ $claim->sent_for_repair_date->format('d M Y') }}</div>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @php
                                                        $claimExpected = $claim->effective_expected_return_date;
                                                        $claimRemaining = $claim->remaining_days;
                                                        $claimSuccessDays = $claim->successful_turnaround_days;
                                                    @endphp
                                                    @if ($claimSuccessDays !== null)
                                                        <span class="badge bg-success-subtle text-success">
                                                            Completed in {{ $claimSuccessDays }} {{ $claimSuccessDays === 1 ? 'day' : 'days' }}
                                                        </span>
                                                        <div class="fs-12 text-muted mt-1">
                                                            {{ $claim->received_date->format('d M') }} &rarr; {{ $claim->repaired_date->format('d M Y') }}
                                                        </div>
                                                        @if ($claim->estimated_days)
                                                            <div class="fs-12 text-muted">Est: {{ $claim->estimated_days }} {{ $claim->estimated_days === 1 ? 'day' : 'days' }}</div>
                                                        @endif
                                                    @elseif (in_array($claim->status, ['received', 'in_repair'], true) && ($claim->estimated_days || $claimExpected))
                                                        @if ($claim->estimated_days)
                                                            <div>Est: {{ $claim->estimated_days }} {{ $claim->estimated_days === 1 ? 'day' : 'days' }}</div>
                                                        @endif
                                                        @if ($claimExpected)
                                                            <div class="fs-12 text-muted">Return: {{ $claimExpected->format('d M Y') }}</div>
                                                        @endif
                                                        @if ($claimRemaining !== null)
                                                            <div class="fs-12 mt-1">
                                                                @if ($claimRemaining > 0)
                                                                    <span class="text-info">{{ $claimRemaining }} {{ $claimRemaining === 1 ? 'day' : 'days' }} left</span>
                                                                @elseif ($claimRemaining === 0)
                                                                    <span class="text-warning">Expected today</span>
                                                                @else
                                                                    <span class="text-danger">{{ abs($claimRemaining) }} {{ abs($claimRemaining) === 1 ? 'day' : 'days' }} overdue</span>
                                                                @endif
                                                            </div>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <span class="badge {{ $claim->status_badge }}">{{ $claim->status_label }}</span>
                                                    @if ($claim->repaired_date)
                                                        <div class="fs-12 text-muted">{{ $claim->repaired_date->format('d M Y') }}</div>
                                                    @endif
                                                    @if ($claim->rejection_reason)
                                                        <div class="fs-12 text-danger">{{ $claim->rejection_reason }}</div>
                                                    @endif
                                                    @if ($claim->repair_notes)
                                                        <div class="fs-12 text-muted">{{ $claim->repair_notes }}</div>
                                                    @endif
                                                    @if ($claim->scrapItem)
                                                        <div class="fs-12 mt-1">
                                                            <i class="fas fa-recycle text-danger me-1"></i>
                                                            Old unit scrapped: {{ $claim->scrapItem->reason_for_scrap }}
                                                            <a href="{{ route('scrap-items.index') }}">View in Scrap Items</a>
                                                        </div>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center text-muted py-3">No service claims yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        (function () {
            const wrap = document.getElementById('new_serial_wrap');
            if (!wrap) return;
            const toggle = () => {
                const manual = document.getElementById('mode_manual').checked;
                wrap.classList.toggle('d-none', !manual);
                wrap.querySelector('input').required = manual;
            };
            document.querySelectorAll('input[name="serial_mode"]').forEach(r => r.addEventListener('change', toggle));
            toggle();
        })();

        // Scrap & Replace: show the field for the chosen replacement source (only that one is sent)
        (function () {
            const stockWrap = document.getElementById('rep_stock_wrap');
            if (!stockWrap) return;
            const manualWrap = document.getElementById('rep_manual_wrap');
            const toggle = () => {
                const fromStock = document.getElementById('rep_stock').checked;
                stockWrap.classList.toggle('d-none', !fromStock);
                manualWrap.classList.toggle('d-none', fromStock);
                const select = stockWrap.querySelector('select');
                const input = manualWrap.querySelector('input');
                select.disabled = !fromStock; select.required = fromStock;
                input.disabled = fromStock; input.required = !fromStock;
            };
            document.querySelectorAll('input[name="replacement_source"]').forEach(r => r.addEventListener('change', toggle));
            toggle();
        })();

        // Sync Estimated Warranty Time (Days) and Expected Return Date
        (function () {
            const sentInput = document.getElementById('sent_for_repair_date');
            const daysInput = document.getElementById('sc_estimated_days');
            const returnInput = document.getElementById('sc_expected_return_date');
            if (!sentInput || !daysInput || !returnInput) return;

            const syncDateFromDays = () => {
                const days = parseInt(daysInput.value, 10);
                if (!sentInput.value || Number.isNaN(days) || days < 1) return;
                const d = new Date(sentInput.value + 'T00:00:00Z');
                d.setUTCDate(d.getUTCDate() + days);
                returnInput.value = d.toISOString().slice(0, 10);
            };

            const syncDaysFromDate = () => {
                if (!sentInput.value || !returnInput.value) return;
                const start = new Date(sentInput.value + 'T00:00:00Z');
                const end = new Date(returnInput.value + 'T00:00:00Z');
                const diff = Math.round((end - start) / 86400000);
                if (diff >= 1) daysInput.value = diff;
            };

            daysInput.addEventListener('input', syncDateFromDays);
            sentInput.addEventListener('change', () => {
                returnInput.min = sentInput.value;
                if (daysInput.value) syncDateFromDays();
            });
            returnInput.addEventListener('change', syncDaysFromDate);
        })();
    </script>
@endsection
