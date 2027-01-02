<?php

namespace App\Services;

use App\Models\AccountAppPayment;
use App\Models\AccountPayment;
use App\Models\AmcScheduleMeeting;
use App\Models\AssignedEngineer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\QuotationInvoice;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tells the customer about engineer assignment, service progress and payments. Hooked on the models,
 * so it works the same whether the office, the staff app or a payment gateway made the change.
 */
class CustomerEventNotices
{
    private const SERVICE_MESSAGES = [
        'engineer_approved' => 'Your engineer has accepted the job.',
        'in_progress' => 'Work on your service request has started.',
        'picking' => 'Your device is about to be picked up.',
        'picked' => 'Your device has been picked up for repair.',
        'completed' => 'Your service is complete.',
        'cancelled' => 'Your service request was cancelled.',
    ];

    public static function register(): void
    {
        AssignedEngineer::created(fn (AssignedEngineer $a) => self::later(fn () => self::assigned($a)));
        ServiceRequest::updated(function (ServiceRequest $case) {
            // The customer does not need telling about their own change.
            if (request()->is('api/*') && (int) request()->input('role_id') === 4) {
                return;
            }
            $status = $case->wasChanged('status') ? (self::SERVICE_MESSAGES[$case->status] ?? null) : null;
            $date = $case->wasChanged('reschedule_date') && $case->reschedule_date
                ? 'Your visit is now on '.Carbon::parse($case->reschedule_date)->format('d M Y').'.' : null;
            if ($message = $status ?? $date) {
                self::later(fn () => CustomerNotifier::send($case->customer_id, 'Service request '.$case->request_id, $message, 'service', ['service_request_id' => $case->id]));
            }
        });

        self::onCompleted(OrderPayment::class, 'status', function (OrderPayment $p) {
            $order = Order::find($p->order_id);

            return $order ? [$order->customer_id, (float) $p->amount, 'order '.$order->order_number] : null;
        });
        self::onCompleted(ServiceRequestPayment::class, 'payment_status', function (ServiceRequestPayment $p) {
            $case = ServiceRequest::find($p->service_request_id);

            return $case ? [$case->customer_id, (float) $p->total_amount, 'service request '.$case->request_id] : null;
        });
        AccountPayment::created(function (AccountPayment $p) {
            if ($p->direction === 'in' && $p->record_type === 'invoice' && ($invoice = QuotationInvoice::find($p->record_id))) {
                self::later(fn () => self::paid($invoice->customer_id, (float) $p->amount, 'your invoice'));
            }
        });
        AccountAppPayment::updated(function (AccountAppPayment $p) {
            if ($p->wasChanged('status') && $p->status === 'rejected') {
                self::later(fn () => CustomerNotifier::send((int) $p->customer_id, 'Payment not confirmed', 'Your payment of Rs. '.number_format((float) $p->amount, 2).' could not be confirmed: '.$p->reject_reason, 'payment'));
            }
        });
    }

    /** @param  callable  $details  returns [customer id, amount, what was paid for] or null */
    private static function onCompleted(string $model, string $column, callable $details): void
    {
        $tell = function ($payment) use ($column, $details) {
            if ($payment->{$column} === 'completed' && ($found = $details($payment))) {
                self::later(fn () => self::paid(...$found));
            }
        };
        $model::created($tell);
        $model::updated(fn ($payment) => $payment->wasChanged($column) ? $tell($payment) : null);
    }

    private static function paid($customerId, float $amount, string $for): void
    {
        CustomerNotifier::send((int) $customerId, 'Payment received', 'We received Rs. '.number_format($amount, 2).' for '.$for.'. Thank you.', 'payment');
    }

    private static function assigned(AssignedEngineer $assignment): void
    {
        $engineer = $assignment->engineer;
        $name = $engineer ? trim($engineer->first_name.' '.$engineer->last_name) : 'An engineer';

        if ($assignment->amc_schedule_meeting_id && ($visit = AmcScheduleMeeting::with('amc')->find($assignment->amc_schedule_meeting_id))?->amc) {
            CustomerNotifier::send($visit->amc->customer_id, 'Engineer assigned', "{$name} is assigned to your AMC visit.", 'amc', ['amc_id' => $visit->amc_id]);
        } elseif ($case = ServiceRequest::find($assignment->service_request_id)) {
            CustomerNotifier::send($case->customer_id, 'Engineer assigned', "{$name} is assigned to your service request {$case->request_id}.", 'service', ['service_request_id' => $case->id]);
        }
    }

    /** After the surrounding transaction, and never able to break the change that raised it. */
    private static function later(callable $notice): void
    {
        DB::afterCommit(function () use ($notice) {
            try {
                $notice();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
