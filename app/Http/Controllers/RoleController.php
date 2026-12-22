<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::all();

        return view('/crm/access-control/roles/index', compact('roles'));
    }

    public function create()
    {
        $permissions = Permission::all();

        return view('/crm/access-control/roles/create', compact('permissions'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'min:3', Rule::unique('roles', 'name')->where('guard_name', 'web')],
            'permission' => ['nullable', 'array'],
            'permission.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $role = Role::create(['name' => $request->name, 'guard_name' => 'web']);
        $role->syncPermissions($request->input('permission', []));

        return redirect()->route('roles.index')->with('success', 'Role created successfully.');
    }

    public function edit($id)
    {
        $roles = Role::with('permissions')->findOrFail($id);
        $permissions = Permission::all();

        return view('/crm/access-control/roles/edit', compact('roles', 'permissions'));
    }

    public function update(Request $request, $id)
    {
        $role = Role::findOrFail($id);

        $request->validate([
            'name' => ['required', 'min:3', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id)],
            'permission' => ['nullable', 'array'],
            'permission.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        // Super Admin is referenced by name in code: keep its name.
        $name = $this->isSuperAdmin($role) ? $role->name : $request->name;

        $role->update(['name' => $name]);
        $role->syncPermissions($request->input('permission', []));

        return redirect()->route('roles.index')->with('success', 'Role updated successfully.');
    }

    public function delete($id)
    {
        $role = Role::findOrFail($id);

        if ($this->isSuperAdmin($role)) {
            return redirect()->route('roles.index')->with('error', 'The Super Admin role cannot be deleted.');
        }

        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role deleted successfully.');
    }

    private function isSuperAdmin(Role $role): bool
    {
        return $role->name === config('panel_permissions.super_admin_role', 'Super Admin');
    }
}
