<?php

namespace App\Console\Commands;

use App\Models\CustomerComplaint;
use App\Services\ComplaintEscalationService;
use Illuminate\Console\Command;

/** Escalates open complaints that have passed their resolution time for their priority. */
class ComplaintEscalationCommand extends Command
{
    protected $signature = 'complaints:escalate';

    protected $description = 'Auto-escalate open customer complaints that are past their resolution time';

    public function handle(ComplaintEscalationService $service): int
    {
        $count = 0;

        CustomerComplaint::whereIn('status', CustomerComplaint::OPEN_STATUSES)
            ->where('escalation_level', '<', $service->maxLevel())
            ->with('updates')
            ->orderBy('created_at')
            ->get()
            ->each(function (CustomerComplaint $complaint) use ($service, &$count) {
                $due = $complaint->escalationDueAt();
                if ($due->isFuture()) {
                    return;
                }

                $hours = $complaint->resolutionHours();
                $service->escalate($complaint, null, "Not resolved within {$hours}h for ".CustomerComplaint::PRIORITIES[$complaint->priority].' priority (auto-escalated).');
                $this->line("Escalated {$complaint->complaint_no} to level {$complaint->escalation_level}");
                $count++;
            });

        $this->info("Escalated {$count} complaint(s).");

        return self::SUCCESS;
    }
}
