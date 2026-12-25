<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsEntry;
use App\Services\Accounts\AccountsLedger;
use App\Support\PanelPermission;
use App\Support\RequestDate;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Shared by the seven Accounts screens: filters, branch limits, paging and double-click protection. */
abstract class AccountsController extends Controller
{
    protected const STATUS_COLOURS = [
        'paid' => 'success', 'received' => 'success', 'confirmed' => 'success', 'approved' => 'success', 'partial' => 'warning', 'pending' => 'warning', 'pending_confirmation' => 'warning',
        'pending_handover' => 'warning', 'unpaid' => 'danger', 'failed' => 'danger', 'rejected' => 'danger', 'disputed' => 'danger', 'overdue' => 'danger',
        'draft' => 'secondary', 'cancelled' => 'secondary', 'refunded' => 'info', 'refund_pending' => 'warning', 'refund_approved' => 'warning', 'refund_rejected' => 'danger',
    ];

    protected const MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank Transfer', 'cheque' => 'Cheque', 'online' => 'Online'];

    protected function ledger(): AccountsLedger
    {
        return app(AccountsLedger::class);
    }

    /** Filter values of the page; a bad date or another branch's id is simply ignored. */
    protected function filters(Request $request, array $keys): array
    {
        $f = [];
        foreach ($keys as $key) {
            $value = $request->input($key);
            $f[$key] = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        }
        $f['from'] = RequestDate::get($request, 'from')?->toDateString();
        $f['to'] = RequestDate::get($request, 'to')?->toDateString();
        $f['branch'] = AccountsAccess::isSuper() && ctype_digit((string) $request->input('branch')) ? (int) $request->input('branch') : null;

        return $f;
    }

    protected function page(Request $request, Collection $rows, int $per = 20): LengthAwarePaginator
    {
        $page = max(1, (int) (is_scalar($request->input('page')) ? $request->input('page') : 1));

        return new LengthAwarePaginator($rows->forPage($page, $per)->values(), $rows->count(), $per, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    /** Render a list screen and remember its filters for the "back" link. */
    protected function listing(Request $request, string $screen, array $data)
    {
        session(["accounts.back.{$screen}" => $request->fullUrl()]);

        return view('crm.accounts.module.list', $data + ['needsBranch' => AccountsAccess::lockedBranch() === 0]);
    }

    protected function back(string $screen): string
    {
        return session("accounts.back.{$screen}") ?: route("accounts.{$screen}.index");
    }

    /** The record, or 404 when it does not exist or belongs to another branch. */
    protected function find(Collection $rows, string $key): array
    {
        return $rows->get($key) ?? abort(404);
    }

    /** Runs a save once: a double click or browser resend of the same form is refused. */
    protected function once(Request $request, callable $save): mixed
    {
        $key = 'accounts-form:'.auth('staff_web')->id().':'.(is_string($request->input('form_key')) ? $request->input('form_key') : '');
        if ($request->filled('form_key') && ! Cache::add($key, 1, now()->addDay())) {
            throw ValidationException::withMessages(['form_key' => 'This form was already saved. Open the list to see the entry.']);
        }
        try {
            return $save();
        } catch (\Throwable $e) {
            Cache::forget($key); // nothing was saved, so it may be sent again

            throw $e;
        }
    }

    protected function branchOptions(): array
    {
        return AccountsAccess::branches()->all();
    }

    protected function staffOptions(): array
    {
        $locked = AccountsAccess::lockedBranch();

        return DB::table('staff')->whereNull('deleted_at')->when($locked, fn ($q) => $q->where(fn ($w) => $w->where('branch_id', $locked)
            ->when(AccountsAccess::defaultBranchId() === $locked, fn ($x) => $x->orWhereNull('branch_id'))))
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'staff_code'])
            ->mapWithKeys(fn ($s) => [$s->id => trim("{$s->first_name} {$s->last_name}").($s->staff_code ? " ({$s->staff_code})" : '')])->all();
    }

    protected function customerOptions(): array
    {
        return DB::table('customers')->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone'])
            ->mapWithKeys(fn ($c) => [$c->id => trim("{$c->first_name} {$c->last_name}").($c->phone ? " · {$c->phone}" : '')])->all();
    }

    /** Standard filters of a list: search, dates and (Super Admin only) branch, then the screen's own ones. */
    protected function filterFields(string $searchHint, array $own): array
    {
        $fields = ['search' => ['label' => 'Search', 'type' => 'text', 'hint' => $searchHint], 'from' => ['label' => 'Date From', 'type' => 'date'], 'to' => ['label' => 'Date To', 'type' => 'date']];
        if (AccountsAccess::isSuper()) {
            $fields['branch'] = ['label' => 'Branch', 'type' => 'select', 'options' => $this->branchOptions()];
        }

        return $fields + $own;
    }

    protected function select(string $label, array $options): array
    {
        return ['label' => $label, 'type' => 'select', 'options' => $options];
    }

    // ------------------------------------------------------------ small pieces of HTML for tables

    public static function money(float|int|string|null $v): string
    {
        return ($v < 0 ? '-' : '').'₹'.number_format(abs((float) $v), 2);
    }

    public static function badge(string $status, string $label): HtmlString
    {
        return new HtmlString('<span class="badge bg-'.(self::STATUS_COLOURS[$status] ?? 'secondary').'">'.e($label).'</span>');
    }

    /** False for a link to an Accounts list or record that this person's role may not open. */
    public static function canOpen(string $url): bool
    {
        if (! preg_match('#/crm/accounts/(invoices|purchases|receipts|expenses|outstanding|reports)(/.+)?$#', (string) parse_url($url, PHP_URL_PATH), $m)) {
            return true;
        }
        if (isset($m[2]) && preg_match('#/(create|edit|download|statement|export)$#', $m[2])) {
            return true; // these buttons have their own permission check
        }

        return PanelPermission::allowsRoute("accounts.{$m[1]}.".(isset($m[2]) ? 'show' : 'index'));
    }

