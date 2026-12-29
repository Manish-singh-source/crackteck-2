<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * Maps web-panel route names to permission names and checks them for the
 * logged-in staff member. Configuration lives in config/panel_permissions.php.
 */
class PanelPermission
{
    /** Route-name tokens => candidate actions, checked in this order. */
    private const KEYWORDS = [
        'delivery' => ['Assign Delivery'],
        'assign' => ['Assign'],
        'approve' => ['Approve'],
        'approval' => ['Approve'],
        'reject' => ['Approve'],
        'status' => ['Update Status', 'Approve'],
        'toggle' => ['Update Status', 'Edit'],
        'export' => ['Export'],
        'import' => ['Import'],
        'template' => ['Import'],
        'sample' => ['Import'],
        'download' => ['Download'],
        'pdf' => ['Download'],
        'print' => ['Download'],
        'barcode' => ['Download'],
        'barcodes' => ['Download'],
        'send' => ['Send Mail'],
        'mail' => ['Send Mail'],
        'remove' => ['Restore'],
        'restore' => ['Restore'],
        'review' => ['Review'],
        'delete' => ['Delete'],
        'destroy' => ['Delete'],
        'bulk' => ['Delete'],
        'create' => ['Create'],
        'store' => ['Create'],
        'add' => ['Create'],
        'edit' => ['Edit'],
        'update' => ['Edit'],
        'view' => ['View'],
        'show' => ['View'],
        'detail' => ['View'],
        'index' => ['List'],
        'list' => ['List'],
        'search' => ['List'],
        'get' => ['List'],
        'fetch' => ['List'],
        'data' => ['List'],
        'filter' => ['List'],
        'statistics' => ['List'],
    ];

    private const FALLBACK_READ = ['List', 'View'];

    private const FALLBACK_WRITE = ['Edit', 'Create', 'Mark', 'Approve', 'Import', 'Update Status', 'Assign', 'List'];

    private static ?array $validNames = null;

    /** Every permission name defined in config. */
    public static function names(): array
    {
        $names = [];
        foreach (config('panel_permissions.modules', []) as $module => $actions) {
            foreach (array_unique($actions) as $action) {
                $names[] = "{$module} {$action}";
            }
        }

        return $names;
    }

    /** Permissions grouped: panel => module => [permission names]. */
    public static function grouped(): array
    {
        $panels = config('panel_permissions.panels', []);
        $out = [];
        foreach (config('panel_permissions.modules', []) as $module => $actions) {
            $panel = 'CRM';
            foreach ($panels as $name => $prefix) {
                if (str_starts_with($module, $prefix)) {
                    $panel = $name;
                }
            }
            foreach (array_unique($actions) as $action) {
                $out[$panel][$module][] = "{$module} {$action}";
            }
        }

        return $out;
    }

    /**
     * Permission needed for a route, or null when only login is required.
     */
    public static function forRoute(string $routeName, string $method = 'GET'): ?string
    {
        $routes = config('panel_permissions.routes', []);
        if (array_key_exists($routeName, $routes)) {
            return $routes[$routeName];
        }

        $prefixes = config('panel_permissions.prefixes', []);
        $segments = explode('.', $routeName);

        // Longest matching prefix wins: "order.return.receive" -> "order.return".
        for ($i = count($segments) - 1; $i >= 1; $i--) {
            $prefix = implode('.', array_slice($segments, 0, $i));
            if (isset($prefixes[$prefix])) {
                $module = $prefixes[$prefix];
                $action = implode('.', array_slice($segments, $i));

                return self::resolveAction($module, $action, $method);
            }
        }

        return null;
    }

