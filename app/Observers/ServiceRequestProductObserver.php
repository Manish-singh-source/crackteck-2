<?php

namespace App\Observers;

use App\Models\ServiceRequestProduct;
use App\Services\ServiceBillService;

class ServiceRequestProductObserver
{
    public function created(ServiceRequestProduct $serviceRequestProduct): void
    {
        $this->syncBill($serviceRequestProduct);
    }

    public function updated(ServiceRequestProduct $serviceRequestProduct): void
    {
        if ($serviceRequestProduct->wasChanged('service_charge')) {
            $this->syncBill($serviceRequestProduct);
        }
    }

    public function deleted(ServiceRequestProduct $serviceRequestProduct): void
    {
        $this->syncBill($serviceRequestProduct);
    }

    private function syncBill(ServiceRequestProduct $serviceRequestProduct): void
    {
        if ($serviceRequestProduct->service_requests_id) {
            app(ServiceBillService::class)->sync((int) $serviceRequestProduct->service_requests_id);
        }
    }
}
