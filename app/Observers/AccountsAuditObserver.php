<?php

namespace App\Observers;

use App\Models\CashReceived;
use App\Models\CompanyExpense;
use App\Models\Invoice;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\QuotationInvoice;
use App\Models\RemoteAmcPayment;
use App\Models\ServiceRequestPayment;
use App\Models\StaffWallet;
use App\Models\VendorPurchaseOrder;
use App\Models\WithdrawalRequest;
use App\Services\Accounts\AccountsEntry;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit log of money records changed outside the Accounts screens: the apps, the payment gateway and the
 * older pages. The Accounts screens write their own, clearer entries.
 */
class AccountsAuditObserver
{
    public const TYPES = [
        CashReceived::class => 'cash_received', StaffWallet::class => 'reimbursement', WithdrawalRequest::class => 'payout', CompanyExpense::class => 'expense', VendorPurchaseOrder::class => 'bill',
        Invoice::class => 'manual', QuotationInvoice::class => 'invoice', OrderPayment::class => 'order_payments', ServiceRequestPayment::class => 'service_request_payments', RemoteAmcPayment::class => 'remote_amc_payments', Payment::class => 'payments',
    ];

    private const WATCH = ['amount', 'total_amount', 'grand_total', 'paid_amount', 'po_amount', 'po_amount_paid', 'status', 'payment_status', 'po_status', 'approval_status', 'payment_method', 'method', 'due_date', 'customer_id', 'vendor_id', 'invoice_number', 'deleted_at'];

    public function created(Model $m): void
    {
        $this->write($m, 'Created');
    }

    public function updated(Model $m): void
    {
        $changes = [];
        foreach (array_intersect(self::WATCH, array_keys($m->getChanges())) as $field) {
            $old = (string) ($m->getPrevious()[$field] ?? '');
            $new = (string) $m->getAttributes()[$field];
            if ($old !== $new && ! (is_numeric($old) && is_numeric($new) && (float) $old === (float) $new)) {
                $changes[] = str_replace('_', ' ', $field).': '.($old === '' ? 'empty' : $old).' to '.($new === '' ? 'empty' : $new);
            }
        }
        if ($changes) {
            $this->write($m, 'Changed '.implode(', ', $changes));
        }
    }

    public function deleted(Model $m): void
    {
        $this->write($m, 'Deleted');
    }

    private function write(Model $m, string $text): void
    {
        if (request()->routeIs('accounts.*')) {
            return;
        }
        // The order's / AMC's own invoice document is not a separate sale.
        if ($m instanceof Invoice && $m->invoice_type !== 'manual') {
            return;
        }
        try {
            $from = match (true) {
                request()->is('api/*') => 'app',
                request()->is('demo/*') => 'admin panel',
                default => 'website / gateway',
            };
            AccountsEntry::log(self::TYPES[$m::class], $m->getKey(), "{$text} ({$from})");
        } catch (\Throwable $e) {
            report($e); // a log problem must never stop a payment
        }
    }
}
