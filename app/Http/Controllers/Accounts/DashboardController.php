<?php

namespace App\Http\Controllers\Accounts;

use App\Models\AccountRecord;
use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsEntry;
use App\Support\PanelPermission;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends AccountsController
{
    public function index(Request $request)
    {
        $f = $this->filters($request, []);
        if (! $request->hasAny(['from', 'to'])) {
            $f['from'] = today()->startOfMonth()->toDateString();
            $f['to'] = today()->toDateString();
        }
        $ledger = $this->ledger();
        $from = $f['from'] ? Carbon::parse($f['from']) : null;
        $to = $f['to'] ? Carbon::parse($f['to']) : null;
        $t = $ledger->totals($from, $to, $f['branch']);
        $q = array_filter($f);

        $boxes = [
            ['Total Sales', $t['sales'], route('accounts.invoices.index', $q), 'primary'],
            ['Amount Received', $t['received'], route('accounts.receipts.index', $q), 'success'],
            ['Total Purchases', $t['purchases'], route('accounts.purchases.index', $q + ['approval' => 'approved']), 'info'],
            ['Total Expenses', $t['expenses'], route('accounts.expenses.index', $q + ['approval' => 'approved']), 'warning'],
            ['Customer Outstanding', $t['customer_due'], route('accounts.outstanding.index', $q + ['section' => 'customer']), 'danger'],
            ['Vendor Outstanding', $t['vendor_due'], route('accounts.outstanding.index', $q + ['section' => 'vendor']), 'danger'],
            ['Cash Balance', $t['cash'], route('accounts.reports.index', $q + ['report' => 'cash-bank', 'account' => 'cash']), 'success'],
            ['Bank Balance', $t['bank'], route('accounts.reports.index', $q + ['report' => 'cash-bank', 'account' => 'bank']), 'primary'],
        ];
        // Only the figures and transactions whose own screen this role may open.
        $boxes = array_values(array_filter($boxes, fn ($box) => self::canOpen($box[2])));
        $screens = array_filter(['receipts', 'purchases', 'expenses'], fn ($s) => PanelPermission::allowsRoute("accounts.{$s}.index"));
        $recent = $ledger->filter($ledger->transactions(), $f)->filter(fn ($t) => in_array(match ($t['type']) {
            'Customer Receipt', 'Customer Refund' => 'receipts',
            'Vendor Payment' => 'purchases',
            default => 'expenses',
        }, $screens, true))->take(10);
        $branches = collect();
        if (AccountsAccess::isSuper()) {
            foreach (AccountsAccess::branches()->when($f['branch'], fn ($c) => $c->only([$f['branch']])) as $id => $name) {
                $branches->push(['id' => $id, 'name' => $name] + $ledger->totals($from, $to, $id));
            }
        }

        return view('crm.accounts.module.dashboard', ['f' => $f, 'boxes' => $boxes, 'recent' => $recent, 'branches' => $branches, 'branchOptions' => AccountsAccess::isSuper() ? $this->branchOptions() : [], 'needsBranch' => AccountsAccess::lockedBranch() === 0]);
    }

    // ------------------------------------------------------------ branch setup (Super Admin)

    public function settings()
    {
        abort_unless(AccountsAccess::isSuper(), 403);

        return view('crm.accounts.module.settings', [
            'branches' => DB::table('branches as b')->leftJoin('account_opening_balances as o', 'o.branch_id', '=', 'b.id')->where('b.status', 'active')->orderBy('b.id')->get(['b.id', 'b.name', 'b.code', 'o.cash', 'o.bank']),
            'staff' => DB::table('staff')->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'staff_code', 'staff_role', 'branch_id']),
            'default' => AccountsAccess::defaultBranchId(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        abort_unless(AccountsAccess::isSuper(), 403);
        $d = $request->validate([
            'staff_branch' => 'nullable|array', 'staff_branch.*' => 'nullable|integer|exists:branches,id',
            'opening' => 'nullable|array', 'opening.*' => 'array:cash,bank', 'opening.*.cash' => 'nullable|numeric|between:-9999999999,9999999999', 'opening.*.bank' => 'nullable|numeric|between:-9999999999,9999999999',
        ], [], ['staff_branch.*' => 'branch', 'opening.*.cash' => 'opening cash', 'opening.*.bank' => 'opening bank']);

        DB::transaction(function () use ($d) {
            $ledger = null;
            foreach (DB::table('staff')->whereIn('id', array_keys($d['staff_branch'] ?? []))->get(['id', 'first_name', 'branch_id']) as $s) {
                $new = $d['staff_branch'][$s->id] ? (int) $d['staff_branch'][$s->id] : null;
                if ($new === ($s->branch_id ? (int) $s->branch_id : null)) {
                    continue;
                }
                if ($s->branch_id) {
                    // Transferred: what they did so far stays with the branch they did it for.
                    $ledger ??= $this->ledger();
                    foreach ([[$ledger->invoices(), 'type'], [$ledger->receipts(), 'origin'], [$ledger->bills(), null], [$ledger->expenses(), 'type']] as [$rows, $type]) {
                        foreach ($rows->where('branch_from_employee', $s->id) as $r) {
                            if (is_int($r['id'])) {
                                AccountRecord::put($type ? $r[$type] : 'bill', $r['id'], ['branch_id' => $s->branch_id]);
                            }
                        }
                    }
                }
                DB::table('staff')->where('id', $s->id)->update(['branch_id' => $new, 'updated_at' => now()]);
                AccountsEntry::log('staff', $s->id, "Branch of {$s->first_name} changed", ['from' => $s->branch_id, 'to' => $new]);
            }
            foreach (DB::table('branches')->whereIn('id', array_keys($d['opening'] ?? []))->pluck('id') as $id) {
                $values = ['cash' => (float) ($d['opening'][$id]['cash'] ?? 0), 'bank' => (float) ($d['opening'][$id]['bank'] ?? 0)];
                $old = DB::table('account_opening_balances')->where('branch_id', $id)->first();
                if ((float) ($old->cash ?? 0) !== $values['cash'] || (float) ($old->bank ?? 0) !== $values['bank']) {
                    DB::table('account_opening_balances')->updateOrInsert(['branch_id' => $id], $values + ['updated_by' => auth('staff_web')->id(), 'updated_at' => now(), 'created_at' => $old->created_at ?? now()]);
                    AccountsEntry::log('branch', $id, 'Opening balance changed', $values);
                }
            }
        });

        return redirect()->route('accounts.settings')->with('success', 'Branch setup saved.');
    }

    public function recordBranch(Request $request)
    {
        abort_unless(AccountsAccess::isSuper(), 403);
        $d = $request->validate([
            'record_type' => 'required|in:order,service,part,amc,invoice,manual,bill,expense,reimbursement,payout,commission,cash_received,payments,order_payments,service_request_payments,remote_amc_payments,account_payments',
            'record_id' => 'required|integer|min:1', 'branch_id' => 'required|integer|exists:branches,id',
        ]);
        AccountRecord::put($d['record_type'], (int) $d['record_id'], ['branch_id' => (int) $d['branch_id']]);
        AccountsEntry::log($d['record_type'], $d['record_id'], 'Branch changed to '.AccountsAccess::branches()->get((int) $d['branch_id']));

        return back()->with('success', 'Branch changed.');
    }
}
