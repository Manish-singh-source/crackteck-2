<?php

namespace App\Http\Controllers;

use App\Models\Staff;
use App\Models\StaffLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Row 4: live location of field staff (engineers, delivery staff, sales) on a map.
 */
class StaffTrackingController extends Controller
{
    /** A position older than this is shown as "offline". */
    public const LIVE_MINUTES = 15;

    public function index()
    {
        return view('crm.staff-tracking.index', ['roles' => $this->roles(), 'liveMinutes' => self::LIVE_MINUTES]);
    }

    /** JSON for the map: latest point per staff member, plus a day's trail for one person. */
    public function data(Request $request)
    {
        $fieldStaff = Staff::where('status', 'active')->whereIn('staff_role', array_keys($this->roles()))
            ->when($request->input('role'), fn ($q, $role) => $q->where('staff_role', $role))
            ->get(['id', 'first_name', 'last_name', 'phone', 'staff_role', 'status']);

        // Newest by recorded time, not by id: the app may upload older points later, after being offline.
        $latest = $fieldStaff->map(fn ($s) => StaffLocation::where('staff_id', $s->id)->where('recorded_at', '>=', now()->subDays(7))
            ->orderByDesc('recorded_at')->orderByDesc('id')->first()?->setRelation('staff', $s))
            ->filter()
            ->map(function ($l) {
                $mins = (int) $l->recorded_at->diffInMinutes(now());

                return [
                    'staff_id' => $l->staff_id,
                    'name' => trim($l->staff->first_name.' '.$l->staff->last_name),
                    'phone' => $l->staff->phone,
                    'role' => $this->roles()[$l->staff->staff_role] ?? $l->staff->staff_role,
                    'lat' => $l->latitude,
                    'lng' => $l->longitude,
                    'accuracy' => $l->accuracy,
                    'battery' => $l->battery,
                    'activity' => $l->activity,
                    'recorded_at' => $l->recorded_at->format('d M Y, h:i A'),
                    'minutes_ago' => $mins,
                    'live' => $mins <= self::LIVE_MINUTES,
                    'open_jobs' => $this->openJobs($l->staff_id),
                ];
            })->sortBy('minutes_ago')->values();

        $trail = [];
        if ($request->filled('staff_id')) {
            $day = \App\Support\RequestDate::get($request, 'date') ?? today();
            $trail = StaffLocation::where('staff_id', $request->integer('staff_id'))
                ->whereBetween('recorded_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                ->orderBy('recorded_at')->get(['latitude', 'longitude', 'recorded_at'])
                ->map(fn ($p) => ['lat' => $p->latitude, 'lng' => $p->longitude, 'at' => $p->recorded_at->format('h:i A')]);
        }

        return response()->json([
            'staff' => $latest,
            'trail' => $trail,
            'summary' => ['field_staff' => $fieldStaff->count(), 'live' => $latest->where('live', true)->count(), 'offline' => $latest->where('live', false)->count(), 'never' => $fieldStaff->count() - $latest->count()],
            'updated_at' => now()->format('h:i:s A'),
        ]);
    }

    private function roles(): array
    {
        return ['engineer' => 'Engineer', 'delivery_man' => 'Delivery', 'sales_person' => 'Sales'];
    }

    /** Open onsite / pickup / delivery jobs, so a supervisor can see who is busy. */
    private function openJobs(int $staffId): int
    {
        return DB::table('assigned_engineers as ae')->join('service_requests as sr', 'sr.id', '=', 'ae.service_request_id')
            ->where('ae.engineer_id', $staffId)->where('ae.status', 'active')->whereNull('ae.deleted_at')->whereNull('sr.deleted_at')
            ->whereNotIn('sr.status', ['completed', 'closed', 'cancelled'])->count()
            + DB::table('orders')->where('assigned_person_id', $staffId)->whereIn('status', ['assigned_delivery_man', 'order_accepted', 'product_taken'])->whereNull('deleted_at')->count();
    }
}
