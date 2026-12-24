<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Row 203: depreciation by financial year (April–March), pro-rata by days in the first year.
 *  SLM: (cost − salvage) / useful life per year.
 *  WDV: opening book value × rate per year, never below salvage.
 * Depreciation stops at disposal; the disposal year is pro-rated to the disposal date.
 */
class DepreciationService
{
    /** @return array<int, array{fy:string, from:Carbon, to:Carbon, opening:float, depreciation:float, closing:float}> */
    public function schedule(object $asset, ?Carbon $until = null): array
    {
        $cost = (float) $asset->purchase_cost;
        $salvage = min((float) $asset->salvage_value, $cost);
        $start = Carbon::parse($asset->purchase_date)->startOfDay();
        $end = $asset->disposed_on ? Carbon::parse($asset->disposed_on)->endOfDay() : null;
        $until = ($until ?? today()->endOfDay());
        if ($end && $end->lt($until)) {
            $until = $end;
        }

        $method = $asset->depreciation_method;
        $life = max(1, (int) ($asset->useful_life_years ?: 5));
        $rate = (float) ($asset->wdv_rate ?: 0);
        $annualSlm = ($cost - $salvage) / $life;

        $rows = [];
        $book = $cost;
        $fyStart = $this->fyStart($start);
        while ($fyStart->lte($until) && count($rows) < 60) {
            $fyEnd = $fyStart->copy()->addYear()->subDay()->endOfDay();
            $from = $start->gt($fyStart) ? $start->copy() : $fyStart->copy();
            $to = $fyEnd->lt($until) ? $fyEnd->copy() : $until->copy();
            $daysInFy = $fyStart->diffInDays($fyEnd->copy()->startOfDay()) + 1;
            $days = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;
            $fraction = max(0, min(1, $days / $daysInFy));

            $dep = $method === 'wdv' ? $book * $rate / 100 * $fraction : $annualSlm * $fraction;
            $dep = round(max(0, min($dep, $book - $salvage)), 2);

            $rows[] = [
                'fy' => 'FY '.$fyStart->format('Y').'-'.$fyEnd->format('y'),
                'from' => $from, 'to' => $to,
                'opening' => round($book, 2), 'depreciation' => $dep, 'closing' => round($book - $dep, 2),
                'partial' => $fraction < 0.999,
            ];
            $book -= $dep;
            if ($book <= $salvage + 0.005 && $method === 'slm') {
                break;
            }
            $fyStart->addYear();
        }

        return $rows;
    }

    /** Book value today (or at disposal) and depreciation charged so far / in the current FY. */
    public function summary(object $asset): array
    {
        $rows = $this->schedule($asset);
        $currentFy = 'FY '.$this->fyStart(today())->format('Y').'-'.$this->fyStart(today())->addYear()->format('y');
        $book = $rows ? end($rows)['closing'] : (float) $asset->purchase_cost;

        return [
            'book_value' => round($book, 2),
            'accumulated' => round(array_sum(array_column($rows, 'depreciation')), 2),
            'this_year' => round(collect($rows)->firstWhere('fy', $currentFy)['depreciation'] ?? 0, 2),
            'gain_loss' => $asset->status === 'disposed' && $asset->disposal_value !== null ? round((float) $asset->disposal_value - $book, 2) : null,
        ];
    }

    public function fyStart(Carbon $date): Carbon
    {
        $year = $date->month >= 4 ? $date->year : $date->year - 1;

        return Carbon::create($year, 4, 1)->startOfDay();
    }
}
