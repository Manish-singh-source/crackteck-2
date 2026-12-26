<?php

namespace App\Http\Controllers\Api;

use App\Contracts\PaymentGatewayInterface;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessRazorpayWebhookJob;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;

class RazorpayWebhookController extends Controller
{
    public function __construct(
        protected PaymentGatewayInterface $gateway,
    ) {}

    public function __invoke(Request $request)
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if (! $this->gateway->verifyWebhookSignature($payload, $signature)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid Razorpay webhook signature.',
            ], 400);
        }

        $decodedPayload = $request->json()->all();

        // Razorpay sends the same event again until it gets a success reply.
        $eventId = $request->header('X-Razorpay-Event-Id') ?: 'hash_'.hash('sha256', $payload);
        $event = WebhookEvent::firstOrCreate(['event_id' => $eventId], [
            'gateway' => 'razorpay',
            'event_type' => $decodedPayload['event'] ?? 'unknown',
            'signature' => $signature,
            'status' => 'received',
            'headers' => $request->headers->all(),
            'payload' => $payload,
        ]);

        // Done at once: if it fails Razorpay sees an error and sends the event again.
        ProcessRazorpayWebhookJob::dispatchSync($event->getKey());

        return response()->json([
            'success' => true,
            'message' => 'Webhook received.',
        ], 202);
    }
}
