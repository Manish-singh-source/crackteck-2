<?php

namespace App\Http\Controllers;

use App\Models\SalesCommission;
use App\Models\SalesCommissionPayout;
use App\Models\Staff;
use App\Services\SalesCommissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Commission per salesperson: calculated from closed quotations, earned as invoices are paid, paid out here. */
class SalesCommissionController extends Controller
{
    public function __construct(private SalesCommissionService $commissions) {}

    public function index(Request $request)
    {
        $this->commissions->sync();

        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfYear();
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();
        $staffId = $request->query('staff_id');

        $salespeople = Staff::where('staff_role', 'sales_person')
            ->orWhereIn('id', SalesCommission::distinct()->pluck('staff_id'))
            ->orderBy('first_name')->get();

        $deals = SalesCommission::with(['staff', 'quotation', 'lead'])
            ->whereBetween('closed_at', [$from, $to])
            ->when($staffId, fn ($q) => $q->where('staff_id', $staffId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest('closed_at')->get();

        // All-time balances: what is due does not depend on the period shown.
        $balances = SalesCommission::where('status', '!=', 'cancelled')
            ->selectRaw('staff_id, SUM(earned_amount) as earned, SUM(paid_amount) as paid, SUM(commission_amount) as total')
            ->groupBy('staff_id')->get()->keyBy('staff_id');

        $summary = $salespeople->map(function ($person) use ($deals, $balances) {
            $mine = $deals->where('staff_id', $person->id)->where('status', '!=', 'cancelled');
            $bal = $balances->get($person->id);

            return [
                'staff' => $person,
                'rate' => $this->commissions->rateFor($person),
                'deals' => $mine->count(),
                'deal_value' => (float) $mine->sum('deal_value'),
                'commission' => (float) $mine->sum('commission_amount'),
                'earned_total' => (float) ($bal->earned ?? 0),
                'paid_total' => (float) ($bal->paid ?? 0),
                'due' => max(0, round((float) ($bal->earned ?? 0) - (float) ($bal->paid ?? 0), 2)),
                'not_yet_earned' => max(0, round((float) ($bal->total ?? 0) - (float) ($bal->earned ?? 0), 2)),
            ];
        });

        $payouts = SalesCommissionPayout::with(['staff', 'paidBy'])
            ->when($staffId, fn ($q) => $q->where('staff_id', $staffId))
            ->latest('paid_at')->take(50)->get();

        return view('crm.sales-reports.commissions', [
            'from' => $from, 'to' => $to, 'deals' => $deals, 'summary' => $summary, 'payouts' => $payouts,
            'salespeople' => $salespeople, 'modes' => config('sales_commission.payment_modes'),
            'defaultRate' => (float) config('sales_commission.default_percent'),
        ]);
    }

    public function updateRate(Request $request)
    {
        $data = $request->validate([
            'staff_id' => 'required|exists:staff,id',
            'commission_percent' => 'nullable|numeric|min:0|max:50',
        ]);
        $staff = Staff::findOrFail($data['staff_id']);
        $staff->update(['commission_percent' => $data['commission_percent']]);

        return back()->with('success', 'Commission rate for '.$staff->first_name.' set to '.$this->commissions->rateFor($staff).'%. It applies to deals closed from now on.');
    }

    public function payout(Request $request)
    {
        $data = $request->validate([
            'staff_id' => 'required|exists:staff,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_mode' => 'required|in:'.implode(',', array_keys(config('sales_commission.payment_modes'))),
            'payment_reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);
        $staff = Staff::findOrFail($data['staff_id']);
        $this->commissions->sync();

        try {
            $payout = $this->commissions->payout($staff, (float) $data['amount'], $data['payment_mode'], $data['payment_reference'] ?? null, $data['notes'] ?? null, auth('staff_web')->id());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('success', 'Commission payout '.$payout->payout_number.' of ₹'.number_format((float) $payout->amount, 2).' recorded for '.$staff->first_name.'.');
    }
}
