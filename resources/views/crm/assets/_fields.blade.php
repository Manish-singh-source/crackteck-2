@php $v = fn ($k, $d = null) => old($k, $a->{$k} ?? $d); @endphp
<div class="row g-2">
    <div class="col-md-4"><label class="form-label small">Name *</label><input name="name" class="form-control form-control-sm" required value="{{ $v('name') }}" placeholder="Dell Latitude 5440 (engineer laptop)"></div>
    <div class="col-md-4"><label class="form-label small">Category *</label><select name="category" class="form-select form-select-sm">@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected($v('category') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label small">Serial no.</label><input name="serial_number" class="form-control form-control-sm" value="{{ $v('serial_number') }}"></div>
    <div class="col-md-3"><label class="form-label small">Purchase date *</label><input type="date" name="purchase_date" class="form-control form-control-sm" required max="{{ today()->toDateString() }}" value="{{ $v('purchase_date') }}"></div>
    <div class="col-md-3"><label class="form-label small">Cost (₹) *</label><input type="number" step="0.01" min="1" name="purchase_cost" class="form-control form-control-sm" required value="{{ $v('purchase_cost') }}"></div>
    <div class="col-md-3"><label class="form-label small">Salvage value (₹)</label><input type="number" step="0.01" min="0" name="salvage_value" class="form-control form-control-sm" value="{{ $v('salvage_value', 0) }}"></div>
    <div class="col-md-3"><label class="form-label small">Vendor</label><input name="vendor_name" class="form-control form-control-sm" value="{{ $v('vendor_name') }}"></div>
    <div class="col-md-3"><label class="form-label small">Method *</label><select name="depreciation_method" class="form-select form-select-sm"><option value="slm" @selected($v('depreciation_method', 'slm') === 'slm')>Straight line (SLM)</option><option value="wdv" @selected($v('depreciation_method') === 'wdv')>Written down value (WDV)</option></select></div>
    <div class="col-md-3"><label class="form-label small">Useful life (years, SLM)</label><input type="number" min="1" max="50" name="useful_life_years" class="form-control form-control-sm" value="{{ $v('useful_life_years', 3) }}"></div>
    <div class="col-md-3"><label class="form-label small">WDV rate % / year</label><input type="number" step="0.01" min="1" max="100" name="wdv_rate" class="form-control form-control-sm" value="{{ $v('wdv_rate') }}" placeholder="e.g. 40 for computers"></div>
    <div class="col-md-3"><label class="form-label small">Branch</label><select name="branch_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($v('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Assigned to</label><select name="assigned_staff_id" class="form-select form-select-sm"><option value="">— (in store)</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected($v('assigned_staff_id') == $s->id)>{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach</select></div>
    @if ($a)
        <div class="col-md-3"><label class="form-label small">Status</label><select name="status" class="form-select form-select-sm">@foreach (['in_use' => 'In use', 'in_store' => 'In store', 'under_repair' => 'Under repair', 'disposed' => 'Disposed'] as $k => $l)<option value="{{ $k }}" @selected($v('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label small">Disposed on</label><input type="date" name="disposed_on" class="form-control form-control-sm" value="{{ $v('disposed_on') }}"></div>
        <div class="col-md-3"><label class="form-label small">Sale / scrap value (₹)</label><input type="number" step="0.01" min="0" name="disposal_value" class="form-control form-control-sm" value="{{ $v('disposal_value') }}"></div>
    @endif
    <div class="col-12"><label class="form-label small">Notes</label><input name="notes" maxlength="2000" class="form-control form-control-sm" value="{{ $v('notes') }}"></div>
</div>
