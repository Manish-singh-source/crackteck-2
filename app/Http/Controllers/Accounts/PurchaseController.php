<?php

namespace App\Http\Controllers\Accounts;

use App\Models\AccountAdjustment;
use App\Models\PurchaseRequest;
use App\Models\VendorBillItem;
use App\Models\VendorPurchaseOrder;
use App\Services\Accounts\AccountsAccess;
use App\Services\Accounts\AccountsEntry;
use App\Services\Accounts\AccountsLedger;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Purchases & Vendor Payments. A bill never changes stock; goods are taken in by the GRN. */
class PurchaseController extends AccountsController
{
    public function index(Request $request)
    {
        $f = $this->filters($request, ['search', 'payment', 'approval']);
        $ledger = $this->ledger();
        $rows = $ledger->filter($ledger->bills(), $f, ['vendor', 'number', 'po_number', 'grn']);
        $url = fn ($extra) => route('accounts.purchases.index', array_filter($extra + $f));
        $live = $rows->whereNotIn('approval', ['rejected', 'cancelled', 'draft']);

        return $this->listing($request, 'purchases', [
            'title' => 'Purchases & Vendor Payments', 'subtitle' => 'Vendor bills, approvals and payments.', 'route' => 'accounts.purchases.index',
            'boxes' => [
                ['Total Vendor Bills', $live->sum('total'), $url([]), 'primary', $live->count().' bills'],
                ['Pending Approval', $rows->where('approval', 'pending')->sum('total'), $url(['approval' => 'pending']), 'warning', $rows->where('approval', 'pending')->count().' bills'],
                ['Partially Paid', $rows->where('approval', 'approved')->where('payment', 'partial')->sum('total'), $url(['payment' => 'partial', 'approval' => 'approved']), 'info', $rows->where('approval', 'approved')->where('payment', 'partial')->count().' bills'],
                ['Total Payable', $rows->sum('balance'), route('accounts.outstanding.index', array_filter(['section' => 'vendor', 'from' => $f['from'], 'to' => $f['to'], 'branch' => $f['branch']])), 'danger', 'On approved bills'],
            ],
            'filters' => $this->filterFields('Vendor, bill no. or PO no.', ['payment' => $this->select('Payment Status', ['unpaid' => 'Unpaid', 'partial' => 'Partially Paid', 'paid' => 'Paid']), 'approval' => $this->select('Approval Status', AccountsLedger::APPROVALS)]), 'f' => $f,
            'buttons' => [['Add Vendor Bill', route('accounts.purchases.create'), 'accounts.purchases.create']],
            'columns' => [
                'Vendor' => fn ($r) => $r['vendor'], 'Vendor Invoice No.' => fn ($r) => self::link($r['url'], $r['number']), 'PO No.' => fn ($r) => $r['po_number'], 'GRN No.' => fn ($r) => $r['grn'], 'Purchase Date' => fn ($r) => $r['date']->format('d M Y'), 'Branch' => fn ($r) => $r['branch'],
                'Bill Amount' => fn ($r) => self::money($r['total']), 'Paid' => fn ($r) => self::money($r['paid']), 'Pending' => fn ($r) => self::money(max(0, $r['total'] - $r['paid'])), 'Due Date' => fn ($r) => $r['due_date']->format('d M Y'), 'Approval' => fn ($r) => self::badge($r['approval'], $r['approval_label']), 'Payment' => fn ($r) => $this->invoiceBadges($r),
            ],
            'actions' => fn ($r) => array_filter([
                ['View', $r['url']],
                $r['balance'] > 0 && PanelPermission::allowsRoute('accounts.purchases.pay') ? ['Make Payment', $r['url'].'?open=pay'] : null,
                $r['approval'] === 'pending' && PanelPermission::allowsRoute('accounts.purchases.decide') ? ['Approve', $r['url'].'?open=approve'] : null,
                $r['approval'] === 'pending' && PanelPermission::allowsRoute('accounts.purchases.decide') ? ['Reject', $r['url'].'?open=reject'] : null,
                $r['approval'] === 'draft' && PanelPermission::allowsRoute('accounts.purchases.edit') ? ['Edit Draft', route('accounts.purchases.edit', $r['id'])] : null,
            ]),
            'rows' => $this->page($request, $rows),
        ]);
    }

