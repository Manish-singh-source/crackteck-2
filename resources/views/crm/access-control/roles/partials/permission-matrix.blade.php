{{--
    Permission picker grouped by panel > module.
    Expects: $permissions (Collection of Spatie Permission), $assigned (array of permission names already on the role).
--}}
@php
    $existing = $permissions->pluck('name')->flip();
    $grouped = \App\Support\PanelPermission::grouped();

    // Keep only permissions that exist in the DB; collect anything custom under "Other".
    $known = [];
    foreach ($grouped as $panel => $modules) {
        foreach ($modules as $module => $names) {
            $grouped[$panel][$module] = array_values(array_filter($names, fn ($n) => isset($existing[$n])));
            $known = array_merge($known, $names);
            if (empty($grouped[$panel][$module])) {
                unset($grouped[$panel][$module]);
            }
        }
        if (empty($grouped[$panel])) {
            unset($grouped[$panel]);
        }
    }
    $other = $permissions->pluck('name')->diff($known)->values()->all();
    if ($other) {
        $grouped['Other'] = ['Custom permissions' => $other];
    }
    $assigned = array_flip($assigned ?? []);
@endphp

@if ($permissions->isEmpty())
    <div class="alert alert-info mb-0">
        No permissions available. Run <code>php artisan db:seed --class=PermissionSeeder</code>.
    </div>
@else
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <input type="search" class="form-control form-control-sm" style="max-width: 260px" placeholder="Filter modules..."
            data-perm-filter>
        <button type="button" class="btn btn-sm btn-outline-primary" data-perm-all="1">Select all</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-perm-all="0">Clear all</button>
        <span class="text-muted small ms-auto"><span data-perm-count>0</span> selected</span>
    </div>

    <ul class="nav nav-tabs" role="tablist">
        @foreach (array_keys($grouped) as $i => $panel)
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $i === 0 ? 'active' : '' }}" data-bs-toggle="tab"
                    data-bs-target="#perm-panel-{{ \Illuminate\Support\Str::slug($panel) }}" type="button"
                    role="tab">{{ $panel }}</button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content border border-top-0 rounded-bottom p-3">
        @foreach ($grouped as $panel => $modules)
            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}"
                id="perm-panel-{{ \Illuminate\Support\Str::slug($panel) }}" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 260px">Module</th>
                                <th style="width: 70px">All</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($modules as $module => $names)
                                <tr data-perm-module="{{ strtolower($module) }}">
                                    <td class="fw-medium">{{ $module }}</td>
                                    <td>
                                        <div class="form-check form-switch mb-0">
                                            <input type="checkbox" class="form-check-input" data-perm-row-toggle
                                                aria-label="All {{ $module }} permissions">
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-3">
                                            @foreach ($names as $name)
                                                @php $id = 'perm_' . md5($name); @endphp
                                                <div class="form-check mb-0">
                                                    <input type="checkbox" class="form-check-input" name="permission[]"
                                                        value="{{ $name }}" id="{{ $id }}" data-perm
                                                        @checked(isset($assigned[$name]))>
                                                    <label class="form-check-label" for="{{ $id }}">
                                                        {{ $module === 'Custom permissions' ? $name : trim(\Illuminate\Support\Str::after($name, $module)) }}
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <script>
        (function () {
            const boxes = () => document.querySelectorAll('input[data-perm]');
            const syncRow = (row) => {
                const items = row.querySelectorAll('input[data-perm]');
                const toggle = row.querySelector('[data-perm-row-toggle]');
                const checked = [...items].filter(i => i.checked).length;
                toggle.checked = checked === items.length;
                toggle.indeterminate = checked > 0 && checked < items.length;
            };
            const syncAll = () => {
                document.querySelectorAll('tr[data-perm-module]').forEach(syncRow);
                document.querySelector('[data-perm-count]').textContent = [...boxes()].filter(i => i.checked).length;
            };

            document.addEventListener('change', (e) => {
                if (e.target.matches('[data-perm-row-toggle]')) {
                    e.target.closest('tr').querySelectorAll('input[data-perm]').forEach(i => i.checked = e.target.checked);
                }
                if (e.target.matches('[data-perm-row-toggle], input[data-perm]')) syncAll();
            });
            document.querySelectorAll('[data-perm-all]').forEach(btn => btn.addEventListener('click', () => {
                // With a filter typed, only the modules it shows are changed.
                boxes().forEach(i => {
                    if (i.closest('tr').style.display !== 'none') i.checked = btn.dataset.permAll === '1';
                });
                syncAll();
            }));
            document.querySelector('[data-perm-filter]').addEventListener('input', (e) => {
                const q = e.target.value.trim().toLowerCase();
                document.querySelectorAll('tr[data-perm-module]').forEach(row => {
                    row.style.display = !q || row.dataset.permModule.includes(q) ? '' : 'none';
                });
            });
            syncAll();
        })();
    </script>
@endif