    public static function link(?string $url, ?string $text): HtmlString|string
    {
        return $url && self::canOpen($url) ? new HtmlString('<a href="'.e($url).'">'.e($text ?: '—').'</a>') : ($text ?: '—');
    }

    protected function invoiceBadges(array $r): HtmlString
    {
        return new HtmlString(self::badge($r['status'], $r['status_label']).($r['overdue'] ? ' '.self::badge('overdue', 'Overdue') : ''));
    }

    // ------------------------------------------------------------ pop-up forms shared by several screens

    protected function paymentModal(string $action, string $title, array $facts, float $balance, array $extra = [], array $modes = self::MODES): array
    {
        return ['id' => 'pay', 'title' => $title, 'action' => $action, 'facts' => $facts, 'submit' => 'Save Payment', 'fields' => [
            'amount' => ['label' => 'Payment Amount (₹)', 'type' => 'number', 'value' => number_format($balance, 2, '.', ''), 'max' => $balance, 'required' => true],
            'paid_on' => ['label' => 'Payment Date', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true, 'max' => today()->toDateString()],
            'mode' => ['label' => 'Payment Mode', 'type' => 'select', 'options' => $modes, 'value' => 'cash', 'required' => true],
        ] + $extra + [
            'reference' => ['label' => 'UTR / Cheque / Reference No.', 'type' => 'text'],
            'remarks' => ['label' => 'Remarks', 'type' => 'textarea'],
        ]];
    }

    protected function paymentRules(): array
    {
        return [
            'amount' => 'required|numeric|min:0.01|max:9999999999', 'paid_on' => 'required|date|before_or_equal:today', 'mode' => 'required|in:'.implode(',', array_keys(self::MODES)),
            'reference' => 'nullable|string|max:100', 'remarks' => 'nullable|string|max:500', 'account' => 'nullable|string|max:100',
        ];
    }

    protected function decisionModals(string $action, string $what): array
    {
        return [
            ['id' => 'approve', 'title' => "Approve {$what}", 'action' => $action, 'hidden' => ['decision' => 'approve'], 'submit' => 'Approve', 'text' => "Approve this {$what}?", 'fields' => []],
            ['id' => 'reject', 'title' => "Reject {$what}", 'action' => $action, 'hidden' => ['decision' => 'reject'], 'submit' => 'Reject', 'danger' => true, 'fields' => ['reason' => ['label' => 'Reason', 'type' => 'textarea', 'required' => true]]],
        ];
    }

    /** Approve / reject / pay buttons of a refund request, for those who may use them. $r is its row in Receipts. */
    protected function refundModals(array $r): array
    {
        $can = fn (string $route) => PanelPermission::allowsRoute($route);
        if ($r['status'] === 'refund_pending' && $can('accounts.invoices.refund-decide')) {
            return $this->decisionModals(route('accounts.invoices.refund-decide', $r['id']), 'refund of '.self::money($r['amount']));
        }
        if ($r['status'] === 'refund_approved' && $can('accounts.invoices.refund-pay')) {
            return [['id' => 'refundpay', 'title' => 'Pay Refund', 'action' => route('accounts.invoices.refund-pay', $r['id']), 'submit' => 'Confirm Payment', 'facts' => ['Customer' => $r['customer'], 'Invoice' => $r['invoice_number'], 'Refund amount' => self::money($r['amount']), 'Reason' => $r['remarks']], 'fields' => [
                'paid_on' => ['label' => 'Payment Date', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true, 'max' => today()->toDateString()],
                'mode' => ['label' => 'Payment Mode', 'type' => 'select', 'options' => self::MODES, 'value' => 'cash', 'required' => true],
                'reference' => ['label' => 'UTR / Cheque / Reference No.', 'type' => 'text'],
            ]]];
        }

        return [];
    }

    /** IDs and dates every record carries. */
    protected function recordFacts(?string $table, int|string $id, array $ids = []): array
    {
        $row = $table ? DB::table($table)->where('id', $id)->first(['created_at', 'updated_at']) : null;
        $at = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d M Y, h:i A') : null;

        return array_filter($ids) + ['Created Date' => $at($row?->created_at), 'Updated Date' => $at($row?->updated_at)];
    }

    protected function decision(Request $request): array
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required_if:decision,reject|nullable|string|max:500']);

        return [$d['decision'] === 'approve', $d['reason'] ?? null];
    }

    /** Account name typed on a payment is kept with its remarks. */
    protected function withAccount(array $d): array
    {
        if (! empty($d['account'])) {
            $d['remarks'] = trim('Account: '.$d['account'].'. '.($d['remarks'] ?? ''));
        }

        return $d;
    }

    protected function accountField(): array
    {
        return ['account' => ['label' => 'Cash / Bank Account', 'type' => 'text', 'hint' => 'e.g. Cash counter, HDFC current']];
    }

    protected function entry(): AccountsEntry
    {
        return app(AccountsEntry::class);
    }

    /** Super Admin can move a record to another branch from its page. */
    protected function branchModal(string $type, int|string $id, ?int $current): array
    {
        return AccountsAccess::isSuper() ? [['id' => 'branch', 'title' => 'Change Branch', 'action' => route('accounts.record-branch'), 'hidden' => ['record_type' => $type, 'record_id' => $id], 'submit' => 'Save', 'fields' => [
            'branch_id' => ['label' => 'Branch', 'type' => 'select', 'options' => $this->branchOptions(), 'value' => $current, 'required' => true],
        ]]] : [];
    }
}
