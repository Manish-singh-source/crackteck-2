<?php

namespace App\Services;

use App\Models\Amc;
use App\Models\AmcChangeLog;
use App\Models\AmcPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes to an AMC after it was signed:
 *  - add a device to the contract (optionally billed),
 *  - upgrade to a bigger plan (price difference billed, extra visits scheduled),
 *  - renew for a new term (new contract, devices carried over, visits scheduled, billed).
 */
class AmcLifecycleService
{
    public function addDevice(Amc $amc, array $device, float $charge, int $staffId): void
    {
        $this->assertActive($amc);

        DB::transaction(function () use ($amc, $device, $charge, $staffId) {
            $amc->amcProducts()->create($device + ['status' => 'active']);
            $this->bill($amc, $charge);
            $this->log($amc, 'device_added', 'Added '.$device['name'].($device['model_no'] ? ' ('.$device['model_no'].')' : '').' to the contract.', $charge, $staffId);
        });
    }

    public function upgrade(Amc $amc, AmcPlan $plan, int $staffId): float
    {
        $this->assertActive($amc);
        $current = $amc->amcPlan;
        if (! $current || (int) $plan->id === (int) $current->id) {
            throw ValidationException::withMessages(['amc_plan_id' => 'Choose a different plan to upgrade to.']);
        }
        if ((float) $plan->total_cost < (float) $current->total_cost || (int) $plan->total_visits < (int) $current->total_visits) {
            throw ValidationException::withMessages(['amc_plan_id' => 'An upgrade must be a plan with at least the same price and visits ('.$current->plan_name.': ₹'.number_format((float) $current->total_cost, 2).', '.$current->total_visits.' visits).']);
        }

        $difference = round((float) $plan->total_cost - (float) $current->total_cost, 2);
        $billedBefore = $this->billed($amc);
        $extraVisits = (int) $plan->total_visits - (int) $current->total_visits;

        DB::transaction(function () use ($amc, $plan, $current, $difference, $extraVisits, $billedBefore, $staffId) {
            $amc->update(['amc_plan_id' => $plan->id]);
            $amc->load('amcPlan');

            // Spread the extra visits over the remaining contract period.
            if ($extraVisits > 0) {
                $end = $amc->contractEnd() ?? now()->addMonths((int) $plan->duration);
                $start = now()->addDays(5);
                $gapDays = max(1, (int) floor($start->diffInDays($end) / ($extraVisits + 1)));
                $next = (int) $amc->amcScheduleMeetings()->max('visits_count');
                for ($i = 1; $i <= $extraVisits; $i++) {
                    $amc->amcScheduleMeetings()->create([
                        'amc_id' => $amc->id,
                        'scheduled_at' => $start->copy()->addDays($gapDays * $i),
                        'visits_count' => $next + $i,
                        'status' => 'scheduled',
                    ]);
                }
            }

            $this->bill($amc, $difference, $billedBefore);
            $this->log($amc, 'upgraded', "Upgraded from {$current->plan_name} to {$plan->plan_name}".($extraVisits > 0 ? "; {$extraVisits} extra visit(s) scheduled" : '').'.', $difference, $staffId);
        });

        return $difference;
    }

    public function renew(Amc $amc, AmcPlan $plan, ?string $startDate, int $staffId): Amc
    {
        if ($amc->renewed_to_id) {
            throw ValidationException::withMessages(['renew' => 'This AMC was already renewed.']);
        }

        // New term starts the day after the current one ends (or the chosen date).
        $start = $startDate ? Carbon::parse($startDate)->startOfDay() : (($amc->contractEnd()?->copy()->addDay()) ?? now()->startOfDay());

        // A renewal must not overlap the running term, or the customer is billed twice for the same days.
        // (A plan change mid-term is an upgrade, not a renewal.)
        $currentEnd = $amc->contractEnd();
        if ($currentEnd && $start->lte($currentEnd)) {
            throw ValidationException::withMessages(['renew' => 'The renewal must start after the current term ends ('.$currentEnd->format('d M Y').'). Choose '.$currentEnd->copy()->addDay()->format('d M Y').' or later, or use Upgrade to change the plan now.']);
        }

        return DB::transaction(function () use ($amc, $plan, $start, $staffId) {
            $new = Amc::create([
                'request_id' => 'SR-'.uniqid(),
                'service_type' => $amc->service_type ?: 'amc',
                'amc_type' => $amc->amc_type,
                'customer_id' => $amc->customer_id,
                'customer_address_id' => $amc->customer_address_id,
                'amc_plan_id' => $plan->id,
                'renewed_from_id' => $amc->id,
                'request_date' => $start->toDateString(),
                'request_source' => 'system', // renewal (renewed_from_id is set)
                'status' => 'active',
                'payment_status' => (float) $plan->total_cost > 0 ? 'pending' : 'paid',
                'payment_amount' => (int) round((float) $plan->total_cost),
                'created_by' => $staffId,
            ]);

            foreach ($amc->amcProducts as $device) {
                $new->amcProducts()->create(collect($device->getAttributes())->only([
                    'name', 'type', 'model_no', 'mac_address', 'sku', 'hsn', 'purchase_date', 'brand', 'images', 'description',
                ])->all() + ['status' => 'active']);
            }

            $gap = max(1, (int) floor((int) $plan->duration / max(1, (int) $plan->total_visits)));
            for ($i = 1; $i <= (int) $plan->total_visits; $i++) {
                $new->amcScheduleMeetings()->create([
                    'amc_id' => $new->id,
                    'scheduled_at' => $start->copy()->addMonths($gap * ($i - 1))->addDays(5),
                    'visits_count' => $i,
                    'status' => 'scheduled',
                ]);
            }

            $amc->update(['renewed_to_id' => $new->id]);
            $this->log($amc, 'renewed', "Renewed as {$new->request_id} on the {$plan->plan_name} plan from ".$start->format('d M Y').'.', (float) $plan->total_cost, $staffId);
            $this->log($new, 'renewed', "Renewal of {$amc->request_id}.", (float) $plan->total_cost, $staffId);

            return $new;
        });
    }

    private function assertActive(Amc $amc): void
    {
        if ($amc->status !== 'active') {
            throw ValidationException::withMessages(['amc' => 'Only an active AMC can be changed (status: '.$amc->status.').']);
        }
        if ($amc->renewalState() === 'expired') {
            throw ValidationException::withMessages(['amc' => 'This AMC has expired. Renew it instead.']);
        }
    }

    /** What the contract is billed at: the stored amount, or the plan price when none was stored. */
    public function billed(Amc $amc): float
    {
        return (float) $amc->payment_amount ?: (float) ($amc->amcPlan?->total_cost ?? 0);
    }

    /** Add an amount to what the customer owes for this contract. */
    private function bill(Amc $amc, float $amount, ?float $base = null): void
    {
        if ($amount <= 0) {
            return;
        }
        $amc->update([
            'payment_amount' => (int) round(($base ?? $this->billed($amc)) + $amount),
            'payment_status' => 'pending',
        ]);
    }

    private function log(Amc $amc, string $action, string $details, float $amount, int $staffId): void
    {
        AmcChangeLog::create(['amc_id' => $amc->id, 'action' => $action, 'details' => $details, 'amount' => max(0, $amount), 'staff_id' => $staffId]);
    }
}