    private static function resolveAction(string $module, string $action, string $method): string
    {
        $available = config("panel_permissions.modules.{$module}", []);

        // "assignDeliveryMan" / "update-status" -> ["assign","delivery","man"] / ["update","status"]
        $tokens = preg_split('/[^a-z0-9]+/', strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $action)), -1, PREG_SPLIT_NO_EMPTY);

        $candidates = [];
        foreach (self::KEYWORDS as $keyword => $actions) {
            if (in_array($keyword, $tokens, true)) {
                array_push($candidates, ...$actions);
            }
        }

        $isRead = in_array(strtoupper($method), ['GET', 'HEAD'], true);
        array_push($candidates, ...($isRead ? self::FALLBACK_READ : self::FALLBACK_WRITE));

        foreach ($candidates as $candidate) {
            if (in_array($candidate, $available, true)) {
                return "{$module} {$candidate}";
            }
        }

        return "{$module} ".($available[0] ?? 'List');
    }

    public static function isSuperAdmin(?Authenticatable $user): bool
    {
        return $user
            && method_exists($user, 'hasRole')
            && $user->hasRole(config('panel_permissions.super_admin_role', 'Super Admin'));
    }

    /** Can the user use this permission? Super Admin can use everything. */
    public static function allows(?Authenticatable $user, ?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }
        if (! $user || ! method_exists($user, 'hasPermissionTo')) {
            return false;
        }
        if (self::isSuperAdmin($user)) {
            return true;
        }

        self::$validNames ??= array_flip(self::names());
        if (! isset(self::$validNames[$permission])) {
            return false;
        }

        try {
            return $user->hasPermissionTo($permission);
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            // Not seeded yet: nobody but Super Admin has it.
            return false;
        }
    }

    /** "CRM", "Warehouse" or "E-commerce" for a module name. */
    public static function panelOf(string $module): string
    {
        foreach (config('panel_permissions.panels', []) as $panel => $prefix) {
            if (str_starts_with($module, $prefix)) {
                return $panel;
            }
        }

        return 'CRM';
    }

    /** Does the logged-in staff member have any permission in this panel? (Top-bar panel links.) */
    public static function allowsPanel(string $panel): bool
    {
        $user = Auth::guard('staff_web')->user();
        if (self::isSuperAdmin($user)) {
            return true;
        }
        if (! $user || ! method_exists($user, 'getAllPermissions')) {
            return false;
        }

        foreach ($user->getAllPermissions()->pluck('name') as $name) {
            foreach (array_keys(config('panel_permissions.modules', [])) as $module) {
                if (str_starts_with($name, $module.' ') && self::panelOf($module) === $panel) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * First page in a panel the logged-in staff member may open.
     *
     * Listing pages remain the preferred landing pages. If a role has no
     * listing permission, fall back to another permitted, parameterless GET
     * route so users are not stranded on a forbidden dashboard.
     */
    public static function firstAllowedRoute(string $panel): ?string
    {
        $user = Auth::guard('staff_web')->user();
        $modules = array_keys(config('panel_permissions.modules', []));
        $candidates = [];

        // The Accounts dashboard is not a listing page, but it is where Accounts staff should land.
        if ($panel === 'CRM' && self::allows($user, 'Accounts Dashboard View')) {
            $moduleOrder = array_search('Accounts Dashboard', $modules, true);
            $candidates['accounts.dashboard'] = [0, $moduleOrder === false ? PHP_INT_MAX : $moduleOrder];
        }

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (! in_array('GET', $route->methods(), true) || $route->parameterNames()) {
                continue;
            }
            // Website and app addresses can share a panel route prefix (customer.check-login) but are not panel pages.
            if (! str_starts_with($route->uri(), 'demo/')) {
                continue;
            }
            $permission = self::forRoute($name, 'GET');
            if ($permission === null || self::isDashboardRoute($name) || ! self::allows($user, $permission)) {
                continue;
            }
            $module = substr($permission, 0, (int) strrpos($permission, ' '));
            if (self::panelOf($module) !== $panel) {
                continue;
            }

            $action = str_ends_with($permission, ' List') ? 0
                : (str_ends_with($permission, ' View') ? 1
                    : (str_ends_with($permission, ' Create') ? 2
                        : (str_ends_with($permission, ' Edit') ? 3 : 4)));
            $moduleOrder = array_search($module, $modules, true);
            $candidates[$name] = [$action, $moduleOrder === false ? PHP_INT_MAX : $moduleOrder];
        }

        uasort($candidates, fn (array $a, array $b) => $a <=> $b);

        return array_key_first($candidates);
    }

    private static function isDashboardRoute(string $routeName): bool
    {
        return in_array($routeName, ['crm/index', 'warehouse/index', 'e-commerce/index'], true);
    }

    /** Can the logged-in staff member open the named route? (Used by the sidebars.) */
    public static function allowsRoute(string ...$routeNames): bool
    {
        $user = Auth::guard('staff_web')->user();

        foreach ($routeNames as $name) {
            $route = Route::getRoutes()->getByName($name);
            $method = $route ? ($route->methods()[0] ?? 'GET') : 'GET';
            if (self::allows($user, self::forRoute($name, $method))) {
                return true;
            }
        }

        return false;
    }
}
