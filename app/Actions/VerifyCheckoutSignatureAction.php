<?php

namespace App\Actions;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\RazorpaySettlement;

class VerifyCheckoutSignatureAction
{
    public function __construct(
        protected PaymentGatewayInterface $gateway,
        protected RazorpaySettlement $settlement,
    ) {}

    public function execute(Order $order, Payment $payment, string $gatewayPaymentId, string $signature): Payment
    {
        $this->gateway->verifyCheckoutSignature($payment->gateway_order_id, $gatewayPaymentId, $signature);
        $payment->forceFill(['gateway_signature' => $signature])->save();
        $this->settlement->apply($this->gateway->fetchPayment($gatewayPaymentId));

        return $payment->fresh();
    }
}


