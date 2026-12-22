@php
    $panelUser = auth('staff_web')->user();
    $canAssignPanelRole = \App\Support\PanelPermission::isSuperAdmin($panelUser)
        || \App\Support\PanelPermission::allows($panelUser, 'Roles Edit');
    $panelRoles = \Spatie\Permission\Models\Role::where('guard_name', 'web')
        ->where('name', '!=', 'Customer')
        ->orderBy('name')
        ->pluck('name');
    $currentPanelRole = old('panel_role', $staff?->getRoleNames()->first());
@endphp

<div class="col-6">
    <label for="panel_role" class="form-label">Web Panel Access Role</label>
    @if ($canAssignPanelRole)
        <select name="panel_role" id="panel_role" class="form-select">
            <option value="">-- No web panel access --</option>
            @foreach ($panelRoles as $panelRole)
                @if ($panelRole !== 'Super Admin' || \App\Support\PanelPermission::isSuperAdmin($panelUser))
                    <option value="{{ $panelRole }}" @selected($currentPanelRole === $panelRole)>{{ $panelRole }}</option>
                @endif
            @endforeach
        </select>
        <small class="text-muted">Decides which pages and actions this person can use in CRM, Warehouse and E-commerce
            (set the permissions under Access Control &rsaquo; Roles).</small>
    @else
        <input type="text" class="form-control" value="{{ $currentPanelRole ?: 'No web panel access' }}" disabled>
    @endif
    @error('panel_role')
        <div class="text-danger small">{{ $message }}</div>
    @enderror
</div>
