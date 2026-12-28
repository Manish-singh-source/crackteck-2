<?php

namespace App\Services\Warehouse;

use App\Jobs\SendFcmNotification;
use App\Models\Installation;
use App\Models\ProductSerial;
use App\Models\Warranty;
use App\Services\WarrantyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Installation of a sold unit: assigned -> the engineer scans the same unit -> completed. No new serial number is made. */
class Installations
{
    public function assign(string $code, array $d): Installation
    {
        $job = DB::transaction(function () use ($code, $d) {
            $serial = ProductSerial::with('product')->code(trim($code))->lockForUpdate()->first() ?? $this->fail("{$code} is not a known serial number.");
            $sale = InvoiceStock::saleOf($serial);
            $invoice = $sale['invoice'];
            $order = $sale['order'];
            if ((! $invoice && ! $order) || ! in_array($serial->status, ['reserved', 'dispatched', ...ProductSerial::WITH_CUSTOMER], true)) {
                $this->fail("{$serial->final_serial} is not allocated to a sales invoice or order.");
            }
            if ($serial->status === 'installed') {
                $this->fail("{$serial->final_serial} is already installed.");
            }
            if ($open = Installation::where('product_serial_id', $serial->id)->whereIn('status', ['assigned', 'scanned'])->first()) {
                $this->fail("{$open->installation_number} is already open for this unit.");
            }
            $customerId = $invoice?->customer_id ?? $order?->customer_id;
            if (! empty($d['service_request_id']) && (int) \App\Models\ServiceRequest::whereKey($d['service_request_id'])->value('customer_id') !== (int) $customerId) {
                $this->fail('The service request belongs to another customer.');
            }

            return Installation::create($d + ['installation_number' => DocNumber::next('installations', 'installation_number', 'INS'), 'product_serial_id' => $serial->id, 'invoice_id' => $invoice?->id, 'order_id' => $order?->id, 'customer_id' => $customerId, 'status' => 'assigned', 'assigned_by' => auth('staff_web')->id()]);
        });
        SendFcmNotification::dispatch([$job->engineer_id], 'New installation', "{$job->installation_number}: {$job->serial?->product?->product_name}.", ['category' => 'installation', 'installation_id' => (string) $job->id], []);

        return $job;
    }

    /** The scanned unit must be the one sold on the invoice. */
    public function scan(Installation $job, string $code): ProductSerial
    {
        return DB::transaction(function () use ($job, $code) {
            $job = $this->lock($job, ['assigned', 'scanned']);
            $serial = ProductSerial::with('product')->code(trim($code))->first() ?? $this->fail("{$code} is not a known serial number.");
            if ((int) $serial->id !== (int) $job->product_serial_id) {
                $this->fail("Wrong unit: {$serial->final_serial} is not the unit of {$job->saleReference()}. Expected {$job->serial->final_serial}.");
            }
            if (! in_array($serial->status, ProductSerial::WITH_CUSTOMER, true)) {
                $this->fail("{$serial->final_serial} is not delivered to the customer yet.");
            }
            $job->update(['status' => 'scanned', 'scanned_at' => now()]);

            return $serial;
        });
    }

    public function complete(Installation $job, ?string $remarks, array $photos): Installation
    {
        return DB::transaction(function () use ($job, $remarks, $photos) {
            $job = $this->lock($job, ['assigned', 'scanned']);
            if ($job->status !== 'scanned') {
                $this->fail('Scan the unit before confirming the installation.');
            }
            $job->serial->update(['status' => 'installed']);
            $job->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => auth('staff_web')->id() ?? auth('staff_api')->id(), 'remarks' => $remarks ?: $job->remarks, 'photos' => $photos ?: null]);
            if ($job->invoice_id) {
                app(WarrantyService::class)->createForUnit($job->serial, $job->invoice, now());
            }
            Warranty::where('product_serial_id', $job->product_serial_id)->update(['installed_on' => today()]);

            return $job;
        });
    }

    public function cancel(Installation $job, string $reason): void
    {
        DB::transaction(fn () => $this->lock($job, ['assigned', 'scanned'])->update(['status' => 'cancelled', 'remarks' => $reason]));
    }

    private function lock(Installation $job, array $statuses): Installation
    {
        $job = Installation::with(['serial.product', 'invoice', 'order'])->whereKey($job->id)->lockForUpdate()->firstOrFail();
        if (! in_array($job->status, $statuses, true)) {
            $this->fail("{$job->installation_number} is already ".mb_strtolower(Installation::STATUSES[$job->status][0]).'.');
        }

        return $job;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['installation' => $message]);
    }
}
