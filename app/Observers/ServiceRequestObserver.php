<?php

namespace App\Observers;

use App\Models\ServiceRequest;
use App\Models\ServiceRequestQuotation;
use App\Services\ServiceBillService;

class ServiceRequestObserver
{
    /** Every new case gets its bill (SRQ/YYYY/MM/######). */
    public function created(ServiceRequest $serviceRequest): void
    {
        $this->createOrUpdateQuotation($serviceRequest);
    }

    public function updated(ServiceRequest $serviceRequest): void
    {
        if ($serviceRequest->wasChanged('customer_address_id')) {
            $this->updateQuotationAddresses($serviceRequest);
        }
    }

    public function createOrUpdateQuotation(ServiceRequest $serviceRequest): void
    {
        app(ServiceBillService::class)->sync((int) $serviceRequest->id);
    }

    private function updateQuotationAddresses(ServiceRequest $serviceRequest): void
    {
        ServiceRequestQuotation::where('request_id', $serviceRequest->id)->first()?->update([
            'billing_address_id' => $serviceRequest->customer_address_id,
            'shipping_address_id' => $serviceRequest->customer_address_id,
        ]);
    }
}
