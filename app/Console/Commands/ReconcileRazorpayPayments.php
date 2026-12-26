<?php

namespace App\Console\Commands;

use App\Contracts\PaymentGatewayInterface;
use App\Models\BillGatewayPayment;
use App\Models\Payment;
use App\Models\RemoteAmcPayment;
use App\Services\Payments\RazorpaySettlement;
use Illuminate\Console\Command;

class ReconcileRazorpayPayments extends Command
{
    protected $signature = 'razorpay:reconcile-payments {--limit=50}';

    protected $description = 'Refresh Razorpay payment statuses for recently created or authorized payments.';

    /** Also finds payments whose customer closed the page before we were told (no payment id stored yet). */
    public function handle(PaymentGatewayInterface $gateway, RazorpaySettlement $settlement): int
    {
        if (blank(config('services.razorpay.key_id')) || blank(config('services.razorpay.key_secret'))) {
            $this->info('Razorpay keys are not set; nothing to do.');

            return self::SUCCESS;
        }

        $updated = 0;
        $failed = 0;

        foreach ([Payment::class, RemoteAmcPayment::class, BillGatewayPayment::class] as $model) {
            $payments = $model::query()
                ->when($model !== BillGatewayPayment::class, fn ($q) => $q->where('gateway', 'razorpay'))
                ->whereNotNull('gateway_order_id')
                ->whereIn('status', ['created', 'attempted', 'authorized', 'failed'])
                ->where('created_at', '>=', now()->subDays(3))
                ->latest('id')
                ->limit((int) $this->option('limit'))
                ->get();

            foreach ($payments as $payment) {
                try {
                    $attempts = collect($gateway->fetchOrderPayments($payment->gateway_order_id));
                    // The paid attempt decides; otherwise the latest one.
                    $entity = $attempts->firstWhere('status', 'captured') ?? $attempts->firstWhere('status', 'authorized')
                        ?? $attempts->firstWhere('status', 'refunded') ?? $attempts->sortByDesc('created_at')->first();
                    if ($entity && ($entity['status'] !== $payment->status || $entity['id'] !== $payment->gateway_payment_id)) {
                        $settlement->apply($entity);
                        $updated++;
                    }
                } catch (\Throwable $e) {
                    report($e); // one bad payment must not stop the others
                    $failed++;
                }
            }
        }

        $this->info("Reconciled {$updated} Razorpay payment(s).".($failed ? " {$failed} could not be checked (see the log)." : ''));

        return self::SUCCESS;
    }
}
