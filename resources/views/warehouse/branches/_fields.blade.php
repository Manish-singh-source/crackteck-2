<div class="col-md-6"><label class="form-label small mb-0">Name *</label><input name="name" class="form-control form-control-sm" required maxlength="255" value="{{ $branch->name ?? '' }}"></div>
<div class="col-md-6"><label class="form-label small mb-0">City</label><input name="city" class="form-control form-control-sm" value="{{ $branch->city ?? '' }}"></div>
<div class="col-md-6"><label class="form-label small mb-0">State</label><input name="state" class="form-control form-control-sm" value="{{ $branch->state ?? '' }}"></div>
<div class="col-md-6"><label class="form-label small mb-0">Phone</label><input name="phone" class="form-control form-control-sm" maxlength="20" value="{{ $branch->phone ?? '' }}"></div>
<div class="col-12"><label class="form-label small mb-0">Address</label><input name="address" class="form-control form-control-sm" maxlength="500" value="{{ $branch->address ?? '' }}"></div>
<div class="col-md-8"><label class="form-label small mb-0">Branch manager</label>
    <select name="manager_staff_id" class="form-select form-select-sm"><option value="">—</option>
        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(($branch->manager_staff_id ?? null) == $s->id)>{{ $s->first_name }} {{ $s->last_name }}</option>@endforeach
    </select></div>
<div class="col-md-4"><label class="form-label small mb-0">Status</label>
    <select name="status" class="form-select form-select-sm">@foreach (['active', 'inactive'] as $st)<option value="{{ $st }}" @selected(($branch->status ?? 'active') === $st)>{{ ucfirst($st) }}</option>@endforeach</select></div>
