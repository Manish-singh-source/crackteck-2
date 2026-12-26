<?php

namespace App\Services\Payments;

use App\Actions\GenerateOrderInvoiceAction;
use App\Models\BillGatewayPayment;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\RemoteAmcPayment;
use App\Services\Accounts\AppPayments;
use App\Services\StaffAlert;
use Illuminate\Support\Facades\DB;

/**
 * Applies what Razorpay says about a payment to our records. The checkout page, the webhook and the
 * scheduled check all end here, so the same payment can arrive any number of times, in any order.
 */
class RazorpaySettlement
{
    public function __construct(
        private GenerateOrderInvoiceAction $invoices,
        private AppPayments $appPayments,
    ) {}

    /**
     * @param  array  $entity  Razorpay payment entity
     * @return bool false when the payment does not belong to this site
     */
    public function apply(array $entity): bool
    {
        if (empty($entity['id'])) {
            return false;
        }

        foreach ([Payment::class => 'order', RemoteAmcPayment::class => 'amc', BillGatewayPayment::class => 'bill'] as $model => $handler) {
            $found = DB::transaction(function () use ($model, $handler, $entity) {
                $payment = $model::query()
                    ->where(fn ($q) => $q->where('gateway_payment_id', $entity['id'])
                        ->when(! empty($entity['order_id']), fn ($q) => $q->orWhere('gateway_order_id', $entity['order_id'])))
                    ->lockForUpdate()
                    ->first();
                if (! $payment) {
                    return false;
                }
                if ($this->isNews($payment, $entity)) {
                    $this->{$handler}($payment, $entity);
                }

                return true;
            });
            if ($found) {
                return true;
            }
        }

        return false;
    }

    /** Result of a refund that was started earlier (order cancelled or returned). */
    public function refund(array $refund, bool $done): void
    {
        $order = empty($refund['payment_id']) ? null : Payment::where('gateway_payment_id', $refund['payment_id'])->first()?->order;
        if (! $order || ! in_array($order->refund_status, ['processing', 'pending'], true)) {
            return;
        }
        $order->forceFill(['refund_status' => $done ? 'completed' : 'failed'])->save();
        if (! $done) {
            $this->alert('Refund failed', "The Razorpay refund for order {$order->order_number} failed. Please refund the customer another way.", 'order.view', [$order->id]);
        }
    }

    /** A paid payment never goes back to failed or pending, and a refunded one stays refunded. */
    private function isNews($payment, array $entity): bool
    {
        $status = $this->status($entity);

        return match ($payment->status) {
            'refunded' => false,
            'captured' => $status === 'refunded' && $payment->gateway_payment_id === $entity['id'],
            'authorized' => in_array($status, ['captured', 'refunded'], true) || ($status === 'failed' && $payment->gateway_payment_id === $entity['id']),
            default => true,
        };
    }

    private function status(array $entity): string
    {
        return $entity['status'] ?? 'created';
    }

    private function base($payment, array $entity): array
    {
        return [
            'gateway_payment_id' => $entity['id'],
            'status' => $this->status($entity),
            'method' => $entity['method'] ?? $payment->method,
            'gateway_payload' => $entity,
        ];
    }

