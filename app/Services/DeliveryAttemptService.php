<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductSerial;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rows 141-143: failed delivery attempts, rescheduling, and approval before an undelivered
 * package goes back to the warehouse.
 *
 * A failed attempt keeps the order "Out for delivery". The delivery person either
 *  - reschedules it (new expected delivery date; the order stays with them), or
 *  - asks to return it: the office approves (package back in stock, serials released,
 *    order back to "To assign") or rejects (the delivery person tries again).
 */
class DeliveryAttemptService
{
    public const REASONS = [
        'customer_unavailable' => 'Customer not available',
        'address_not_found' => 'Address not found / incomplete',
        'customer_refused' => 'Customer refused the package',
        'customer_rescheduled' => 'Customer asked for another day',
        'payment_not_ready' => 'Cash on delivery not ready',
        'damaged_in_transit' => 'Package damaged in transit',
        'other' => 'Other',
    ];

    public function recordFailure(Order $order, ?int $staffId, string $source, array $data, array $photos = []): object
    {
        if ($order->status !== 'product_taken') {
            throw ValidationException::withMessages(['order' => 'Only an order that is out for delivery can have a failed attempt (status: '.$order->status.').']);
        }
        if (DB::table('order_delivery_attempts')->where('order_id', $order->id)->where('status', 'return_requested')->exists()) {
            throw ValidationException::withMessages(['order' => 'A return request for this order is already waiting for approval.']);
        }

        $action = $data['action'];
        if ($action === 'reschedule' && empty($data['rescheduled_to'])) {
            throw ValidationException::withMessages(['rescheduled_to' => 'Pick the new delivery date.']);
        }

        return DB::transaction(function () use ($order, $staffId, $source, $data, $photos, $action) {
            $id = DB::table('order_delivery_attempts')->insertGetId([
                'order_id' => $order->id,
                'staff_id' => $staffId,
                'source' => $source,
                'attempted_at' => now(),
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
                'photos' => $photos ? json_encode($photos) : null,
                'status' => $action === 'reschedule' ? 'rescheduled' : 'return_requested',
                'rescheduled_to' => $action === 'reschedule' ? $data['rescheduled_to'] : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $reason = self::REASONS[$data['reason']] ?? $data['reason'];
            $count = DB::table('order_delivery_attempts')->where('order_id', $order->id)->count();

            if ($action === 'reschedule') {
                $order->expected_delivery_date = $data['rescheduled_to'];
                $order->otp = null;
                $order->otp_expiry = null;
                $order->save();
                $this->log($order, "Delivery attempt {$count} failed ({$reason}); rescheduled to ".\Carbon\Carbon::parse($data['rescheduled_to'])->format('d M Y').'.', $staffId, $source);
                StaffAlert::send('Delivery rescheduled', "{$order->order_number}: {$reason}. New date ".\Carbon\Carbon::parse($data['rescheduled_to'])->format('d M Y').'.', 'delivery', 'delivery.failed-report', [], null, false);
            } else {
                $this->log($order, "Delivery attempt {$count} failed ({$reason}); return to warehouse requested.", $staffId, $source);
                StaffAlert::send('Undelivered package: approve return', "{$order->order_number}: {$reason}. The delivery person wants to bring it back to the warehouse.", 'delivery', 'delivery.failed-report', ['status' => 'return_requested']);
            }

            return DB::table('order_delivery_attempts')->find($id);
        });
    }

    /** Office decision on a return request. */
    public function review(int $attemptId, string $decision, ?string $note, int $staffId): object
    {
        $attempt = DB::table('order_delivery_attempts')->find($attemptId);
        if (! $attempt || $attempt->status !== 'return_requested') {
            throw ValidationException::withMessages(['decision' => 'This attempt is not waiting for a return approval.']);
        }
        if ($decision === 'reject' && blank($note)) {
            throw ValidationException::withMessages(['review_note' => 'Say what the delivery person should do instead.']);
        }
        $order = Order::with('orderItems')->findOrFail($attempt->order_id);

        DB::transaction(function () use ($attempt, $decision, $note, $staffId, $order) {
            DB::table('order_delivery_attempts')->where('id', $attempt->id)->update([
                'status' => $decision === 'approve' ? 'return_approved' : 'return_rejected',
                'reviewed_by' => $staffId, 'reviewed_at' => now(), 'review_note' => $note, 'updated_at' => now(),
            ]);

            if ($decision === 'approve' && $order->status === 'product_taken') {
                // The package is back on the shelf: release the serials picked for it.
                foreach ($order->orderItems as $item) {
                    $ids = array_filter((array) ($item->product_serial_ids ?: [$item->product_serial_id]));
                    if ($ids) {
                        ProductSerial::whereIn('id', $ids)->whereIn('status', ['sold', 'dispatched'])->get()->each(fn ($s) => $s->update(['status' => 'active']));
                    }
                    $item->product_serial_id = null;
                    $item->product_serial_ids = null;
                    if ($item->item_status === 'shipped') {
                        $item->item_status = 'pending';
                    }
                    $item->save();
                }
                $order->status = 'admin_approved';
                $order->assigned_person_id = null;
                $order->assigned_at = null;
                $order->otp = null;
                $order->otp_expiry = null;
                $order->save();
                // The Order model hook already logged the status change; put the reason on that row.
                $text = 'Return of undelivered package approved: back in the warehouse, waiting for a new delivery assignment.'.($note ? ' '.$note : '');
                $row = \App\Models\OrderStatusLog::where('order_id', $order->id)->where('to_status', 'admin_approved')->latest('id')->first();
                $row && $row->created_at?->gt(now()->subMinute()) ? $row->update(['note' => $text]) : $this->log($order, $text, $staffId, 'web');
            } elseif ($decision === 'reject') {
                $this->log($order, 'Return request rejected: '.$note, $staffId, 'web');
            }
        });

        if ($attempt->staff_id) {
            $title = $decision === 'approve' ? 'Return approved' : 'Return rejected';
            $msg = $decision === 'approve' ? "Bring {$order->order_number} back to the warehouse." : "{$order->order_number}: {$note}";
            try {
                \App\Jobs\SendFcmNotification::dispatch([$attempt->staff_id], $title, $msg, ['order_id' => (string) $order->id, 'type' => 'delivery_return_review'], []);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return DB::table('order_delivery_attempts')->find($attempt->id);
    }

    private function log(Order $order, string $note, ?int $staffId, string $source): void
    {
        \App\Models\OrderStatusLog::create([
            'order_id' => $order->id, 'from_status' => $order->status, 'to_status' => $order->status,
            'note' => $note, 'staff_id' => $staffId, 'source' => $source,
        ]);
    }
}
