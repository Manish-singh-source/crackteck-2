<?php

namespace App\Services;

use App\Models\Amc;
use App\Models\AmcChangeLog;
use App\Models\AmcPlan;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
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
    public const RENEWABLE = ['active', 'completed', 'expired'];

    /** Visits whose engineer has not started yet: their case still takes new devices. */
    private const CASE_NOT_STARTED = ['pending', 'assigned_engineer'];

    /** @return string|null number of the invoice raised for the charge, when the contract was already invoiced */
    public function addDevice(Amc $amc, array $device, float $charge, int $staffId): ?string
    {
        return DB::transaction(function () use ($amc, $device, $charge, $staffId) {
            $amc = $this->locked($amc);
            $this->assertActive($amc);
            foreach (['sku' => 'serial / SKU', 'mac_address' => 'MAC address'] as $field => $label) {
                if (filled($device[$field] ?? null) && ($same = $amc->amcProducts()->where($field, $device[$field])->first())) {
                    throw ValidationException::withMessages(['name' => "{$same->name} with {$label} {$device[$field]} is already on this AMC."]);
                }
            }
            $amc->amcProducts()->create($device + ['status' => 'active']);
            $cases = ServiceRequest::whereIn('id', $amc->amcScheduleMeetings()->where('status', 'scheduled')->whereNotNull('service_request_id')->select('service_request_id'))->whereIn('status', self::CASE_NOT_STARTED)->pluck('id');
            foreach ($cases as $caseId) {
                ServiceRequestProduct::create(collect($device)->only(['name', 'type', 'model_no', 'sku', 'purchase_date', 'brand'])->all() + ['service_requests_id' => $caseId, 'description' => 'AMC maintenance visit (device added later)', 'service_charge' => '0', 'status' => 'pending']);
            }
            $this->bill($amc, $charge);
            $this->log($amc, 'device_added', 'Added '.$device['name'].($device['model_no'] ? ' ('.$device['model_no'].')' : '').' to the contract.', $charge, $staffId);

            return app(AmcInvoiceService::class)->billAddition($amc, $staffId);
        });
    }

    /** @return array{0:float,1:string|null} price difference and the invoice raised for it */
    public function upgrade(Amc $amc, AmcPlan $plan, int $staffId): array
    {
        return DB::transaction(fn () => $this->upgradeLocked($this->locked($amc), $plan, $staffId));
    }

    private function upgradeLocked(Amc $amc, AmcPlan $plan, int $staffId): array
    {
        $this->assertActive($amc);
        $current = $amc->amcPlan;
        if (! $current || (int) $plan->id === (int) $current->id) {
            throw ValidationException::withMessages(['amc_plan_id' => 'Choose a different plan to upgrade to.']);
        }
        if ((float) $plan->total_cost < (float) $current->total_cost || (int) $plan->total_visits < (int) $current->total_visits || (int) $plan->duration < (int) $current->duration) {
            throw ValidationException::withMessages(['amc_plan_id' => 'An upgrade must be a plan with at least the same price, visits and duration ('.$current->plan_name.': ₹'.number_format((float) $current->total_cost, 2).', '.$current->total_visits.' visits, '.$current->duration.' months).']);
        }

        $difference = round((float) $plan->total_cost - (float) $current->total_cost, 2);
        $billedBefore = $this->billed($amc);
        $extraVisits = (int) $plan->total_visits - (int) $current->total_visits;

        $amc->update(['amc_plan_id' => $plan->id]);
        $amc->load('amcPlan');

        // Spread the extra visits over the remaining contract period.
        if ($extraVisits > 0) {
            $end = $amc->contractEnd() ?? now()->addMonths((int) $plan->duration);
            $from = now()->startOfDay()->max($amc->contractStart() ?? now())->min($end);
            $gapDays = $from->diffInDays($end) / ($extraVisits + 1);
            $next = (int) $amc->amcScheduleMeetings()->max('visits_count');
            for ($i = 1; $i <= $extraVisits; $i++) {
                $amc->amcScheduleMeetings()->create([
                    'amc_id' => $amc->id,
                    'scheduled_at' => $from->copy()->addDays((int) round($gapDays * $i)),
                    'visits_count' => $next + $i,
                    'status' => 'scheduled',
                ]);
            }
        }

        $this->bill($amc, $difference, $billedBefore);
        $this->log($amc, 'upgraded', "Upgraded from {$current->plan_name} to {$plan->plan_name}".($extraVisits > 0 ? "; {$extraVisits} extra visit(s) scheduled" : '').'.', $difference, $staffId);

        return [$difference, app(AmcInvoiceService::class)->billAddition($amc, $staffId)];
    }

    public function renew(Amc $amc, AmcPlan $plan, ?string $startDate, int $staffId): Amc
    {
        return DB::transaction(fn () => $this->renewLocked($this->locked($amc), $plan, $startDate, $staffId));
    }

    private function renewLocked(Amc $amc, AmcPlan $plan, ?string $startDate, int $staffId): Amc
    {
        if ($amc->renewed_to_id) {
            throw ValidationException::withMessages(['renew' => 'This AMC was already renewed.']);
        }
        if (! in_array($amc->status, self::RENEWABLE, true)) {
            throw ValidationException::withMessages(['renew' => 'A '.$amc->status.' AMC cannot be renewed.']);
        }

        // New term starts the day after the current one ends (or the chosen date).
        $start = $startDate ? Carbon::parse($startDate)->startOfDay() : (($amc->contractEnd()?->copy()->addDay()) ?? now()->startOfDay());

        // A renewal must not overlap the running term, or the customer is billed twice for the same days.
        // (A plan change mid-term is an upgrade, not a renewal.)
        $currentEnd = $amc->contractEnd();
        if ($currentEnd && $start->lte($currentEnd)) {
            throw ValidationException::withMessages(['renew' => 'The renewal must start after the current term ends ('.$currentEnd->format('d M Y').'). Choose '.$currentEnd->copy()->addDay()->format('d M Y').' or later, or use Upgrade to change the plan now.']);
        }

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
                'name', 'type', 'model_no', 'mac_address', 'sku', 'hsn', 'purchase_date', 'brand', 'description',
                'barcode', // the label on the device stays valid
            ])->all() + ['images' => $device->images, 'status' => 'active']);
        }

        $new->setRelation('amcPlan', $plan);
        foreach (AmcSchedule::dates($start->copy()->addDays(5), (int) $plan->duration, max(1, (int) $plan->total_visits), $new->contractEnd()) as $i => $date) {
            $new->amcScheduleMeetings()->create(['amc_id' => $new->id, 'scheduled_at' => $date, 'visits_count' => $i + 1, 'status' => 'scheduled']);
        }

        $amc->update(['renewed_to_id' => $new->id]);
        $this->log($amc, 'renewed', "Renewed as {$new->request_id} on the {$plan->plan_name} plan from ".$start->format('d M Y').'.', (float) $plan->total_cost, $staffId);
        $this->log($new, 'renewed', "Renewal of {$amc->request_id}.", (float) $plan->total_cost, $staffId);

        return $new;
    }

    /** The current record, so two people (or a double click) cannot change the same contract at once. */
    private function locked(Amc $amc): Amc
    {
        return Amc::with('amcPlan')->whereKey($amc->id)->lockForUpdate()->firstOrFail();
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
        return (float) $amc->payment_amount ?: round((float) ($amc->amcPlan?->total_cost ?? 0));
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
