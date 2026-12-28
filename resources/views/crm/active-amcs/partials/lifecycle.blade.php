{{-- Add device / upgrade / renew. Expects $amcRequest (Amc with amcPlan, changeLogs, renewedFrom, renewedTo). --}}
@php
    $plan = $amcRequest->amcPlan;
    $plans = \App\Models\AmcPlan::whereIn('status', ['active', 'crm_active'])->orderBy('total_cost')->get();
    $upgrades = $plans->filter(fn ($p) => $plan && $p->id !== $plan->id && (float) $p->total_cost >= (float) $plan->total_cost && (int) $p->total_visits >= (int) $plan->total_visits && (int) $p->duration >= (int) $plan->duration);
    $state = $amcRequest->renewalState();
    $billed = (float) $amcRequest->payment_amount ?: (float) ($plan->total_cost ?? 0);
@endphp
<div class="card mt-3" id="amcLifecycle">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Contract: {{ $plan->plan_name ?? 'No plan' }}
            <span class="badge {{ ['running' => 'bg-success', 'renewal_due' => 'bg-warning text-dark', 'expired' => 'bg-danger'][$state] ?? 'bg-secondary' }}">{{ ['running' => 'Running', 'renewal_due' => 'Renewal due', 'expired' => 'Expired', 'unknown' => 'Dates unknown'][$state] }}</span>
        </h5>
        <span class="small text-muted">{{ $amcRequest->start_date }} → {{ $amcRequest->end_date }} · billed ₹{{ number_format($billed, 2) }} · {{ ucfirst($amcRequest->payment_status) }}</span>
    </div>
    <div class="card-body">
        @if ($errors->hasAny(['amc', 'amc_plan_id', 'renew', 'name', 'charge', 'purchase_date']))
            <div class="alert alert-danger py-2 small">{{ $errors->first('amc') ?: $errors->first('amc_plan_id') ?: $errors->first('renew') ?: $errors->first('name') ?: $errors->first('charge') ?: $errors->first('purchase_date') }}</div>
        @endif
        @if ($amcRequest->renewedFrom)<div class="small mb-2"><i class="mdi mdi-history"></i> Renewal of <a href="{{ route('amcs-request.view', $amcRequest->renewedFrom->id) }}">{{ $amcRequest->renewedFrom->request_id }}</a></div>@endif
        @if ($amcRequest->renewedTo)<div class="small mb-2 text-success"><i class="mdi mdi-autorenew"></i> Renewed as <a href="{{ route('amcs-request.view', $amcRequest->renewedTo->id) }}">{{ $amcRequest->renewedTo->request_id }}</a></div>@endif

        <div class="d-flex flex-wrap gap-2 mb-2">
            @if ($amcRequest->status === 'active' && $state !== 'expired')
                @canroute('amcs-request.add-device')<button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#amcAddDevice"><i class="mdi mdi-plus"></i> Add device</button>@endcanroute
                @canroute('amcs-request.upgrade')<button class="btn btn-sm btn-outline-success" data-bs-toggle="collapse" data-bs-target="#amcUpgrade" @disabled($upgrades->isEmpty())><i class="mdi mdi-arrow-up-bold"></i> Upgrade plan</button>@endcanroute
            @endif
            @if (! $amcRequest->renewed_to_id && in_array($amcRequest->status, \App\Services\AmcLifecycleService::RENEWABLE, true))
                @canroute('amcs-request.renew')<button class="btn btn-sm {{ in_array($state, ['renewal_due', 'expired']) ? 'btn-warning' : 'btn-outline-secondary' }}" data-bs-toggle="collapse" data-bs-target="#amcRenew"><i class="mdi mdi-autorenew"></i> Renew</button>@endcanroute
            @endif
        </div>

        <form method="POST" action="{{ route('amcs-request.add-device', $amcRequest->id) }}" class="collapse border rounded p-2 mb-2 small" id="amcAddDevice">
            @csrf
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label mb-0">Device name *</label><input name="name" class="form-control form-control-sm" required maxlength="255"></div>
                <div class="col-md-2"><label class="form-label mb-0">Type</label><input name="type" class="form-control form-control-sm" maxlength="255" placeholder="Laptop, CCTV..."></div>
                <div class="col-md-2"><label class="form-label mb-0">Brand</label><input name="brand" class="form-control form-control-sm" maxlength="255"></div>
                <div class="col-md-2"><label class="form-label mb-0">Model no.</label><input name="model_no" class="form-control form-control-sm" maxlength="255"></div>
                <div class="col-md-2"><label class="form-label mb-0">Serial / SKU</label><input name="sku" class="form-control form-control-sm" maxlength="255"></div>
                <div class="col-md-2"><label class="form-label mb-0">MAC</label><input name="mac_address" class="form-control form-control-sm" maxlength="255"></div>
                <div class="col-md-2"><label class="form-label mb-0">Purchase date</label><input type="date" name="purchase_date" class="form-control form-control-sm" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2"><label class="form-label mb-0">Extra charge (₹)</label><input type="number" min="0" step="1" name="charge" value="0" class="form-control form-control-sm"></div>
                <div class="col-md-4"><label class="form-label mb-0">Notes</label><input name="description" class="form-control form-control-sm" maxlength="255"></div>
                <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-primary w-100">Add to AMC</button></div>
            </div>
        </form>

        <form method="POST" action="{{ route('amcs-request.upgrade', $amcRequest->id) }}" class="collapse border rounded p-2 mb-2 small" id="amcUpgrade">
            @csrf
            <label class="form-label mb-0">Upgrade to</label>
            <div class="d-flex gap-2">
                <select name="amc_plan_id" class="form-select form-select-sm" required>
                    @foreach ($upgrades as $p)<option value="{{ $p->id }}">{{ $p->plan_name }} · {{ $p->duration }} months · {{ $p->total_visits }} visits · ₹{{ number_format($p->total_cost, 2) }} (+₹{{ number_format($p->total_cost - ($plan->total_cost ?? 0), 2) }})</option>@endforeach
                </select>
                <button class="btn btn-sm btn-success text-nowrap" onclick="return confirm('Upgrade this AMC? The price difference will be billed and extra visits scheduled.')">Upgrade</button>
            </div>
        </form>

        @if (! $amcRequest->renewed_to_id && in_array($amcRequest->status, \App\Services\AmcLifecycleService::RENEWABLE, true))
        <form method="POST" action="{{ route('amcs-request.renew', $amcRequest->id) }}" class="collapse border rounded p-2 mb-2 small" id="amcRenew">
            @csrf
            <div class="row g-2 align-items-end">
                <div class="col-md-6"><label class="form-label mb-0">Plan for the new term</label>
                    <select name="amc_plan_id" class="form-select form-select-sm">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($plan && $p->id === $plan->id)>{{ $p->plan_name }} · {{ $p->duration }} months · {{ $p->total_visits }} visits · ₹{{ number_format($p->total_cost, 2) }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label mb-0">Starts</label><input type="date" name="start_date" class="form-control form-control-sm" @if ($amcRequest->contractEnd()) min="{{ $amcRequest->contractEnd()->copy()->addDay()->toDateString() }}" @endif value="{{ $amcRequest->contractEnd()?->copy()->addDay()->toDateString() ?? now()->toDateString() }}"></div>
                <div class="col-md-3"><button class="btn btn-sm btn-warning w-100" onclick="return confirm('Create the renewal contract? Devices are carried over and visits scheduled.')">Create renewal</button></div>
            </div>
        </form>
        @endif

        @if ($amcRequest->changeLogs->isNotEmpty())
            <h6 class="fw-semibold small text-uppercase text-muted mt-3">Contract changes</h6>
            <ul class="list-unstyled small mb-0">
                @foreach ($amcRequest->changeLogs as $log)
                    <li class="mb-1"><span class="badge bg-light text-dark border">{{ \App\Models\AmcChangeLog::ACTIONS[$log->action] ?? $log->action }}</span> {{ $log->details }}
                        @if ($log->amount > 0)<strong>₹{{ number_format($log->amount, 2) }}</strong>@endif
                        <span class="text-muted">· {{ $log->created_at->format('d M Y, h:i A') }} · {{ $log->staff?->first_name }}</span></li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
