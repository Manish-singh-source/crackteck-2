<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use App\Support\PanelPermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a web-panel route unless the logged-in staff member's role has the
 * permission mapped to it in config/panel_permissions.php.
 */
class CheckPanelPermission
{
    private const DASHBOARDS = [
        'crm/index' => 'CRM',
        'warehouse/index' => 'Warehouse',
        'e-commerce/index' => 'E-commerce',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('staff_web')->user();
        $routeName = $request->route()?->getName();

        // Deactivated while signed in: end the session on the next click.
        if ($user && ! $user->canSignIn()) {
            Auth::guard('staff_web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => Staff::NO_ACCESS_MESSAGE], 401)
                : redirect()->route('login')->withErrors(['email' => Staff::NO_ACCESS_MESSAGE]);
        }

        if (! $user || ! $routeName) {
            return $next($request);
        }

        $permission = PanelPermission::forRoute($routeName, $request->method());

        if (PanelPermission::allows($user, $permission)) {
            if ($screen = \App\Support\OldAccountsPages::replacement($routeName, $request)) {
                return $request->expectsJson() || $request->ajax()
                    ? response()->json(['success' => false, 'message' => 'Use the new Accounts screens.'], 403)
                    : redirect()->route($screen);
            }

            return $next($request);
        }

        // Row 21: keep a record of every refused request (who, what, which role) for review.
        if (! ($request->isMethod('GET') && isset(self::DASHBOARDS[$routeName]))) {
            $this->recordDenial($user, $routeName, $permission, $request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => "You do not have permission to do this ({$permission}).",
            ], 403);
        }

        // Landed on a dashboard they can't see (e.g. straight after login): send them to the first
        // page they can open, in the same panel if possible.
        if ($request->isMethod('GET') && isset(self::DASHBOARDS[$routeName])) {
            $panels = array_unique([self::DASHBOARDS[$routeName], 'CRM', 'Warehouse', 'E-commerce']);
            foreach ($panels as $panel) {
                $dashboard = array_search($panel, self::DASHBOARDS, true);
                if ($dashboard !== $routeName && PanelPermission::allowsRoute($dashboard)) {
                    return redirect()->route($dashboard);
                }
                if ($landing = PanelPermission::firstAllowedRoute($panel)) {
                    return redirect()->route($landing);
                }
            }
        }

        return response()->view('errors.403', ['permission' => $permission], 403);
    }

    private function recordDenial($user, string $routeName, ?string $permission, Request $request): void
    {
        try {
            \Illuminate\Support\Facades\DB::table('access_denials')->insert([
                'staff_id' => $user->id,
                'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames()->implode(', ') : null,
                'route_name' => $routeName,
                'permission' => $permission,
                'method' => $request->method(),
                'url' => mb_substr($request->fullUrl(), 0, 500),
                'ip' => $request->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
