<?php

namespace App\Console\Commands;

use App\Models\AuditDevice;
use App\Models\Staff;
use App\Services\FirebaseService;
use Illuminate\Console\Command;

class WarrantyExpiryAlertCommand extends Command
{
    protected $signature   = 'warranty:alert';
    protected $description = 'Send FCM notifications for devices whose manufacturer warranty is expiring soon or already expired.';

    public function handle(): int
    {
        // 30-day alert → Sales Person
        $expiringSoon = AuditDevice::with(['auditAssignment.lead.staff'])
            ->where('warranty_status', 'in_warranty')
            ->whereNotNull('warranty_expiry_date')
            ->whereDate('warranty_expiry_date', '<=', now()->addDays(30))
            ->whereDate('warranty_expiry_date', '>=', now())
            ->get();

        foreach ($expiringSoon as $device) {
            $salesPerson = $device->auditAssignment?->lead?->staff;
            if (! $salesPerson) {
                continue;
            }

            $daysLeft = (int) today()->diffInDays(\Illuminate\Support\Carbon::parse($device->warranty_expiry_date)->startOfDay(), false);
            $message  = "Warranty expiring in {$daysLeft} day(s): {$device->brand} {$device->model} (S/N: {$device->serial_number})";

            $this->sendFcm($salesPerson, 'Warranty Expiry Alert', $message);
            $this->line("Alerted sales person #{$salesPerson->id} — {$message}");
        }

        // 7-day alert → Sales Person + Customer
        $expiring7Days = AuditDevice::with(['auditAssignment.lead.staff', 'auditAssignment.lead.customer'])
            ->where('warranty_status', 'in_warranty')
            ->whereNotNull('warranty_expiry_date')
            ->whereDate('warranty_expiry_date', '<=', now()->addDays(7))
            ->whereDate('warranty_expiry_date', '>=', now())
            ->get();

        foreach ($expiring7Days as $device) {
            $customer = $device->auditAssignment?->lead?->customer;
            if (! $customer) {
                continue;
            }

            $daysLeft = (int) today()->diffInDays(\Illuminate\Support\Carbon::parse($device->warranty_expiry_date)->startOfDay(), false);
            $message  = "Your device warranty expires in {$daysLeft} day(s): {$device->brand} {$device->model}";

            $this->sendFcmToCustomer($customer, 'Warranty Expiring Soon', $message);
            $this->line("Alerted customer #{$customer->id} — {$message}");
        }

        $this->info('Warranty expiry alerts sent successfully.');
        return self::SUCCESS;
    }

    private function sendFcm($staff, string $title, string $body): void
    {
        try {
            $tokens = $staff->deviceTokens()->pluck('device_token')->toArray();
            if (empty($tokens)) {
                return;
            }
            app(FirebaseService::class)->sendToMultiple($tokens, $title, $body);
        } catch (\Exception $e) {
            $this->warn("FCM failed for staff #{$staff->id}: " . $e->getMessage());
        }
    }

    private function sendFcmToCustomer($customer, string $title, string $body): void
    {
        try {
            $tokens = $customer->deviceTokens()->pluck('device_token')->toArray();
            if (empty($tokens)) {
                return;
            }
            app(FirebaseService::class)->sendToMultiple($tokens, $title, $body);
        } catch (\Exception $e) {
            $this->warn("FCM failed for customer #{$customer->id}: " . $e->getMessage());
        }
    }
}
