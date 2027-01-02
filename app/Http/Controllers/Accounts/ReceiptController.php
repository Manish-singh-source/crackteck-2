<?php

namespace App\Http\Controllers\Accounts;

use App\Models\AccountRecord;
use App\Services\Accounts\AccountsEntry;
use App\Services\Accounts\AccountsLedger;
use App\Support\PanelPermission;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Receipts & Collections: gateway, app and office payments, and cash that staff must hand over. */
class ReceiptController extends AccountsController
{
    public function index(Request $request)
    {
        $f = $this->filters($request, ['search', 'source', 'mode', 'status', 'employee_id']);
        $ledger = $this->ledger();
        $rows = $ledger->filter($ledger->receipts(), $f, ['number', 'invoice_number', 'ref', 'customer', 'reference', 'employee']);
        $url = fn ($extra) => route('accounts.receipts.index', array_filter($extra + $f));
        $held = $rows->whereIn('status', ['pending_handover', 'disputed']);
        $cash = $rows->where('mode', 'cash')->sum('net');

        return $this->listing($request, 'receipts', [
            'title' => 'Receipts & Collections', 'subtitle' => 'Money received from customers, and cash waiting for handover.', 'route' => 'accounts.receipts.index',
            'boxes' => [
                ['Total Received', $rows->sum('net'), $url([]), 'primary', 'After refunds; failed and pending are not counted'],
                ['Online Payments', $rows->sum('net') - $cash, $url([]), 'info', 'UPI, card, bank, cheque and gateway'],
                ['Cash Collections', $cash, $url(['mode' => 'cash']), 'success', 'Confirmed by Accounts'],
                ['Pending Cash Handover', $held->sum('amount'), $url(['status' => 'pending_handover']), 'warning', $held->count().' collections still with staff'],
            ],
            'filters' => $this->filterFields('Receipt, invoice, customer or reference', ['source' => $this->select('Source App', AccountsLedger::SOURCES), 'mode' => $this->select('Payment Mode', AccountsLedger::MODES), 'status' => $this->select('Collection Status', AccountsLedger::RECEIPT_STATUSES)]), 'f' => $f,
            'buttons' => [['Record Receipt', route('accounts.receipts.create'), 'accounts.receipts.create']],
            'columns' => [
                'Receipt No.' => fn ($r) => self::link($r['url'], $r['number']), 'Date' => fn ($r) => $r['date']->format('d M Y'), 'Customer' => fn ($r) => $r['customer'], 'Invoice / Order ID' => fn ($r) => self::link($r['invoice_url'], $r['invoice_number']), 'Source App' => fn ($r) => $r['source_label'],
                'Collected By' => fn ($r) => $r['employee'] ?: '—', 'Branch' => fn ($r) => $r['branch'], 'Amount' => fn ($r) => self::money($r['is_refund'] ? -$r['amount'] : $r['amount']), 'Mode' => fn ($r) => $r['mode_label'], 'Status' => fn ($r) => self::badge($r['status'], $r['status_label']),
            ],
            'actions' => fn ($r) => array_filter([
                ['View', $r['url']],
                in_array($r['status'], ['pending_handover', 'disputed'], true) && PanelPermission::allowsRoute('accounts.receipts.handover') ? ['Confirm Cash Handover', $r['url'].'?open=handover'] : null,
                $r['origin'] === 'app_payments' && $r['status'] === 'pending_confirmation' && PanelPermission::allowsRoute('accounts.receipts.app-decide') ? ['Confirm Payment', $r['url'].'?open=approve'] : null,
                $r['status'] === 'refund_pending' && PanelPermission::allowsRoute('accounts.invoices.refund-decide') ? ['Approve Refund', $r['url'].'?open=approve'] : null,
                $r['status'] === 'refund_approved' && PanelPermission::allowsRoute('accounts.invoices.refund-pay') ? ['Pay Refund', $r['url'].'?open=refundpay'] : null,
                $this->printable($r) && PanelPermission::allowsRoute('accounts.receipts.download') ? ['Download Receipt', route('accounts.receipts.download', [$r['origin'], $r['id']])] : null,
            ]),
            'rows' => $this->page($request, $rows),
        ]);
    }

    /** A receipt is given only for money that really came in. */
    private function printable(array $r): bool
    {
        return $r['credit'] > 0;
    }