    private function order(Payment $payment, array $entity): void
    {
        $status = $this->status($entity);
        $payment->forceFill($this->base($payment, $entity) + [
            'authorized_at' => in_array($status, ['authorized', 'captured'], true) ? ($payment->authorized_at ?? now()) : $payment->authorized_at,
            'captured_at' => $status === 'captured' ? ($payment->captured_at ?? now()) : $payment->captured_at,
            'failed_at' => $status === 'failed' ? now() : $payment->failed_at,
            'refunded_at' => $status === 'refunded' ? now() : $payment->refunded_at,
        ])->save();

        OrderPayment::where('order_id', $payment->order_id)
            ->where(fn ($q) => $q->where('payment_id', $payment->gateway_order_id)->orWhere('transaction_id', $entity['id']))
            ->update([
                'transaction_id' => $entity['id'],
                'payment_gateway' => 'razorpay',
                'status' => match ($status) {
                    'captured' => 'completed',
                    'failed' => 'failed',
                    'refunded' => 'refunded',
                    default => 'processing',
                },
                'processed_at' => now(),
                'response_data' => json_encode($entity),
            ]);

        $order = $payment->order;
        if (! $order) {
            return;
        }
        // A second, failed attempt must not undo an order that is already paid.
        if ($status === 'captured' || ! in_array($order->payment_status, ['completed', 'refunded'], true) || $status === 'refunded') {
            $order->forceFill(['payment_status' => match ($status) {
                'captured' => 'completed',
                'failed' => 'failed',
                'refunded' => 'refunded',
                default => 'pending',
            }])->save();
        }

        if ($status !== 'captured') {
            return;
        }
        if ($order->status === 'cancelled') {
            $this->alert('Paid after cancellation', "Order {$order->order_number} was cancelled but the customer's Razorpay payment {$entity['id']} went through. Please refund it.", 'order.view', [$order->id]);

            return;
        }
        try {
            $this->invoices->execute($order);
        } catch (\Throwable $e) {
            report($e); // the payment itself must still be saved
        }
    }

    private function amc(RemoteAmcPayment $payment, array $entity): void
    {
        $status = $this->status($entity);
        $paid = in_array($status, ['authorized', 'captured'], true);
        $payment->forceFill($this->base($payment, $entity) + [
            'paid_at' => $paid ? ($payment->paid_at ?? now()) : $payment->paid_at,
            'failed_at' => $status === 'failed' ? now() : $payment->failed_at,
        ])->save();

        $amc = $payment->amc;
        if (! $amc) {
            return;
        }
        if ($status === 'refunded') {
            $amc->forceFill(['payment_status' => 'refunded'])->save();
        } elseif ($paid && $amc->status === 'cancelled') {
            $this->alert('Paid after cancellation', "AMC {$amc->request_id} is cancelled but the customer's Razorpay payment {$entity['id']} went through. Please refund it.", 'accounts.receipts.index');
        } elseif ($paid) {
            $amc->forceFill(['payment_status' => 'paid', 'paid_at' => $amc->paid_at ?? now()] + ($amc->status === 'pending' ? ['status' => 'active'] : []))->save();
        } elseif ($amc->payment_status !== 'paid') {
            $amc->forceFill(['payment_status' => $status === 'failed' ? 'failed' : 'pending'])->save();
        }
    }

    private function bill(BillGatewayPayment $payment, array $entity): void
    {
        $status = $this->status($entity);
        $payment->forceFill($this->base($payment, $entity) + ['paid_at' => $status === 'captured' ? now() : $payment->paid_at])->save();

        if ($status === 'refunded' && $payment->app_payment_id) {
            $this->alert('Bill payment refunded', "Razorpay refunded payment {$entity['id']} of a paid bill. Record the refund in Accounts.", 'accounts.receipts.index');
        }
        if ($status !== 'captured') {
            return;
        }

        try {
            $payment->update(['app_payment_id' => DB::transaction(fn () => $this->appPayments->settleGateway($payment))]);
        } catch (\Illuminate\Validation\ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            // The money is with us but the bill was paid or cancelled meanwhile: a person must decide.
            $this->alert('Bill payment needs checking', "Razorpay payment {$entity['id']} of ₹".number_format($payment->amount / 100, 2).' could not be added to its bill: '.$e->getMessage(), 'accounts.receipts.index');
        }
    }

    private function alert(string $title, string $message, string $route, array $params = []): void
    {
        logger()->warning($title.': '.$message);
        DB::afterCommit(fn () => StaffAlert::send($title, $message, 'payment', $route, $params));
    }
}
