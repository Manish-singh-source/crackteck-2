<?php

namespace App\Services;

use App\Models\ServiceRequest;
use App\Models\ServiceRequestClosureRequest as Closure;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancel / close of service requests with maker-checker authorisation:
 * any staff member raises a request, an authorised approver (not the requester) decides.
 */
class CaseClosureService
{
    private const INACTIVE = ['inactive', 'Inactive', 'blocked', 'suspended', 'terminated', 'resigned'];

    /** Statuses from which a case can no longer be cancelled / closed. */
    public const FINAL_STATUSES = ['cancelled', 'closed'];

    public function isApprover(?Staff $staff): bool
    {
        if (! $staff || in_array($staff->status, self::INACTIVE, true)) {
            return false;
        }

        $ids = config('case_closure.approver_staff_ids', []);

        return $ids
            ? in_array((int) $staff->id, $ids, true)
            : in_array($staff->staff_role, config('case_closure.approver_roles', []), true);
    }

    /** Why this staff member may not decide this request, or null if they may. */
    public function denialReason(?Staff $staff, Closure $closure): ?string
    {
        if (! $this->isApprover($staff)) {
            return 'You are not authorised to approve cancel/close requests.';
        }
        if (! config('case_closure.allow_self_approval') && (int) $closure->requested_by === (int) $staff->id) {
            return 'You cannot approve or reject a request you raised yourself. Another approver must decide.';
        }

        return null;
    }

    public function approvers(): Collection
    {
        return Staff::query()
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', self::INACTIVE))
            ->get()
            ->filter(fn (Staff $s) => $this->isApprover($s))
            ->values();
    }

    public function raise(ServiceRequest $sr, string $type, string $category, string $reason, Staff $by): Closure
    {
        if (in_array($sr->status, self::FINAL_STATUSES, true)) {
            throw ValidationException::withMessages(['service_request_id' => 'This case is already '.$sr->status.'.']);
        }
        if ($type === 'cancel' && $sr->status === 'completed') {
            throw ValidationException::withMessages(['type' => 'A completed case cannot be cancelled. Raise a close request instead.']);
        }
        if (Closure::where('service_request_id', $sr->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['service_request_id' => 'This case already has a pending cancel/close request.']);
        }

        $closure = Closure::create([
            'service_request_id' => $sr->id,
            'type' => $type,
            'reason_category' => $category,
            'reason' => $reason,
            'previous_status' => $sr->status,
            'status' => 'pending',
            'requested_by' => $by->id,
        ]);

        $this->notify(
            $this->approvers()->reject(fn ($s) => (int) $s->id === (int) $by->id),
            ucfirst($type).' Request: Approval Needed',
            trim($by->first_name.' '.$by->last_name)." requested to {$type} case #{$sr->request_id}: {$closure->reason_label}.",
        );

        return $closure;
    }

    public function approve(Closure $closure, Staff $by, ?string $remarks): Closure
    {
        $this->authorizeDecision($closure, $by);

        DB::transaction(function () use ($closure, $by, $remarks) {
            $sr = ServiceRequest::lockForUpdate()->findOrFail($closure->service_request_id);
            if (in_array($sr->status, self::FINAL_STATUSES, true)) {
                throw ValidationException::withMessages(['request' => 'The case is already '.$sr->status.'.']);
            }
            // Store the status at approval time, in case it moved on since the request was raised.
            $closure->previous_status = $sr->status;
            $sr->status = $closure->target_status;
            $sr->save();

            $closure->fill(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_remarks' => $remarks])->save();
        });

        $this->notifyRequester($closure, 'approved', $by, $remarks);

        return $closure;
    }

    public function reject(Closure $closure, Staff $by, string $remarks): Closure
    {
        $this->authorizeDecision($closure, $by);
        $closure->fill(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_remarks' => $remarks])->save();
        $this->notifyRequester($closure, 'rejected', $by, $remarks);

        return $closure;
    }

    /** The requester (or an approver) can withdraw a pending request. */
    public function withdraw(Closure $closure, Staff $by): Closure
    {
        $this->ensurePending($closure);
        if ((int) $closure->requested_by !== (int) $by->id && ! $this->isApprover($by)) {
            throw new AuthorizationException('Only the person who raised this request or an approver can withdraw it.');
        }
        $closure->fill(['status' => 'withdrawn', 'decided_by' => $by->id, 'decided_at' => now()])->save();

        return $closure;
    }

    /** Approver reopens a cancelled/closed case: restores the status it had before. */
    public function reopen(Closure $closure, Staff $by, string $remarks): Closure
    {
        if (! $this->isApprover($by)) {
            throw new AuthorizationException('You are not authorised to reopen cases.');
        }
        if ($closure->status !== 'approved') {
            throw ValidationException::withMessages(['request' => 'Only an approved cancel/close can be reopened.']);
        }

        DB::transaction(function () use ($closure, $by, $remarks) {
            $sr = ServiceRequest::lockForUpdate()->findOrFail($closure->service_request_id);
            if ($sr->status !== $closure->target_status) {
                throw ValidationException::withMessages(['request' => 'The case status has changed since it was '.$closure->target_status.'; it cannot be reopened from here.']);
            }
            $sr->status = $closure->previous_status ?: 'pending';
            $sr->save();
            $closure->fill(['status' => 'reversed', 'reversed_by' => $by->id, 'reversed_at' => now(), 'reversal_remarks' => $remarks])->save();
        });

        $this->notifyRequester($closure, 'reopened', $by, $remarks);

        return $closure;
    }

    private function authorizeDecision(Closure $closure, Staff $by): void
    {
        $this->ensurePending($closure);
        if ($reason = $this->denialReason($by, $closure)) {
            throw new AuthorizationException($reason);
        }
    }

    private function ensurePending(Closure $closure): void
    {
        if ($closure->status !== 'pending') {
            throw ValidationException::withMessages(['request' => 'This request has already been '.strtolower(Closure::STATUSES[$closure->status] ?? $closure->status).'.']);
        }
    }

    private function notifyRequester(Closure $closure, string $what, Staff $by, ?string $remarks): void
    {
        $requester = $closure->requester;
        if (! $requester || (int) $requester->id === (int) $by->id) {
            return;
        }
        $sr = $closure->serviceRequest;
        $this->notify(
            collect([$requester]),
            "{$closure->type_label} Request ".ucfirst($what),
            "Your request to {$closure->type} case #{$sr?->request_id} was {$what} by ".trim($by->first_name.' '.$by->last_name).($remarks ? ": {$remarks}" : '.'),
        );
    }

    private function notify(Collection $staff, string $title, string $message): void
    {
        try {
            $payload = [
                'title' => $title,
                'message' => $message,
                'category' => 'case_closure',
                'route_name' => 'case-closure.index',
                'url' => route('case-closure.index'),
                'created_at' => now()->toIso8601String(),
            ];
            $staff->each(fn (Staff $s) => $s->notify(new CrmActivityNotification($payload)));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
