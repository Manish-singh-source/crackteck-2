<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\StaffAttendance;
use Carbon\Carbon;

/**
 * Records app check-ins / check-outs into staff_attendances (one row per staff per day).
 * Several sessions in a day are added up; the first check-in and last check-out are kept.
 */
class StaffAttendanceService
{
    /** Less than this many worked minutes in a day counts as a half day. */
    public const HALF_DAY_MINUTES = 240;

    public function checkIn(Staff $staff, ?Carbon $at = null): StaffAttendance
    {
        $at ??= now();

        $record = StaffAttendance::firstOrNew(['staff_id' => $staff->id, 'attendance_date' => $at->toDateString()]);
        if (! $record->exists) {
            $record->source = 'app';
            $record->status = 'present';
        }
        $record->check_in ??= $at;
        $record->session_started_at ??= $at;
        // A day marked absent by the admin becomes present once the staff member actually checks in.
        if ($record->status === 'absent') {
            $record->status = 'present';
        }
        $record->save();

        return $record;
    }

    public function checkOut(Staff $staff, ?Carbon $at = null): ?StaffAttendance
    {
        $at ??= now();

        // The open session may have started on an earlier day (overnight shift).
        $record = StaffAttendance::where('staff_id', $staff->id)
            ->whereNotNull('session_started_at')
            ->latest('attendance_date')
            ->first();

        if (! $record) {
            return null;
        }

        $record->working_minutes += max(0, (int) $record->session_started_at->diffInMinutes($at));
        $record->session_started_at = null;
        $record->check_out = $at;

        // Only adjust automatically when the admin has not set a special status.
        if (in_array($record->status, ['present', 'half_day'], true)) {
            $record->status = $record->working_minutes < self::HALF_DAY_MINUTES ? 'half_day' : 'present';
        }
        $record->save();

        return $record;
    }
}
