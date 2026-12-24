<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerCreditRequest;
use App\Services\CustomerAccountService;
use App\Services\StaffAlert;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Row 196: credit period approval. Row 197: credit period tracking (limit, used, overdue beyond the credit days).
 */
class CustomerCreditController extends Controller
{
    public function index(Request $request, CustomerAccountService $accounts)
    {
        $pending = CustomerCreditRequest::with(['customer', 'requester'])->where('status', 'pending')->oldest()->get();
        $history = CustomerCreditRequest::with(['customer', 'requester', 'decider'])->where('status', '!=', 'pending')->latest('decided_at')->limit(20)->get();

        $rows = Customer::whereNotNull('credit_days')->whereNull('deleted_at')->orderBy('first_name')->get()->map(function (Customer $c) use ($accounts) {
            $s = $accounts->statement($c)['summary'];
            $limit = $s['credit_limit'];

            return [
                'customer' => $c,
                'days' => $c->credit_days,
                'limit' => $limit,
                'outstanding' => $s['outstanding'],
                'available' => $s['credit_available'],
                'used_pct' => $limit ? round($s['outstanding'] / $limit * 100) : null,
                'overdue' => $s['overdue'],
                'overdue_bills' => $s['overdue_bills'],
                'oldest' => $s['oldest_overdue_days'],
                'state' => $s['overdue'] > 0 ? 'overdue' : ($limit !== null && $s['outstanding'] > $limit ? 'over_limit' : 'ok'),
            ];
        });
        if ($f = $request->input('filter')) {
            $rows = $rows->where('state', $f)->values();
        }

        $customers = Customer::whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone', 'credit_days']);

        return view('crm.customer-credit.index', compact('pending', 'history', 'rows', 'customers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'credit_days' => 'required|integer|min:0|max:365',
            'credit_limit' => 'required|numeric|min:0|max:99999999',
            'reason' => 'nullable|string|max:1000',
        ]);
        if (CustomerCreditRequest::where('customer_id', $data['customer_id'])->where('status', 'pending')->exists()) {
            return back()->withErrors(['credit_days' => 'This customer already has a credit request waiting for approval.']);
        }
        $req = CustomerCreditRequest::create($data + ['status' => 'pending', 'requested_by' => auth('staff_web')->id()]);
        $name = trim($req->customer->first_name.' '.$req->customer->last_name);
        StaffAlert::send('Credit period to approve', "{$name}: {$req->credit_days} days, limit ₹".number_format((float) $req->credit_limit, 2).'.', 'credit', 'customer-credit.index');

        return back()->with('success', 'Credit period sent for approval.');
    }

    public function decide(Request $request, CustomerCreditRequest $creditRequest)
    {
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'decision_note' => 'nullable|string|max:500|required_if:decision,rejected'],
            ['decision_note.required_if' => 'Give a reason for rejecting.']);
        $me = auth('staff_web')->user();
        if ($creditRequest->status !== 'pending') {
            return back()->withErrors(['decision' => 'This request was already decided.']);
        }
        if ((int) $creditRequest->requested_by === (int) $me->id && ! PanelPermission::isSuperAdmin($me)) {
            return back()->withErrors(['decision' => 'Someone other than the requester must approve a credit period.']);
        }

        DB::transaction(function () use ($creditRequest, $data, $me) {
            $creditRequest->update($data + ['status' => $data['decision'], 'decided_by' => $me->id, 'decided_at' => now()]);
            if ($data['decision'] === 'approved') {
                $creditRequest->customer->update(['credit_days' => $creditRequest->credit_days, 'credit_limit' => $creditRequest->credit_limit]);
            }
        });
        if ($creditRequest->requested_by) {
            StaffAlert::send('Credit period '.$data['decision'], trim($creditRequest->customer->first_name.' '.$creditRequest->customer->last_name)
                .": {$creditRequest->credit_days} days, ₹".number_format((float) $creditRequest->credit_limit, 2).($data['decision_note'] ?? '' ? ' – '.$data['decision_note'] : ''),
                'credit', 'customer-credit.index', [], [$creditRequest->requested_by]);
        }

        return back()->with('success', 'Credit period '.$data['decision'].'.');
    }
}