    public function create(Request $request)
    {
        $open = $this->ledger()->invoices()->filter(fn ($r) => $r['balance'] > 0);

        return view('crm.accounts.module.receipt-form', [
            'invoices' => $open->values(), 'chosen' => is_string($request->input('invoice')) ? $request->input('invoice') : null, 'staff' => $this->staffOptions(), 'modes' => self::MODES, 'back' => $this->back('receipts'),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate($this->paymentRules() + ['invoice' => 'required|string|max:40', 'employee_id' => 'nullable|integer|exists:staff,id'], [], ['invoice' => 'invoice / order / service']);
        $sale = $this->ledger()->invoices()->get($d['invoice']);
        if (! $sale) {
            return back()->withInput()->withErrors(['invoice' => 'Choose an invoice from the list.']);
        }
        $key = $this->once($request, fn () => $this->entry()->receive($sale, $d));

        return redirect()->route('accounts.receipts.show', explode(':', $key))->with('success', str_starts_with($key, 'cash_received') ? 'Cash recorded. Confirm it here when the staff member hands it over.' : 'Receipt recorded.');
    }

    public function show(string $origin, string $id)
    {
        $r = $this->find($this->ledger()->receipts(), "{$origin}:{$id}");
        $data = $origin === 'cash_received' ? (AccountRecord::for($origin, (int) $id)->data ?? []) : [];
        $verifier = ($data['verified_by'] ?? null) ? \App\Models\Staff::find($data['verified_by']) : null;
        $modals = [];
        if (in_array($r['status'], ['pending_handover', 'disputed'], true) && PanelPermission::allowsRoute('accounts.receipts.handover')) {
            $facts = ['Employee' => $r['employee'].($r['employee_code'] ? " ({$r['employee_code']})" : ''), 'Branch' => $r['branch'], 'Invoice / Order' => $r['invoice_number'], 'Amount collected' => self::money($r['amount']), 'Verified by' => trim(auth('staff_web')->user()->first_name.' '.auth('staff_web')->user()->last_name)];
            $fields = [
                'handed_over' => ['label' => 'Amount Handed Over (₹)', 'type' => 'number', 'value' => number_format($r['amount'], 2, '.', ''), 'max' => $r['amount'], 'required' => true],
                'handover_date' => ['label' => 'Handover Date', 'type' => 'date', 'value' => today()->toDateString(), 'max' => today()->toDateString(), 'required' => true],
            ];
            $modals = [
                ['id' => 'handover', 'title' => 'Confirm Cash Handover', 'action' => route('accounts.receipts.handover', $id), 'hidden' => ['decision' => 'confirm'], 'submit' => 'Confirm Handover', 'facts' => $facts, 'fields' => $fields + (\App\Services\CashHandoverCode::required(\App\Models\CashReceived::findOrFail($id)) ? ['handover_code' => ['label' => 'Handover Code (from the engineer\'s app)', 'type' => 'text', 'required' => true]] : []) + ['remarks' => ['label' => 'Remarks', 'type' => 'textarea']]],
                ['id' => 'dispute', 'title' => 'Reject / Dispute Handover', 'action' => route('accounts.receipts.handover', $id), 'hidden' => ['decision' => 'dispute'], 'submit' => 'Save Dispute', 'danger' => true, 'facts' => $facts, 'text' => 'The cash stays with the staff member until the handover is confirmed.', 'fields' => $fields + ['remarks' => ['label' => 'Reason', 'type' => 'textarea', 'required' => true]]],
            ];
        }

        if ($origin === 'account_adjustments') {
            $modals = $this->refundModals($r);
        }
        if ($origin === 'app_payments' && $r['status'] === 'pending_confirmation' && PanelPermission::allowsRoute('accounts.receipts.app-decide')) {
            $action = route('accounts.receipts.app-decide', $id);
            $modals = [
                ['id' => 'approve', 'title' => 'Confirm Payment', 'action' => $action, 'hidden' => ['decision' => 'approve'], 'submit' => 'Confirm Payment', 'text' => 'First check that '.self::money($r['amount']).' has reached the bank or gateway account. The invoice is then updated.', 'fields' => []],
                ['id' => 'reject', 'title' => 'Payment Not Received', 'action' => $action, 'hidden' => ['decision' => 'reject'], 'submit' => 'Reject Payment', 'danger' => true, 'fields' => ['reason' => ['label' => 'Reason', 'type' => 'textarea', 'required' => true]]],
            ];
        }
        $table = ['app_payments' => 'account_app_payments', 'parts' => 'service_request_product_request_parts', 'earlier' => null];

        return view('crm.accounts.module.show', [
            'heading' => ($r['is_refund'] ? 'Refund ' : 'Receipt ').$r['number'], 'back' => $this->back('receipts'), 'status' => self::badge($r['status'], $r['status_label']),
            'boxes' => [[$r['is_refund'] ? 'Refund Amount' : 'Amount', $r['amount']], ['Counted as Received', $r['net']]],
            'links' => $this->printable($r) && PanelPermission::allowsRoute('accounts.receipts.download') ? [['Download Receipt', route('accounts.receipts.download', [$origin, $id])]] : [],
            'modals' => array_merge($modals, is_int($r['id']) && ! $r['is_refund'] && ! in_array($origin, ['parts', 'account_adjustments', 'app_payments'], true) ? $this->branchModal($origin, $id, $r['branch_id']) : []),
            'sections' => [
                'Receipt Details' => ['Receipt No.' => $r['number'], 'Date' => $r['date']->format('d M Y, h:i A'), 'Mode' => $r['mode_label'], 'Transaction / Reference' => $r['reference'] ?: '—', 'Source App' => $r['source_label'], 'Source Record' => $origin.' #'.$id, 'Branch' => $r['branch'], 'Collected By' => $r['employee'] ?: '—', 'Remarks' => $r['remarks']],
                'Customer Details' => ['Customer' => $r['customer'], 'Phone' => $r['phone'], 'Invoice / Order' => self::link(PanelPermission::allowsRoute('accounts.invoices.show') ? $r['invoice_url'] : null, $r['invoice_number'])],
                'Record Details' => $this->recordFacts(array_key_exists($origin, $table) ? $table[$origin] : $origin, $id, ['Customer ID' => $r['customer_id'], 'Employee ID' => $r['employee_code']]),
            ] + (isset($data['handed_over']) ? ['Cash Handover' => ['Amount Collected' => self::money($r['amount']), 'Amount Handed Over' => self::money($data['handed_over']), 'Handover Date' => $data['handover_date'] ?? null, 'Verified By' => $verifier ? trim($verifier->first_name.' '.$verifier->last_name) : null, 'Remarks' => $data['handover_remarks'] ?? null]] : []),
            'history' => AccountsEntry::history($origin, $id),
        ]);
    }

    public function handover(Request $request, int $id)
    {
        $r = $this->find($this->ledger()->receipts(), "cash_received:{$id}");
        $d = $request->validate(['decision' => 'required|in:confirm,dispute', 'handed_over' => 'required|numeric|min:0', 'handover_date' => 'required|date|before_or_equal:today', 'remarks' => 'required_if:decision,dispute|nullable|string|max:500']);
        if ($d['decision'] === 'dispute') {
            $this->entry()->disputeCash($id, $d);

            return redirect($r['url'])->with('success', 'Handover marked as disputed. The cash is still with the staff member.');
        }
        if (abs((float) $d['handed_over'] - $r['amount']) >= 0.01) {
            return back()->withInput()->withErrors(['handed_over' => 'The full '.self::money($r['amount']).' must be handed over to confirm. If the amount is different, use Reject / Dispute.']);
        }
        \App\Services\CashHandoverCode::check(\App\Models\CashReceived::findOrFail($id), $request->input('handover_code'));
        $this->entry()->settleCash($id, $d);

        return redirect($r['url'])->with('success', 'Cash handover confirmed.');
    }

    public function decideApp(Request $request, int $id)
    {
        if (\App\Models\AccountAppPayment::whereKey($id)->where('status', 'confirmed')->exists()) {
            return redirect()->route('accounts.receipts.index')->with('error', 'This payment is already confirmed.'); // double click
        }
        $r = $this->find($this->ledger()->receipts(), "app_payments:{$id}");
        [$ok, $reason] = $this->decision($request);
        $app = app(\App\Services\Accounts\AppPayments::class);
        $ok ? $app->confirm($id) : $app->reject($id, $reason);

        return redirect()->route('accounts.receipts.index')->with('success', $ok ? "Payment for {$r['invoice_number']} confirmed." : 'Payment rejected. The invoice balance is unchanged.');
    }

    public function download(string $origin, string $id)
    {
        $r = $this->find($this->ledger()->receipts(), "{$origin}:{$id}");
        abort_unless($this->printable($r), 422, 'A receipt is available only for money that was received.');

        return Pdf::loadView('crm.accounts.module.receipt-pdf', compact('r'))->download($r['number'].'.pdf');
    }
}
