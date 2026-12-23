<?php

namespace App\Services;

use App\Models\CustomerComplaint;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use Illuminate\Support\Facades\DB;

/**
 * Raises a complaint to the next escalation level: records who it went to and why,
 * bumps the priority one step, writes the timeline entry and notifies the people involved.
 * Used by the "Escalate" button and by the complaints:escalate scheduled command.
 */
class ComplaintEscalationService
{
    private const PRIORITY_ORDER = ['low', 'medium', 'high', 'critical'];

    public function maxLevel(): int
    {
        return (int) config('service_sla.complaint_max_escalation_level', 3);
    }

    public function canEscalate(CustomerComplaint $complaint): bool
    {
        return $complaint->isOpen() && $complaint->escalation_level < $this->maxLevel();
    }

    /**
     * Default person for the next level: level 1 goes to an Admin, higher levels to a Super Admin.
     * Falls back to any active office staff member who is not already handling it.
     */
    public function defaultTarget(CustomerComplaint $complaint): ?Staff
    {
        $level = $complaint->escalation_level + 1;
        $roles = $level === 1 ? ['Admin', 'Super Admin'] : ['Super Admin', 'Admin'];
        // Escalate above the person handling it; the same manager may own several levels.
        $skip = array_filter([$complaint->assigned_to]);

        foreach ($roles as $role) {
            $id = DB::table('model_has_roles as mr')
                ->join('roles as r', 'r.id', '=', 'mr.role_id')
                ->join('staff as s', 's.id', '=', 'mr.model_id')
                ->where('mr.model_type', Staff::class)->where('r.name', $role)
                ->whereNull('s.deleted_at')->where('s.status', 'active')
                ->whereNotIn('s.id', $skip ?: [0])
                ->orderBy('s.id')->value('s.id');
            if ($id) {
                return Staff::find($id);
            }
        }

        return Staff::where('status', 'active')
            ->whereNotIn('staff_role', config('service_sla.alert_excluded_roles', []))
            ->whereNotIn('id', $skip ?: [0])->orderBy('id')->first();
    }

    public function escalate(CustomerComplaint $complaint, ?Staff $to, string $reason, ?int $actorId = null): CustomerComplaint
    {
        $to ??= $this->defaultTarget($complaint);
        $oldPriority = $complaint->priority;
        $idx = array_search($complaint->priority, self::PRIORITY_ORDER, true);
        $newPriority = self::PRIORITY_ORDER[min(($idx === false ? 1 : $idx) + 1, count(self::PRIORITY_ORDER) - 1)];

        DB::transaction(function () use ($complaint, $to, $reason, $actorId, $oldPriority, $newPriority) {
            $complaint->escalation_level = min($complaint->escalation_level + 1, $this->maxLevel());
            $complaint->escalated_to = $to?->id;
            $complaint->escalated_at = now();
            $complaint->escalation_reason = $reason;
            $complaint->priority = $newPriority;
            if ($complaint->status === 'on_hold') {
                $complaint->status = 'in_progress';
            }
            $complaint->save();

            $label = CustomerComplaint::ESCALATION_LEVELS[$complaint->escalation_level] ?? 'Level '.$complaint->escalation_level;
            $note = "Escalated to {$label}".($to ? ' ('.trim($to->first_name.' '.$to->last_name).')' : '').". Reason: {$reason}";
            if ($oldPriority !== $newPriority) {
                $note .= "\nPriority raised from ".CustomerComplaint::PRIORITIES[$oldPriority].' to '.CustomerComplaint::PRIORITIES[$newPriority].'.';
            }

            $complaint->updates()->create([
                'staff_id' => $actorId,
                'type' => 'escalation',
                'note' => $note,
            ]);
        });

        $this->notify($complaint, $to, $reason);

        return $complaint;
    }

    private function notify(CustomerComplaint $complaint, ?Staff $to, string $reason): void
    {
        $level = CustomerComplaint::ESCALATION_LEVELS[$complaint->escalation_level] ?? 'Level '.$complaint->escalation_level;
        $recipients = collect([$to?->id, $complaint->assigned_to])->filter()->unique();

        foreach ($recipients as $id) {
            try {
                Staff::find($id)?->notify(new CrmActivityNotification([
                    'title' => 'Complaint Escalated',
                    'message' => "Complaint {$complaint->complaint_no} ({$complaint->subject}) was escalated to {$level}. {$reason}",
                    'category' => 'complaint',
                    'route_name' => 'complaints.show',
                    'url' => route('complaints.show', $complaint),
                    'created_at' => now()->toIso8601String(),
                ]));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