    public function show(int $id)
    {
        $ledger = $this->ledger();
        $r = $this->find($ledger->bills(), "bill:{$id}");
        $modals = [];
        if ($r['approval'] === 'pending' && PanelPermission::allowsRoute('accounts.purchases.decide')) {
            $modals = $this->decisionModals(route('accounts.purchases.decide', $id), 'vendor bill');
        }
        if ($r['balance'] > 0 && PanelPermission::allowsRoute('accounts.purchases.pay')) {
            $modals[] = $this->paymentModal(route('accounts.purchases.pay', $id), 'Make Payment', ['Vendor' => $r['vendor'], 'Bill No.' => $r['number'], 'Bill amount' => self::money($r['total']), 'Previously paid' => self::money($r['paid']), 'Balance' => self::money($r['balance'])], $r['balance'], $this->accountField());
        }
        $returns = AccountAdjustment::with('requester')->where('kind', 'purchase_return')->where('record_id', $id)->orderBy('id')->get();
        $pending = $returns->where('status', 'pending');
        $returnable = round($r['balance'] - $pending->sum('amount'), 2);
        if ($returnable > 0 && PanelPermission::allowsRoute('accounts.purchases.return')) {
            $modals[] = ['id' => 'return', 'title' => 'Purchase Return', 'action' => route('accounts.purchases.return', $id), 'submit' => 'Submit for Approval', 'text' => 'After approval the amount payable to the vendor goes down. Stock is not changed here; the Warehouse panel does that.', 'fields' => [
                'amount' => ['label' => 'Return Amount with GST (₹)', 'type' => 'number', 'max' => $returnable, 'required' => true, 'hint' => 'Up to '.self::money($returnable)],
                'reason' => ['label' => 'Products returned and reason', 'type' => 'textarea', 'required' => true],
            ]];
        }
        if ($pending->isNotEmpty() && PanelPermission::allowsRoute('accounts.purchases.return-decide')) {
            foreach ($this->decisionModals(route('accounts.purchases.return-decide', $pending->first()->id), 'purchase return of '.self::money($pending->first()->amount)) as $m) {
                $modals[] = ['id' => 'return'.$m['id']] + $m;
            }
        }
        $history = AccountsEntry::history('bill', $id);
        $items = VendorBillItem::where('vendor_purchase_order_id', $id)->get();
        $canReceive = ! $r['has_grn'] && $r['approval'] === 'approved' && PanelPermission::allowsRoute('grn.create');

        return view('crm.accounts.module.show', [
            'heading' => 'Vendor Bill '.$r['number'], 'back' => $this->back('purchases'), 'status' => new \Illuminate\Support\HtmlString(self::badge($r['approval'], $r['approval_label']).' '.$this->invoiceBadges($r)),
            'boxes' => [['Bill Amount', $r['total']], ['Paid', $r['paid']], ['Balance Payable', $r['balance']]],
            'returns' => $returns, 'links' => $r['approval'] === 'draft' && PanelPermission::allowsRoute('accounts.purchases.edit') ? [['Edit Draft', route('accounts.purchases.edit', $id)]] : ($canReceive ? [['Receive Goods (GRN)', route('grn.create', ['bill' => $id])]] : []),
            'modals' => array_merge($modals, $this->branchModal('bill', $id, $r['branch_id'])),
            'sections' => [
                'Bill Details' => ['Vendor Invoice No.' => $r['number'], 'PO No.' => $r['po_number'], 'Purchase Request' => PurchaseRequest::where('vendor_purchase_order_id', $id)->pluck('pr_number')->implode(', '), 'GRN No.' => $r['grn'], 'Goods Received' => $r['has_grn'] ? 'Yes, by GRN' : 'No GRN yet (stock is not changed by the bill)', 'Purchase Date' => $r['date']->format('d M Y'), 'Due Date' => $r['due_date']->format('d M Y'), 'Branch' => $r['branch'], 'Source' => 'CRM', 'Entered By' => $r['employee'] ?: '—', 'Bill before returns' => $r['returned'] > 0 ? self::money($r['gross']) : null, 'Purchase Returns' => $r['returned'] > 0 ? self::money($r['returned']) : null],
                'Vendor Details' => ['Vendor' => $r['vendor'], 'GSTIN' => $r['gstin'], 'Phone' => $r['phone'], 'Waiting to post on approval' => $r['approval'] !== 'approved' && ($r['data']['advance'] ?? 0) > 0 ? self::money($r['data']['advance']).' already paid' : null],
                'Record Details' => $this->recordFacts('vendor_purchase_orders', $id, ['Record' => 'Vendor Bill #'.$id, 'Vendor ID' => $r['vendor_id'], 'Employee ID' => $r['employee_code']]),
            ],
            'items' => $items->map(fn ($i) => ['name' => $i->description, 'desc' => null, 'qty' => (float) $i->quantity, 'price' => $i->unit_price, 'discount' => $i->discount_amount, 'rate' => $i->tax_rate, 'tax' => $i->tax_amount, 'total' => $i->line_total, 'unit' => null]), 'tax' => $r['tax'],
            'files' => $r['attachment'] ? [['name' => 'Vendor bill', 'path' => $r['attachment']]] : [],
            'payments' => $ledger->vendorPayments()->where('bill_key', $r['key']), 'approvals' => $history->filter(fn ($h) => preg_match('/approved|rejected|approval/i', $h['text'])), 'history' => $history,
        ]);
    }

