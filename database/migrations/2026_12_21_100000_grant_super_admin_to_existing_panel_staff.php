<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Web-panel permissions are now enforced. Before this, every staff member with
 * staff_role "staff"/"admin" could open every page, so give those existing
 * accounts the Super Admin role to keep them working. Accounts that already
 * have a role are left alone. Narrow them down later from Staff > Edit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $roleId = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->value('id')
            ?? DB::table('roles')->insertGetId(['name' => 'Super Admin', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

        $staffClass = \App\Models\Staff::class;
        $alreadyHasRole = DB::table('model_has_roles')->where('model_type', $staffClass)->pluck('model_id');

        $rows = DB::table('staff')
            ->whereIn(DB::raw('LOWER(staff_role)'), ['staff', 'admin', 'super_admin', 'super admin'])
            ->whereNotIn('id', $alreadyHasRole)
            ->pluck('id')
            ->map(fn ($id) => ['role_id' => $roleId, 'model_type' => $staffClass, 'model_id' => $id])
            ->all();

        if ($rows) {
            DB::table('model_has_roles')->insert($rows);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Role assignments are left in place; remove them from Staff > Edit if needed.
    }
};
