<?php

namespace App\Services;

use App\Helpers\StatusUpdateHelper;
use App\Jobs\SendFcmNotification;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductReturn;
use App\Models\Staff;
use App\Notifications\CrmActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sending a repaired device back to the customer: delivery only, or delivery + reinstallation.
 *
 *   assigned -> accepted (app) -> picked -> delivered (OTP) -> [installation recorded] -> case completed
 */
class DeviceReturnService
{
    /** @param array{assigned_person_type: string, assigned_person_id: int, reinstallation?: bool, instructions?: ?string} $data */
    public function assign(ServiceRequestProductPickup $pickup, array $data, int $staffId): ServiceRequestProductReturn
    {
        $return = DB::transaction(fn () => $this->create($pickup, $data));
        $this->notifyAssigned($return, $staffId);

        return $return;
    }

    /** Hand the return to someone else, or change the type of work. The old assignment stays in the history. */
    public function change(ServiceRequestProductReturn $return, array $data, int $staffId): ServiceRequestProductReturn
    {
        $new = DB::transaction(function () use ($return, $data, $staffId) {
            $old = $this->close($return, 'Assignment changed', $staffId);

            return $this->create($old->pickup, $data);
        });

        if ((int) $return->assigned_person_id !== (int) $new->assigned_person_id) {
            $this->notifyCancelled($return, 'Assignment changed', $staffId);
        }
        $this->notifyAssigned($new, $staffId);

        return $new;
    }

    public function cancel(ServiceRequestProductReturn $return, string $reason, int $staffId): void
    {
        DB::transaction(fn () => $this->close($return, $reason, $staffId));
        $this->notifyCancelled($return, $reason, $staffId);
    }

    public function recordInstallation(ServiceRequestProductReturn $return, string $notes, int $staffId): ServiceRequestProductReturn
    {
        return DB::transaction(function () use ($return, $notes, $staffId) {
            $return = ServiceRequestProductReturn::lockForUpdate()->findOrFail($return->id);
            if (! $return->reinstallation) {
                $this->fail('This return is delivery only; no installation is needed.');
            }
            if ($return->status !== 'delivered') {
                $this->fail('Installation can be recorded once the device has been delivered.');
            }
            if ($return->installed_at) {
                $this->fail('The installation is already recorded.');
            }

            $return->update(['installation_notes' => $notes, 'installed_at' => now(), 'installed_by' => $staffId]);
            StatusUpdateHelper::checkAllStatusConditions($return->request_id);

            return $return;
        });
    }

    private function create(ServiceRequestProductPickup $pickup, array $data): ServiceRequestProductReturn
    {
        $pickup = ServiceRequestProductPickup::lockForUpdate()->findOrFail($pickup->id);
        $reinstallation = (bool) ($data['reinstallation'] ?? false);

        if (ServiceRequestProductReturn::where('pickups_id', $pickup->id)->where('status', '!=', 'cancelled')->exists()) {
            $this->fail('Return has already been assigned for this pickup.');
        }
        if ($pickup->status !== 'received') {
            $this->fail('Return can only be assigned when pickup status is received.');
        }
        if (ServiceRequestProduct::whereKey($pickup->product_id)->value('status') !== 'completed') {
            $this->fail('Return can only be assigned after the device has passed the quality check or been released.');
        }
        if ($reinstallation && $data['assigned_person_type'] !== 'engineer') {
            $this->fail('Reinstallation needs an engineer. Select an engineer, or choose delivery only.');
        }
        if (! Staff::whereKey($data['assigned_person_id'])->where('staff_role', $data['assigned_person_type'])->where('status', 'active')->exists()) {
            $this->fail('The selected person is not an active '.str_replace('_', ' ', $data['assigned_person_type']).'.');
        }

        $return = ServiceRequestProductReturn::create([
            'request_id' => $pickup->request_id,
            'product_id' => $pickup->product_id,
            'pickups_id' => $pickup->id,
            'assigned_person_type' => $data['assigned_person_type'],
            'assigned_person_id' => $data['assigned_person_id'],
            'reinstallation' => $reinstallation,
            'instructions' => ($data['instructions'] ?? null) ?: null,
            'status' => 'assigned',
            'assigned_at' => now(),
        ]);
        $pickup->update(['status' => 'returned', 'returned_at' => now()]);
        StatusUpdateHelper::checkAllStatusConditions($pickup->request_id);

        return $return;
    }

    private function close(ServiceRequestProductReturn $return, string $reason, int $staffId): ServiceRequestProductReturn
    {
        $return = ServiceRequestProductReturn::with('pickup')->lockForUpdate()->findOrFail($return->id);
        if (! $return->canBeChanged()) {
            $this->fail('This return can no longer be changed (status: '.$return->status.').');
        }

        $return->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
            'cancelled_by' => $staffId,
            'otp' => null,
            'otp_expiry' => null,
        ]);
        // The device is still at the service centre, so it can be assigned again.
        $return->pickup?->update(['status' => 'received', 'returned_at' => null]);

        return $return;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['return' => $message]);
    }

    private function notifyAssigned(ServiceRequestProductReturn $return, int $staffId): void
    {
        $this->notify($return, $return->reinstallation ? 'Delivery and reinstallation assigned' : 'Device return assigned',
            'has been assigned to you for '.$return->taskLabel().'.'.($return->instructions ? " Instructions: {$return->instructions}" : ''), 'return_assigned', $staffId);
    }

    private function notifyCancelled(ServiceRequestProductReturn $return, string $reason, int $staffId): void
    {
        $this->notify($return, 'Device return cancelled', "is no longer assigned to you. Reason: {$reason}", 'return_cancelled', $staffId);
    }

    /** Panel notification and app push for the assigned person. A failure never blocks the assignment. */
    private function notify(ServiceRequestProductReturn $return, string $title, string $text, string $type, int $staffId): void
    {
        if (! $return->assigned_person_id || (int) $return->assigned_person_id === $staffId) {
            return;
        }
        try {
            $case = $return->serviceRequest;
            $route = $case?->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request';
            $message = ($return->serviceRequestProduct?->name ?? 'Device')." (case #{$case?->request_id}) {$text}";

            $return->assignedPerson?->notify(new CrmActivityNotification([
                'title' => $title,
                'message' => $message,
                'category' => 'device_return',
                'route_name' => $route,
                'url' => route($route, $return->request_id),
                'created_at' => now()->toIso8601String(),
            ]));
            SendFcmNotification::dispatch([(int) $return->assigned_person_id], $title, $message, [
                'type' => $type,
                'return_id' => (string) $return->id,
                'service_request_id' => (string) $return->request_id,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
