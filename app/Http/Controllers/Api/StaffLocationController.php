<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Models\StaffLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Row 4: the engineer / delivery app reports the device's GPS position.
 * Send one point, or several queued while offline (points[]), every 1–5 minutes while on duty.
 */
class StaffLocationController extends Controller
{
    public function store(Request $request)
    {
        $points = $request->has('points') ? (array) $request->input('points') : [$request->only(['latitude', 'longitude', 'accuracy', 'speed', 'battery', 'activity', 'recorded_at'])];

        $validator = Validator::make(['role_id' => $request->role_id, 'user_id' => $request->user_id, 'points' => $points], [
            'role_id' => 'required|in:1,2,3',
            'user_id' => 'required|integer',
            'points' => 'required|array|min:1|max:200',
            'points.*.latitude' => 'required|numeric|between:-90,90',
            'points.*.longitude' => 'required|numeric|between:-180,180',
            'points.*.accuracy' => 'nullable|numeric|min:0|max:100000',
            'points.*.speed' => 'nullable|numeric|min:0|max:1000',
            'points.*.battery' => 'nullable|integer|between:0,100',
            'points.*.activity' => 'nullable|string|max:50',
            'points.*.recorded_at' => 'nullable|date|before_or_equal:+5 minutes',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $staff = Staff::find($request->user_id);
        if (! $staff || $staff->status !== 'active') {
            return response()->json(['success' => false, 'message' => 'Only active staff can share their location.'], 403);
        }

        $saved = 0;
        foreach ($points as $p) {
            StaffLocation::create([
                'staff_id' => $staff->id,
                'latitude' => $p['latitude'],
                'longitude' => $p['longitude'],
                'accuracy' => $p['accuracy'] ?? null,
                'speed' => $p['speed'] ?? null,
                'battery' => $p['battery'] ?? null,
                'activity' => $p['activity'] ?? null,
                'recorded_at' => ! empty($p['recorded_at']) ? \Carbon\Carbon::parse($p['recorded_at'])->setTimezone(config('app.timezone')) // phones usually send UTC
                    : now(),
            ]);
            $saved++;
        }

        return response()->json(['success' => true, 'message' => "{$saved} location point(s) saved.", 'saved' => $saved]);
    }
}