    /** Warehouse purchase requests that have no bill yet (or this bill's own). */
    private function openRequests(?int $billId): \Illuminate\Support\Collection
    {
        return PurchaseRequest::with('product')->where('status', '!=', 'cancelled')->where(fn ($q) => $q->whereNull('vendor_purchase_order_id')->when($billId, fn ($w) => $w->orWhere('vendor_purchase_order_id', $billId)))->latest('id')->get();
    }

    private function form(array $extra)
    {
        abort_if(AccountsAccess::lockedBranch() === 0, 403, 'Your account has no branch yet. Ask the Super Admin to set it in Accounts > Branch setup.');

        return view('crm.accounts.module.bill-form', $extra + [
            'vendors' => DB::table('vendors')->whereNull('deleted_at')->orderBy('company_name')->get(['id', 'company_name', 'first_name', 'last_name', 'gst_no', 'address1', 'address2', 'city', 'state', 'pincode']),
            'products' => DB::table('products')->whereNull('deleted_at')->orderBy('product_name')->get(['id', 'product_name', 'cost_price as selling_price', 'tax', 'stock_quantity']),
            'branches' => AccountsAccess::isSuper() ? $this->branchOptions() : [], 'defaultBranch' => AccountsAccess::defaultBranchId(), 'modes' => self::MODES, 'back' => $this->back('purchases'),
        ]);
    }

    public function create()
    {
        return $this->form(['requests' => $this->openRequests(null), 'bill' => null, 'items' => collect(), 'row' => null]);
    }

    public function edit(int $id)
    {
        $r = $this->find($this->ledger()->bills(), "bill:{$id}");
        abort_if($r['approval'] !== 'draft', 422, 'Only a draft can be changed.');

        return $this->form(['requests' => $this->openRequests($id), 'bill' => VendorPurchaseOrder::findOrFail($id), 'items' => VendorBillItem::where('vendor_purchase_order_id', $id)->get(), 'row' => $r]);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id)
    {
        $this->find($this->ledger()->bills(), "bill:{$id}");

        return $this->save($request, $id);
    }

