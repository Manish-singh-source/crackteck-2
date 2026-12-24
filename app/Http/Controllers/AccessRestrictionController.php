<?php

namespace App\Http\Controllers;

use App\Support\PanelPermission;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Row 21: what each role may open (module x role), who holds each role, and a log of refused
 * attempts so restricted access can be tracked.
 */
class AccessRestrictionController extends Controller
{
    public function index(Request $request)
    {
        $roles = Role::with('permissions:id,name')->withCount('users')->orderBy('name')->get();
        $superAdmin = config('panel_permissions.super_admin_role');
        $grouped = PanelPermission::grouped();
        $panel = array_key_exists($request->input('panel'), $grouped) ? $request->input('panel') : 'CRM';

        // module => role => [allowed actions]
        $matrix = [];
        foreach ($grouped[$panel] as $module => $perms) {
            foreach ($roles as $role) {
                $have = $role->name === $superAdmin ? $perms : array_values(array_intersect($perms, $role->permissions->pluck('name')->all()));
                $matrix[$module][$role->id] = [
                    'actions' => array_map(fn ($p) => trim(substr($p, strlen($module))), $have),
                    'all' => count($have) === count($perms),
                ];
            }
        }

        $staffByRole = DB::table('model_has_roles as mr')->join('staff as s', 's.id', '=', 'mr.model_id')
            ->where('mr.model_type', \App\Models\Staff::class)->whereNull('s.deleted_at')
            ->get(['mr.role_id', 's.id', 's.first_name', 's.last_name', 's.status'])->groupBy('role_id');

        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->subDays(30)->startOfDay();
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        $denials = DB::table('access_denials as d')->leftJoin('staff as s', 's.id', '=', 'd.staff_id')
            ->whereBetween('d.created_at', [$from, $to])
            ->when($request->integer('staff_id'), fn ($q, $v) => $q->where('d.staff_id', $v))
            ->orderByDesc('d.id')->limit(300)
            ->get(['d.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,''))) as staff_name")]);
        $topDenied = $denials->groupBy('permission')->map->count()->sortDesc()->take(8);

        return view('crm.access-control.restrictions', compact('roles', 'superAdmin', 'grouped', 'panel', 'matrix', 'staffByRole', 'denials', 'topDenied', 'from', 'to'));
    }
}
