<?php

namespace App\Services;

use App\Models\Amc;
use App\Models\AmcChangeRequest;
use App\Models\AmcPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff quotes a change request; the customer's approval applies it through AmcLifecycleService. */
class AmcChangeRequestService
{
    public function __construct(private AmcLifecycleService $lifecycle) {}

    /** Price of the change. Upgrades and extensions follow the plan price; an added device is priced by staff. */
    public function price(AmcChangeRequest $change, ?AmcPlan $plan, ?float $deviceCharge): float
    {
        return match ($change->type) {
            'upgrade' => max(0, round((float) $plan->total_cost - (float) ($change->amc->amcPlan?->total_cost ?? 0), 2)),
            'extension' => round((float) $plan->total_cost, 2),
            default => round((float) $deviceCharge, 2),
        };
    }

    public function quote(AmcChangeRequest $change, ?int $planId, ?float $deviceCharge, ?string $note, int $staffId): void
    {
        $this->expect($change, ['requested', 'quoted']);
        $plan = $change->type === 'add_device' ? null : AmcPlan::find($planId ?: $change->amc_plan_id);
        if ($change->type !== 'add_device' && ! $plan) {
            $this->refuse('Choose the AMC plan to quote.');
        }
        $change->update([
            'amc_plan_id' => $plan?->id,
            'quoted_amount' => $this->price($change, $plan, $deviceCharge),
            'staff_note' => $note,
            'status' => 'quoted',
            'quoted_by' => $staffId,
            'quoted_at' => now(),
        ]);
        CustomerNotifier::send($change->customer_id, 'AMC quotation ready', "Your request {$change->request_number} has been quoted at Rs. ".number_format((float) $change->quoted_amount, 2).'. Open the AMC to approve it.', 'amc', ['amc_id' => $change->amc_id]);
    }

    public function reject(AmcChangeRequest $change, string $note): void
    {
        $this->expect($change, ['requested', 'quoted']);
        $change->update(['status' => 'rejected', 'staff_note' => $note, 'decided_at' => now()]);
        CustomerNotifier::send($change->customer_id, 'AMC request not accepted', "Request {$change->request_number}: {$note}", 'amc', ['amc_id' => $change->amc_id]);
    }

    public function decline(AmcChangeRequest $change): void
    {
        $this->expect($change, ['requested', 'quoted']);
        $change->update(['status' => 'declined', 'decided_at' => now()]);
    }

    public function approve(AmcChangeRequest $change): AmcChangeRequest
    {
        return DB::transaction(function () use ($change) {
            $change = AmcChangeRequest::whereKey($change->id)->lockForUpdate()->firstOrFail();
            $this->expect($change, ['quoted']);
            $amc = Amc::with(['amcPlan', 'amcProducts'])->findOrFail($change->amc_id);
            $result = $amc;

            if ($change->type === 'add_device') {
                $this->lifecycle->addDevice($amc, (array) $change->device + ['model_no' => null], (float) $change->quoted_amount, (int) $change->quoted_by);
            } else {
                // The plan's price may have changed since the quote: never charge something the customer did not see.
                if (abs($this->price($change, $change->plan, null) - (float) $change->quoted_amount) > 0.5) {
                    $this->refuse('The plan price changed since this quotation. Please ask for a new one.');
                }
                if ($change->type === 'upgrade') {
                    $this->lifecycle->upgrade($amc, $change->plan, (int) $change->quoted_by);
                } else {
                    $result = $this->lifecycle->renew($amc, $change->plan, null, (int) $change->quoted_by);
                    if ($this->lifecycle->billed($result) > 0) { // a free plan has nothing to invoice
                        app(AmcInvoiceService::class)->generate($result, (int) $change->quoted_by);
                    }
                }
            }

            $change->update(['status' => 'applied', 'decided_at' => now(), 'result_amc_id' => $result->id]);

            return $change;
        });
    }

    private function expect(AmcChangeRequest $change, array $statuses): void
    {
        if (! in_array($change->status, $statuses, true)) {
            $this->refuse('This request is already '.strtolower(AmcChangeRequest::STATUSES[$change->status] ?? $change->status).'.');
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['change' => $message]);
    }
}
