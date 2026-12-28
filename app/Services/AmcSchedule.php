<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/** Dates of the maintenance visits of an AMC, spread evenly and never after the contract ends. */
class AmcSchedule
{
    /**
     * $visits dates starting on $first, one every $months / $visits months (12 months, 4 visits: every quarter).
     *
     * @return array<int,Carbon>
     */
    public static function dates(\DateTimeInterface $first, int $months, int $visits, ?\DateTimeInterface $end = null): array
    {
        $first = Carbon::instance($first)->copy();
        $end = $end ? Carbon::instance($end)->copy()->endOfDay() : null;
        $dates = [];
        for ($i = 0; $i < $visits; $i++) {
            $offset = max(1, $months) * $i / $visits;
            $dates[] = $first->copy()->addMonthsNoOverflow((int) $offset)->addDays((int) round(($offset - (int) $offset) * 30));
        }
        if ($end && $dates && end($dates)->gt($end)) {
            // A late first visit: share the days that are left. A few days over only moves the last visit.
            $late = end($dates)->diffInDays($end, true) > 5;
            $step = $late ? max(0, $first->diffInDays($end, false)) / $visits : 0;
            foreach ($dates as $i => $date) {
                $dates[$i] = $late ? $first->copy()->addDays((int) floor($step * $i)) : ($date->gt($end) ? $end->copy()->startOfDay() : $date);
            }
        }

        return $dates;
    }

    /** Same, for contracts whose first visit is one interval after the start. */
    public static function datesAfter(\DateTimeInterface $start, int $months, int $visits, ?\DateTimeInterface $end = null): array
    {
        $first = self::dates($start, $months, max(1, $visits))[1] ?? Carbon::instance($start)->copy()->addMonthsNoOverflow(max(1, $months));

        return self::dates($first, $months, $visits, $end);
    }
}
