<?php

namespace App\Http\Controllers\Api;

use App\Contracts\PaymentGatewayInterface;
use App\Http\Controllers\Controller;
use App\Models\Amc;
use App\Models\BillGatewayPayment;
use App\Models\RemoteAmcPayment;
use App\Services\Accounts\AppPayments;
use App\Services\Payments\RazorpaySettlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Customer App: pay a service bill, quotation invoice or AMC with Razorpay. */
class BillPaymentController extends Controller
{
    public function __construct(private PaymentGatewayInterface $gateway) {}

    /** Step 1: open a Razorpay order. Without an amount the full balance is charged. */
    public function create(Request $request, AppPayments $bills)
    {
        $data = $this->check($request, [
            'type' => 'required|in:service,invoice,amc',
            'bill_id' => 'required|integer',
            'amount' => 'nullable|numeric|min:1',
        ]);
        if (! is_array($data)) {
            return $data;
        }

        $due = $bills->payable($data['type'], (int) $data['bill_id'], (int) $data['user_id']);
        if ($due === null) {
            return $this->fail('Bill not found.', 404);
        }
        $amount = round((float) ($data['amount'] ?? $due), 2);
        if ($due < 1) {
            return $this->fail('Nothing is due on this bill.', 422);
        }
        if ($amount > $due) {
            return $this->fail('Amount is more than the balance due ('.number_format($due, 2).').', 422);
        }

        if ($data['type'] === 'amc' && $amount !== $due) {
            return $this->fail('An AMC must be paid in full ('.number_format($due, 2).').', 422);
        }

        try {
            $order = $this->gateway->createBillOrder((int) round($amount * 100), "{$data['type']}-{$data['bill_id']}-".time(), [
                'bill_type' => $data['type'], 'bill_id' => (string) $data['bill_id'], 'customer_id' => (string) $data['user_id'],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('Unable to start the payment. Please try again.', 502);
        }

        $common = [
            'customer_id' => $data['user_id'], 'gateway_order_id' => $order['id'], 'amount' => $order['amount'],
            'currency' => $order['currency'] ?? 'INR', 'status' => 'created', 'gateway_payload' => $order,
        ];
        // AMC payments share the table of the website's AMC payments.
        $payment = $data['type'] === 'amc'
            ? RemoteAmcPayment::create($common + ['amc_id' => $data['bill_id'], 'amc_plan_id' => Amc::whereKey($data['bill_id'])->value('amc_plan_id'), 'payment_reference' => 'RAMP-'.strtoupper(uniqid()), 'gateway' => 'razorpay'])
            : BillGatewayPayment::create($common + ['record_type' => $data['type'], 'record_id' => $data['bill_id']]);

        return response()->json(['success' => true, 'message' => 'Razorpay order created successfully.', 'data' => [
            'type' => $data['type'], 'bill_id' => (int) $data['bill_id'], 'amount' => $amount,
            'razorpay' => ['key_id' => config('services.razorpay.key_id'), 'order_id' => $payment->gateway_order_id, 'amount' => $payment->amount, 'currency' => $payment->currency],
        ]]);
    }

    /** Step 2: after the Razorpay screen closes with success. */
    public function verify(Request $request, RazorpaySettlement $settlement)
    {
        $data = $this->check($request, [
            'razorpay_order_id' => 'required|string',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);
        if (! is_array($data)) {
            return $data;
        }

        $mine = fn (string $model) => $model::where('gateway_order_id', $data['razorpay_order_id'])->where('customer_id', $data['user_id'])->first();
        $payment = $mine(BillGatewayPayment::class) ?? $mine(RemoteAmcPayment::class);
        if (! $payment) {
            return $this->fail('Payment not found.', 404);
        }

        try {
            $this->gateway->verifyCheckoutSignature($payment->gateway_order_id, $data['razorpay_payment_id'], $data['razorpay_signature']);
            $settlement->apply($this->gateway->fetchPayment($data['razorpay_payment_id']));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('Unable to verify the Razorpay payment.', 422);
        }

        $payment->refresh();
        $paid = $payment->status === 'captured';
        $isAmc = $payment instanceof RemoteAmcPayment;

        return response()->json([
            'success' => $payment->status !== 'failed',
            'message' => $paid ? 'Payment verified successfully.' : ($payment->status === 'failed' ? 'Payment failed.' : 'Payment is being processed.'),
            'data' => [
                'type' => $isAmc ? 'amc' : $payment->record_type, 'bill_id' => $isAmc ? $payment->amc_id : $payment->record_id, 'amount' => $payment->amount / 100, 'status' => $payment->status,
                'confirmation_status' => ($isAmc ? $paid : $payment->app_payment_id) ? 'confirmed' : 'pending', 'transaction_id' => $payment->gateway_payment_id,
            ],
        ], $payment->status === 'failed' ? 422 : 200);
    }

    private function check(Request $request, array $rules)
    {
        $validator = Validator::make($request->all(), $rules + ['role_id' => 'required|in:4', 'user_id' => 'required|integer|exists:customers,id']);

        return $validator->fails()
            ? response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422)
            : $validator->validated();
    }

    private function fail(string $message, int $status)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
