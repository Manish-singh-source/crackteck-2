<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\CustomerCreditRequest;
use App\Models\Order;
use App\Services\Accounts\AccountsLedger;
use App\Services\CustomerCartService;
use App\Services\StaffAlert;
use Illuminate\Http\Request;

/** Credit facility: eligibility, balance, unpaid bills with due dates, transactions and applications. */
class CreditController extends CustomerController
{
    public function show(Request $request, CustomerCartService $carts, AccountsLedger $ledger)
    {
        $customer = $this->customer($request);
        ['invoices' => $bills, 'receipts' => $receipts] = $ledger->forCustomer($customer->id);
        $today = today();

        $pending = $bills->filter(fn ($r) => $r['balance'] > 0)->sortBy(fn ($r) => $r['due_date']->timestamp)->map(fn ($r) => [
            'number' => $r['number'],
            'type' => $r['type_label'],
            'reference' => $r['ref'],
            'date' => $r['date']->toDateString(),
            'due_date' => $r['due_date']->toDateString(),
            'total' => $r['net_total'],
            'paid' => $r['paid'],
            'balance' => $r['balance'],
            'overdue' => $r['due_date']->lt($today),
            // How the app pays it: a bill payment, or the order's own online payment.
            'bill_type' => in_array($r['type'], ['service', 'invoice', 'amc'], true) ? $r['type'] : null,
            'bill_id' => $r['id'],
            'order_id' => $r['type'] === 'order' ? Order::where('customer_id', $customer->id)->whereKey($r['id'])->value('id') : null,
        ])->values();

        $transactions = $bills->map(fn ($r) => ['date' => $r['date']->toDateString(), 'description' => $r['type_label'].' '.$r['number'], 'debit' => $r['net_total'], 'credit' => 0])
            ->concat($receipts->map(fn ($r) => ['date' => $r['date']->toDateString(), 'description' => ($r['is_refund'] ? 'Refund ' : 'Payment ').$r['number'].' ('.$r['mode_label'].')', 'debit' => $r['is_refund'] ? $r['amount'] : 0, 'credit' => $r['is_refund'] ? 0 : $r['amount']]))
            ->sortByDesc('date')->values();

        return $this->ok([
            'credit' => $carts->creditEligibility($customer),
            'outstanding' => round($pending->sum('balance'), 2),
            'overdue' => round($pending->where('overdue', true)->sum('balance'), 2),
            'pending_bills' => $pending,
            'transactions' => $transactions,
            'applications' => CustomerCreditRequest::where('customer_id', $customer->id)->latest('id')->get()
                ->map(fn ($a) => ['credit_days' => $a->credit_days, 'credit_limit' => (float) $a->credit_limit, 'status' => $a->status, 'note' => $a->decision_note, 'applied_at' => $a->created_at, 'decided_at' => $a->decided_at]),
        ]);
    }

    public function apply(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'credit_limit' => 'required|numeric|min:1000|max:10000000',
            'credit_days' => 'required|integer|in:7,15,30,45,60',
            'reason' => 'required|string|max:1000',
        ]);
        if (CustomerCreditRequest::where('customer_id', $customer->id)->where('status', 'pending')->exists()) {
            $this->abortWith('Your earlier application is still being reviewed.');
        }
        CustomerCreditRequest::create($data + ['customer_id' => $customer->id, 'status' => 'pending']);
        StaffAlert::send('Credit application (Customer App)', trim($customer->first_name.' '.$customer->last_name).' asked for Rs. '.number_format((float) $data['credit_limit'], 2)." for {$data['credit_days']} days.", 'credit', 'customer-credit.index');

        return $this->ok(null, 'Application submitted.', 201);
    }
}
