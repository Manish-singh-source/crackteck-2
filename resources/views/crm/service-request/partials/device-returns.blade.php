{{-- Delivery / reinstallation of repaired devices: progress, change, cancel, record installation. Expects $caseReturns, $engineers, $deliveryMen. --}}
@foreach ($caseReturns as $ret)
    @php
        $who = trim(($ret->assignedPerson->first_name ?? '').' '.($ret->assignedPerson->last_name ?? '')) ?: 'N/A';
        $cancelled = $ret->status === 'cancelled';
        $waiting = $ret->awaitingInstallation();
        $color = $cancelled ? 'danger' : ($waiting ? 'warning' : ($ret->status === 'delivered' ? 'success' : 'info'));
        $steps = ['Assigned' => $ret->assigned_at, 'Accepted' => $ret->accepted_at, 'Picked' => $ret->picked_at, 'Delivered' => $ret->delivered_at];
        if ($ret->reinstallation) {
            $steps['Reinstalled'] = $ret->installed_at;
        }
    @endphp
    <div class="mt-3 p-3 border rounded device-return" id="deviceReturn_{{ $ret->id }}">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
            <h6 class="fw-semibold mb-0">
                <i class="mdi mdi-truck-delivery text-info"></i>
                {{ $ret->reinstallation ? 'Delivery + reinstallation' : 'Delivery' }} - {{ $ret->serviceRequestProduct->name ?? 'N/A' }}
            </h6>
            <span class="badge bg-{{ $color }}-subtle text-{{ $color }} fw-semibold">{{ $waiting ? 'Delivered - installation pending' : ($ret->installed_at ? 'Delivered and reinstalled' : ucfirst($ret->status)) }}</span>
        </div>
        <div class="small mb-1"><span class="text-muted">Assigned to:</span> {{ $who }} ({{ str_replace('_', ' ', $ret->assigned_person_type) }})</div>
        @if ($ret->instructions)<div class="small mb-1 text-break"><span class="text-muted">Instructions:</span> {{ $ret->instructions }}</div>@endif

        @if ($cancelled)
            <div class="small text-danger text-break">Cancelled {{ $ret->cancelled_at?->format('d M Y, h:i A') }}@if ($ret->cancel_reason) - {{ $ret->cancel_reason }}@endif</div>
        @else
            <div class="d-flex flex-wrap gap-3 small mt-2">
                @foreach ($steps as $label => $at)
                    <div class="{{ $at ? 'text-success' : 'text-muted' }}"><i class="mdi {{ $at ? 'mdi-check-circle' : 'mdi-circle-outline' }}"></i> {{ $label }}<div class="text-muted">{{ $at?->format('d M Y, h:i A') ?? '-' }}</div></div>
                @endforeach
            </div>
        @endif
        @if ($ret->installation_notes)<div class="small mt-2 text-break"><span class="text-muted">Installation notes:</span> {{ $ret->installation_notes }}</div>@endif

        @if ($ret->canBeChanged())
            @canroute('service-request.return-change')
                <div class="d-flex gap-2 mt-3">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#returnChange_{{ $ret->id }}">Change assignment</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#returnCancel_{{ $ret->id }}">Cancel return</button>
                </div>
                <div class="collapse mt-2" id="returnChange_{{ $ret->id }}">
                    <form method="POST" action="{{ route('service-request.return-change', $ret->id) }}" class="border rounded p-2 row g-2 mx-0">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="returnPerson_{{ $ret->id }}">Assign to</label>
                            <select name="person" id="returnPerson_{{ $ret->id }}" class="form-select form-select-sm" required>
                                @foreach (['engineer' => ['Engineers', $engineers], 'delivery_man' => ['Delivery men', $deliveryMen]] as $type => [$group, $people])
                                    <optgroup label="{{ $group }}">
                                        @foreach ($people as $p)
                                            <option value="{{ $type }}:{{ $p->id }}" @selected($ret->assigned_person_type === $type && $ret->assigned_person_id === $p->id)>{{ trim($p->first_name.' '.$p->last_name) }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="returnTask_{{ $ret->id }}">Work</label>
                            <select name="reinstallation" id="returnTask_{{ $ret->id }}" class="form-select form-select-sm">
                                <option value="0">Delivery only</option>
                                <option value="1" @selected($ret->reinstallation)>Delivery + reinstallation (engineer)</option>
                            </select>
                        </div>
                        <div class="col-12"><input name="instructions" class="form-control form-control-sm" maxlength="1000" value="{{ $ret->instructions }}" placeholder="Instructions (optional)"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save change</button></div>
                    </form>
                </div>
                <div class="collapse mt-2" id="returnCancel_{{ $ret->id }}">
                    <form method="POST" action="{{ route('service-request.return-cancel', $ret->id) }}" class="border rounded p-2 d-flex gap-2">
                        @csrf
                        <input name="cancel_reason" class="form-control form-control-sm" required maxlength="500" placeholder="Why is this return cancelled?">
                        <button class="btn btn-sm btn-danger text-nowrap">Cancel return</button>
                    </form>
                </div>
            @endcanroute
        @elseif ($waiting)
            @canroute('service-request.return-installation')
                <form method="POST" action="{{ route('service-request.return-installation', $ret->id) }}" class="border rounded p-2 mt-3 bg-warning-subtle">
                    @csrf
                    <label class="form-label small fw-semibold" for="installNotes_{{ $ret->id }}">Installation work done</label>
                    <textarea name="installation_notes" id="installNotes_{{ $ret->id }}" class="form-control form-control-sm mb-2" rows="2" required maxlength="2000" placeholder="Installed where, connected to what, tested with the customer..."></textarea>
                    <button class="btn btn-sm btn-success">Record reinstallation</button>
                </form>
            @endcanroute
        @endif
    </div>
@endforeach
