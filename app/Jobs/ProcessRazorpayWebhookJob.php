<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Payments\RazorpaySettlement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessRazorpayWebhookJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $webhookEventId,
    ) {}

    public function handle(RazorpaySettlement $settlement): void
    {
        $event = WebhookEvent::find($this->webhookEventId);

        if (! $event || $event->status !== 'received') {
            return;
        }

        $payload = json_decode($event->payload, true) ?: [];

        DB::transaction(function () use ($event, $payload, $settlement): void {
            $known = $settlement->apply($payload['payload']['payment']['entity'] ?? []);
            if (in_array($event->event_type, ['refund.processed', 'refund.failed'], true)) {
                $settlement->refund($payload['payload']['refund']['entity'] ?? [], $event->event_type === 'refund.processed');
            }

            $event->update([
                'status' => $known ? 'processed' : 'ignored',
                'processed_at' => now(),
            ]);
        });
    }
}
