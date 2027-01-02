<?php

namespace App\Console\Commands;

use App\Models\Amc;
use App\Models\AmcScheduleMeeting;
use App\Services\Accounts\AccountsLedger;
use App\Services\CustomerNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** AMC visit, AMC renewal and credit payment reminders to customers. Each reminder is sent once. */
class CustomerRemindersCommand extends Command
{
    protected $signature = 'customers:reminders';

    protected $description = 'Send AMC visit, AMC renewal and credit payment reminders to customers.';

    public function handle(AccountsLedger $ledger): int
    {
        $sent = ['visit' => $this->visits(), 'renewal' => $this->renewals(), 'credit' => $this->credit($ledger)];
        foreach ($sent as $type => $count) {
            $this->line("{$type}: {$count} reminder(s) sent");
        }

        return self::SUCCESS;
    }

    /** Three days and one day before a maintenance visit. */
    private function visits(): int
    {
        $count = 0;
        AmcScheduleMeeting::with('amc')->where('status', 'scheduled')
            ->whereRaw('DATE(COALESCE(rescheduled_at, scheduled_at)) BETWEEN ? AND ?', [today()->addDay()->toDateString(), today()->addDays(3)->toDateString()])
            ->get()->each(function ($visit) use (&$count) {
                if (! $visit->amc || $visit->amc->status !== 'active') {
                    return;
                }
                $date = \Illuminate\Support\Carbon::parse($visit->rescheduled_at ?: $visit->scheduled_at);
                $window = today()->diffInDays($date->copy()->startOfDay()) <= 1 ? 1 : 3;
                $count += $this->once('customer_amc_visit', "amc-visit-{$visit->id}-{$date->toDateString()}-{$window}", $visit->amc->customer_id,
                    'AMC maintenance visit', "Your maintenance visit for AMC {$visit->amc->request_id} is on {$date->format('d M Y')}.", 'amc', ['amc_id' => $visit->amc_id]);
            });

        return $count;
    }

    /** 30, 7 and 1 days before an AMC ends. */
    private function renewals(): int
    {
        $count = 0;
        Amc::with('amcPlan')->where('status', 'active')->whereNull('renewed_to_id')->get()->each(function (Amc $amc) use (&$count) {
            $days = $amc->daysToRenewal();
            if ($days === null || $days < 0 || $days > 30) {
                return;
            }
            $window = $days <= 1 ? 1 : ($days <= 7 ? 7 : 30);
            $count += $this->once('customer_amc_renewal', "amc-renewal-{$amc->id}-{$window}", $amc->customer_id,
                'AMC renewal due', "Your AMC {$amc->request_id} ends on {$amc->contractEnd()->format('d M Y')}. Open it to request an extension.", 'amc', ['amc_id' => $amc->id]);
        });

        return $count;
    }

    /** Customers with approved credit: three days before the due date, on it, and weekly once overdue. */
    private function credit(AccountsLedger $ledger): int
    {
        $count = 0;
        $customers = DB::table('customers')->whereNull('deleted_at')->where('credit_limit', '>', 0)->pluck('id')->flip();
        if ($customers->isEmpty()) {
            return 0;
        }
        $bills = $customers->keys()->flatMap(fn ($id) => $ledger->forCustomer((int) $id)['invoices']->values());
        foreach ($bills as $bill) {
            if ($bill['balance'] <= 0) {
                continue;
            }
            $days = (int) today()->diffInDays($bill['due_date'], false);
            $stage = match (true) {
                $days > 3 => null,
                $days > 0 => 'soon',
                $days === 0 => 'today',
                default => 'overdue-'.intdiv(-$days - 1, 7),
            };
            if (! $stage) {
                continue;
            }
            $amount = 'Rs. '.number_format($bill['balance'], 2);
            $message = $days >= 0
                ? "{$amount} for {$bill['number']} is due on {$bill['due_date']->format('d M Y')}."
                : "{$amount} for {$bill['number']} is overdue since {$bill['due_date']->format('d M Y')}.";
            $count += $this->once('customer_credit_due', "credit-{$bill['type']}-{$bill['id']}-{$stage}", $bill['customer_id'], 'Payment reminder', $message, 'credit', []);
        }

        return $count;
    }

    private function once(string $type, string $key, int $customerId, string $title, string $message, string $category, array $data): int
    {
        // alert_key is unique: two runs can never both send the same reminder.
        $new = DB::table('alert_logs')->insertOrIgnore([
            'alert_type' => $type, 'alert_key' => $key, 'subject_type' => 'customer', 'subject_id' => $customerId,
            'message' => mb_substr($message, 0, 500), 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($new) {
            CustomerNotifier::send($customerId, $title, $message, $category, $data);
        }

        return $new;
    }
}
