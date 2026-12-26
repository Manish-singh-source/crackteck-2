<?php

namespace App\Http\Controllers\Accounts;

use App\Models\CompanyExpense;
use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsEntry;
use App\Services\Accounts\AccountsLedger;
use App\Support\PanelPermission;
use Illuminate\Http\Request;

/** Expenses & Staff Payouts: branch expenses, staff reimbursements and payouts. Approve first, then pay. */
class ExpenseController extends AccountsController
{
    private const CLAIMS = ['Travel' => 'Travel', 'Fuel' => 'Fuel', 'Food' => 'Food', 'Parts purchase' => 'Parts purchase', 'Courier' => 'Courier', 'Other' => 'Other'];

    private const PAYOUTS = ['Salary' => 'Salary', 'Advance' => 'Advance', 'Incentive' => 'Incentive', 'Commission' => 'Commission', 'Bonus' => 'Bonus', 'Other' => 'Other'];

    private const PAYOUT_MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'bank_transfer' => 'Bank Transfer'];

    private function category(string $c): string
    {
        return CompanyExpense::CATEGORIES[$c] ?? $c;
    }

    private static function role(?string $role): string
    {
        return $role ? ucwords(str_replace('_', ' ', $role)) : '—';
    }

    public function index(Request $request)
    {
        $f = $this->filters($request, ['search', 'category', 'type', 'approval', 'payment_status']);
        $ledger = $this->ledger();
        $all = $ledger->expenses();
        $rows = $ledger->filter($all, $f, ['number', 'payee', 'employee_code', 'reason']);
        $url = fn ($extra) => route('accounts.expenses.index', array_filter($extra + $f));
        // Paid this month looks at the payment date, so the date filter does not apply to it.
        $month = $ledger->filter($all, ['from' => null, 'to' => null] + $f, ['number', 'payee', 'employee_code', 'reason'])->where('payment_status', 'paid')->filter(fn ($r) => $r['paid_on']->isSameMonth(today()));
        $can = fn ($r) => PanelPermission::allowsRoute($r);

        return $this->listing($request, 'expenses', [
            'title' => 'Expenses & Staff Payouts', 'subtitle' => 'Branch expenses, staff claims and payouts.', 'route' => 'accounts.expenses.index',
            'boxes' => [
                ['Total Expenses', $rows->where('approval', 'approved')->sum('amount'), $url(['approval' => 'approved']), 'primary', 'Approved entries'],
                ['Pending Approval', $rows->where('approval', 'pending')->sum('amount'), $url(['approval' => 'pending']), 'warning', $rows->where('approval', 'pending')->count().' entries'],
                ['Pending Payment', $rows->where('approval', 'approved')->where('payment_status', 'unpaid')->sum('amount'), $url(['approval' => 'approved', 'payment_status' => 'unpaid']), 'danger', $rows->where('approval', 'approved')->where('payment_status', 'unpaid')->count().' entries'],
                ['Paid This Month', $month->sum('amount'), $url(['payment_status' => 'paid']), 'success', today()->format('F Y')],
            ],
            'filters' => $this->filterFields('Employee, payee or expense ID', [
                'category' => $this->select('Category', $all->pluck('category')->unique()->filter()->mapWithKeys(fn ($c) => [$c => $this->category($c)])->sort()->all()), 'type' => $this->select('Expense Type', AccountsLedger::EXPENSE_TYPES),
                'approval' => $this->select('Approval Status', array_diff_key(AccountsLedger::APPROVALS, ['cancelled' => 1])), 'payment_status' => $this->select('Payment Status', ['unpaid' => 'Unpaid', 'paid' => 'Paid']),
            ]), 'f' => $f,
            'buttons' => [['Add Expense', route('accounts.expenses.create', ['type' => 'expense']), 'accounts.expenses.create'], ['Add Reimbursement', route('accounts.expenses.create', ['type' => 'reimbursement']), 'accounts.expenses.create'], ['Add Staff Payout', route('accounts.expenses.create', ['type' => 'payout']), 'accounts.expenses.create']],
            'columns' => [
                'Expense ID' => fn ($r) => self::link($r['url'], $r['number']), 'Date' => fn ($r) => $r['date']->format('d M Y'), 'Employee / Payee' => fn ($r) => $r['payee'], 'Employee Role' => fn ($r) => $r['type'] === 'expense' ? '—' : self::role($r['employee_role']), 'Branch' => fn ($r) => $r['branch'], 'Category' => fn ($r) => $this->category($r['category']), 'Type' => fn ($r) => $r['type_label'], 'Source App' => fn ($r) => $r['source_label'],
                'Amount' => fn ($r) => self::money($r['amount']), 'Receipt' => fn ($r) => $r['attachment'] ? self::link(asset('storage/'.$r['attachment']), 'Open') : '—', 'Approval' => fn ($r) => self::badge($r['approval'], $r['approval_label']), 'Payment' => fn ($r) => self::badge($r['payment_status'], $r['payment_label']),
            ],
            'actions' => fn ($r) => array_filter([
                ['View', $r['url']],
                $r['approval'] === 'pending' && $can('accounts.expenses.decide') ? ['Approve', $r['url'].'?open=approve'] : null,
                $r['approval'] === 'pending' && $can('accounts.expenses.decide') ? ['Reject', $r['url'].'?open=reject'] : null,
                $r['approval'] === 'approved' && $r['payment_status'] === 'unpaid' && $can('accounts.expenses.pay') ? ['Mark as Paid', $r['url'].'?open=pay'] : null,
                $r['approval'] === 'draft' && $can('accounts.expenses.create') ? ['Edit Draft', route('accounts.expenses.create', ['type' => 'expense', 'draft' => $r['id']])] : null,
            ]),
            'rows' => $this->page($request, $rows),
        ]);
    }

    public function create(Request $request)
    {
        abort_if(AccountsAccess::lockedBranch() === 0, 403, 'Your account has no branch yet. Ask the Super Admin to set it in Accounts > Branch setup.');
        $type = in_array($request->input('type'), ['reimbursement', 'payout'], true) ? $request->input('type') : 'expense';
        $draft = null;
        if ($type === 'expense' && ctype_digit((string) $request->input('draft'))) {
            $draft = $this->find($this->ledger()->expenses(), 'expense:'.$request->input('draft'));
            abort_if($draft['approval'] !== 'draft', 422, 'Only a draft can be changed.');
        }

        return view('crm.accounts.module.expense-form', [
            'type' => $type, 'draft' => $draft, 'title' => ['expense' => 'Add Expense', 'reimbursement' => 'Add Reimbursement', 'payout' => 'Add Staff Payout'][$type],
            'categories' => ['expense' => CompanyExpense::CATEGORIES, 'reimbursement' => self::CLAIMS, 'payout' => self::PAYOUTS][$type],
            'staff' => $this->staffOptions(), 'branches' => AccountsAccess::isSuper() ? $this->branchOptions() : [], 'defaultBranch' => AccountsAccess::defaultBranchId(), 'modes' => $type === 'payout' ? self::PAYOUT_MODES : CompanyExpense::MODES, 'back' => $this->back('expenses'),
        ]);
    }

    public function store(Request $request)
    {
        $type = $request->validate(['type' => 'required|in:expense,reimbursement,payout'])['type'];
        $file = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120';
        $d = $request->validate([
            'category' => 'required|in:'.implode(',', array_keys(['expense' => CompanyExpense::CATEGORIES, 'reimbursement' => self::CLAIMS, 'payout' => self::PAYOUTS][$type])),
            'date' => 'required|date|before_or_equal:today', 'branch_id' => 'nullable|integer|exists:branches,id', 'amount' => 'required|numeric|min:0.01|max:99999999', 'reason' => 'required|string|max:500', 'remarks' => 'nullable|string|max:500', 'receipt' => $file,
            'save_as' => 'nullable|in:draft,submit', 'draft_id' => 'nullable|integer',
        ] + match ($type) {
            'expense' => ['payee' => 'required|string|max:255', 'mode' => 'nullable|in:'.implode(',', array_keys(CompanyExpense::MODES)), 'account' => 'nullable|string|max:100'],
            'reimbursement' => ['employee_id' => 'required|integer|exists:staff,id'],
            'payout' => ['employee_id' => 'required|integer|exists:staff,id', 'mode' => 'required|in:cash,upi,bank_transfer', 'payout_details' => 'required_unless:mode,cash|nullable|string|max:500'],
        }, ['payout_details.required_unless' => 'Enter the UPI ID or bank details for this payment mode.'], ['payee' => 'paid to', 'employee_id' => 'employee', 'reason' => 'reason']);
        if (isset($d['employee_id']) && ! isset($this->staffOptions()[$d['employee_id']])) {
            return back()->withInput()->withErrors(['employee_id' => 'This employee belongs to another branch.']);
        }
        $draftId = $type === 'expense' ? ($d['draft_id'] ?? null) : null;
        if ($draftId) {
            $this->find($this->ledger()->expenses(), "expense:{$draftId}");
        }

        // A staff entry goes to the employee's branch unless a Super Admin picks another one.
        $branch = $d['branch_id'] ?? (isset($d['employee_id']) ? \App\Models\Staff::whereKey($d['employee_id'])->value('branch_id') : null);
        [$t, $id] = $this->once($request, function () use ($request, $d, $type, $draftId, $branch) {
            $d['file'] = $request->file('receipt')?->store('receipts', 'public');

            return $this->entry()->saveExpense($type, $this->withAccount($d), $draftId, AccountsAccess::branchForNew($branch), $type === 'expense' && ($d['save_as'] ?? '') === 'draft');
        });

        return redirect()->route('accounts.expenses.show', [$t, $id])->with('success', ($d['save_as'] ?? '') === 'draft' ? 'Draft saved.' : 'Submitted for approval.');
    }

    public function show(string $type, int $id)
    {
        $r = $this->find($this->ledger()->expenses(), "{$type}:{$id}");
        $modals = [];
        if ($r['approval'] === 'draft' && PanelPermission::allowsRoute('accounts.expenses.submit')) {
            $modals[] = ['id' => 'submit', 'title' => 'Submit for Approval', 'action' => route('accounts.expenses.submit', $id), 'submit' => 'Submit for Approval', 'text' => 'After this the expense can no longer be changed.', 'fields' => []];
        }
        if ($r['approval'] === 'pending' && PanelPermission::allowsRoute('accounts.expenses.decide')) {
            $modals = $this->decisionModals(route('accounts.expenses.decide', [$type, $id]), strtolower($r['type_label']));
        }
        if ($r['approval'] === 'approved' && $r['payment_status'] === 'unpaid' && PanelPermission::allowsRoute('accounts.expenses.pay')) {
            $modals[] = ['submit' => 'Confirm Payment'] + $this->paymentModal(route('accounts.expenses.pay', [$type, $id]), 'Mark as Paid', ['Payee' => $r['payee'], 'Approved amount' => self::money($r['amount']), 'UPI / bank details' => $r['payout_details']], $r['amount'], $this->accountField(), $type === 'payout' ? self::PAYOUT_MODES : self::MODES);
        }
        $history = AccountsEntry::history($type, $id);

        return view('crm.accounts.module.show', [
            'heading' => $r['type_label'].' '.$r['number'], 'back' => $this->back('expenses'), 'status' => new \Illuminate\Support\HtmlString(self::badge($r['approval'], $r['approval_label']).' '.self::badge($r['payment_status'], $r['payment_label'])),
            'boxes' => [['Amount', $r['amount']]], 'links' => $r['approval'] === 'draft' && PanelPermission::allowsRoute('accounts.expenses.create') ? [['Edit Draft', route('accounts.expenses.create', ['type' => 'expense', 'draft' => $id])]] : [],
            'modals' => array_merge($modals, $this->branchModal($type, $id, $r['branch_id'])),
            'sections' => [
                'Expense Details' => ['Expense ID' => $r['number'], 'Date' => $r['date']->format('d M Y'), 'Type' => $r['type_label'], 'Category' => $this->category($r['category']), 'Reason' => $r['reason'], 'Source App' => $r['source_label'], 'Branch' => $r['branch'], 'Reject Reason' => $r['data']['reject_reason'] ?? null],
                'Payee and Payment' => ['Employee / Payee' => $r['payee'], 'Employee ID' => $r['type'] === 'expense' ? null : $r['employee_code'], 'Employee Role' => $r['type'] === 'expense' ? null : self::role($r['employee_role']), 'Entered By' => $r['type'] === 'expense' ? $r['employee'] : null, 'UPI / Bank Details' => $r['payout_details'], 'Paid On' => $r['payment_status'] === 'paid' ? $r['paid_on']->format('d M Y') : null, 'Payment Mode' => $r['mode'] === 'unknown' ? null : AccountsLedger::MODES[$r['mode']], 'Reference' => $r['reference'], 'Remarks' => $r['remarks']],
                'Record Details' => $this->recordFacts(['expense' => 'company_expenses', 'reimbursement' => 'staff_wallet', 'payout' => 'withdrawal_requests', 'commission' => 'sales_commission_payouts'][$type], $id, ['Record' => $r['type_label'].' #'.$id]),
            ],
            'files' => $r['attachment'] ? [['name' => 'Receipt', 'path' => $r['attachment']]] : [],
            'approvals' => $history->filter(fn ($h) => preg_match('/approved|rejected|approval/i', $h['text'])), 'history' => $history,
        ]);
    }

    public function submit(int $id)
    {
        $r = $this->find($this->ledger()->expenses(), "expense:{$id}");
        $this->entry()->submitExpense($id);

        return redirect($r['url'])->with('success', 'Submitted for approval.');
    }

    public function decide(Request $request, string $type, int $id)
    {
        $r = $this->find($this->ledger()->expenses(), "{$type}:{$id}");
        [$approve, $reason] = $this->decision($request);
        $this->entry()->decideExpense($type, $id, $approve, $reason);

        return redirect($r['url'])->with('success', $approve ? 'Approved. It can now be paid.' : 'Rejected.');
    }

    public function pay(Request $request, string $type, int $id)
    {
        $r = $this->find($this->ledger()->expenses(), "{$type}:{$id}");
        $d = $this->withAccount($request->validate(['mode' => 'required|in:'.implode(',', array_keys($type === 'payout' ? self::PAYOUT_MODES : self::MODES))] + $this->paymentRules()));
        $this->once($request, fn () => $this->entry()->payExpense($type, $id, $d));

        return redirect($r['url'])->with('success', 'Marked as paid.');
    }
}
