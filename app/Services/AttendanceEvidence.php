<?php

namespace App\Services;

use App\Models\StaffAttendance;
use Illuminate\Http\Request;

/** GPS position and photo sent with an app punch-in / punch-out. Both are optional. */
class AttendanceEvidence
{
    public const RULES = [
        'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
        'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
        'photo' => 'nullable|image|mimes:jpeg,jpg,png|max:8192',
    ];

    /** @param  'check_in'|'check_out'  $punch */
    public static function save(?StaffAttendance $record, Request $request, string $punch): void
    {
        if (! $record) {
            return;
        }
        // The register keeps the first punch-in of the day, so its evidence is kept too.
        if ($punch === 'check_in' && ($record->check_in_latitude !== null || $record->check_in_photo)) {
            return;
        }

        $values = [
            "{$punch}_latitude" => $request->input('latitude'),
            "{$punch}_longitude" => $request->input('longitude'),
            "{$punch}_photo" => $request->file('photo')?->store('attendance', 'public'),
        ];
        $record->forceFill($values)->save();
    }
}