    private function save(Request $request, ?int $id)
    {
        $d = $request->validate([
            'vendor_id' => 'required|integer|exists:vendors,id', 'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/i'], 'branch_id' => 'nullable|integer|exists:branches,id',
            'invoice_number' => ['required', 'string', 'max:100', Rule::unique('vendor_purchase_orders', 'invoice_number')->where(fn ($q) => $q->where('vendor_id', $request->input('vendor_id'))->whereNotIn('po_status', ['rejected', 'cancelled'])->whereNull('deleted_at'))->ignore($id)],
            'purchase_request_id' => 'nullable|integer', 'po_number' => ['nullable', 'string', 'max:100', Rule::unique('vendor_purchase_orders', 'po_number')->where(fn ($q) => $q->whereNotIn('po_status', ['rejected', 'cancelled'])->whereNull('deleted_at'))->ignore($id)], 'grn' => 'nullable|string|max:100', 'purchase_date' => 'required|date|before_or_equal:today', 'due_date' => 'required|date|after_or_equal:purchase_date',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120', 'advance' => 'nullable|numeric|min:0', 'mode' => 'nullable|in:'.implode(',', array_keys(self::MODES)), 'reference' => 'nullable|string|max:100', 'save_as' => 'required|in:draft,submit',
        ] + InvoiceController::itemRules('numeric'), ['gstin.regex' => 'GSTIN must be 15 characters, for example 27ABCDE1234F1Z5.', 'po_number.unique' => 'This PO number is already used on another bill.', 'invoice_number.unique' => 'This bill number is already entered for this vendor.'], InvoiceController::itemNames());
        $total = AccountsEntry::lines($d['items'])['total'];
        if ($total > 99999999.99) {
            return back()->withInput()->withErrors(['items' => 'The bill total is too large.']);
        }
        if ($d['save_as'] === 'submit' && $total <= 0) {
            return back()->withInput()->withErrors(['items' => 'The bill total must be more than zero.']);
        }

        if (! empty($d['purchase_request_id'])) {
            $pr = $this->openRequests($id)->firstWhere('id', (int) $d['purchase_request_id']);
            if (! $pr || ($pr->vendor_id && (int) $pr->vendor_id !== (int) $d['vendor_id'])) {
                return back()->withInput()->withErrors(['purchase_request_id' => $pr ? 'This purchase request was ordered from another vendor.' : 'Choose a purchase request from the list.']);
            }
            $d['po_number'] = ($d['po_number'] ?? null) ?: $pr->pr_number;
        }

        $bill = $this->once($request, function () use ($request, $d, $id) {
            $d['file'] = $request->file('attachment')?->store('uploads/vendor-purchase-bills', 'public');

            return $this->entry()->saveBill($d, $id, AccountsAccess::branchForNew($d['branch_id'] ?? null), $d['save_as'] === 'draft');
        });

        return redirect()->route('accounts.purchases.show', $bill->id)->with('success', $d['save_as'] === 'draft' ? 'Draft saved.' : 'Bill submitted for approval.');
    }

    public function decide(Request $request, int $id)
    {
        $r = $this->find($this->ledger()->bills(), "bill:{$id}");
        [$approve, $reason] = $this->decision($request);
        $this->entry()->decideBill($id, $approve, $reason);

        return redirect($r['url'])->with('success', $approve ? 'Bill approved.' : 'Bill rejected.');
    }

    public function returnGoods(Request $request, int $id)
    {
        $r = $this->find($this->ledger()->bills(), "bill:{$id}");
        $d = $request->validate(['amount' => 'required|numeric|min:0.01|max:99999999', 'reason' => 'required|string|max:500']);
        $this->once($request, fn () => $this->entry()->requestReturn($id, round((float) $d['amount'], 2), $d['reason']));

        return redirect($r['url'])->with('success', 'Purchase return sent for approval.');
    }

    public function decideReturn(Request $request, int $return)
    {
        $a = AccountAdjustment::where('kind', 'purchase_return')->findOrFail($return);
        $r = $this->find($this->ledger()->bills(), "bill:{$a->record_id}");
        [$approve, $reason] = $this->decision($request);
        $this->entry()->decideAdjustment($a, $approve, $reason);

        return redirect($r['url'])->with('success', $approve ? 'Purchase return approved.' : 'Purchase return rejected.');
    }

    public function pay(Request $request, int $id)
    {
        $r = $this->find($this->ledger()->bills(), "bill:{$id}");
        $d = $this->withAccount($request->validate($this->paymentRules()));
        $this->once($request, fn () => $this->entry()->payBill($id, $d));

        return redirect($r['url'])->with('success', 'Vendor payment saved.');
    }
}
