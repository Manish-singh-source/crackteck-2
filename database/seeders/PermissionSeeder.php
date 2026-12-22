<?php

namespace Database\Seeders;

use App\Support\PanelPermission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds every web-panel permission defined in config/panel_permissions.php.
 * Safe to run multiple times: existing permissions are kept, missing ones are added.
 *
 *   php artisan db:seed --class=PermissionSeeder --force
 */
class PermissionSeeder extends Seeder
{
    public static function names(): array
    {
        return PanelPermission::names();
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'web';
        $created = 0;

        foreach (self::names() as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            $created += $permission->wasRecentlyCreated ? 1 : 0;
        }

        // Super Admin bypasses all checks; Admin gets every permission (editable on the Roles page).
        Role::firstOrCreate(['name' => config('panel_permissions.super_admin_role', 'Super Admin'), 'guard_name' => $guard]);
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => $guard])
            ->givePermissionTo(Permission::whereIn('name', self::names())->where('guard_name', $guard)->get());

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info("Permissions: {$created} created, ".count(self::names()).' total defined.');
    }
}
