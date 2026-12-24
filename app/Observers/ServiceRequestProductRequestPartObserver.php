<?php

namespace App\Observers;

use App\Models\ServiceRequestProductRequestPart;
use App\Services\ServiceBillService;

class ServiceRequestProductRequestPartObserver
{
    public function created(ServiceRequestProductRequestPart $requestPart): void
    {
        $this->syncBill($requestPart);
    }

    /** Only a move into or out of a billable status changes the case bill. */
    public function updated(ServiceRequestProductRequestPart $requestPart): void
    {
        if (! $requestPart->wasChanged('status')) {
            return;
        }

        $billable = ServiceBillService::BILLABLE_PART_STATUSES;
        if (in_array($requestPart->status, $billable, true) || in_array($requestPart->getOriginal('status'), $billable, true)) {
            $this->syncBill($requestPart);
        }
    }

    public function deleted(ServiceRequestProductRequestPart $requestPart): void
    {
        $this->syncBill($requestPart);
    }

    private function syncBill(ServiceRequestProductRequestPart $requestPart): void
    {
        if ($requestPart->request_id) {
            app(ServiceBillService::class)->sync((int) $requestPart->request_id);
        }
    }
}
