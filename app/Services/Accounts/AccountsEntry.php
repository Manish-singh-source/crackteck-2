<?php

namespace App\Services\Accounts;

use App\Http\Controllers\SalesInvoicingController;
use App\Models\AccountAdjustment;
use App\Models\AccountPayment;
use App\Models\AccountRecord;
use App\Models\CashReceived;
use App\Models\CompanyExpense;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\PurchaseRequest;
use App\Models\ServiceRequestPayment;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\StaffWallet;
use App\Models\VendorBillItem;
use App\Models\VendorPurchaseOrder;
use App\Models\WithdrawalRequest;
use App\Services\CustomerPaymentService;
use App\Services\SparePartWorkflowService;
use App\Services\Warehouse\InvoiceStock;
use App\Services\Warehouse\Serials;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/** Everything the Accounts screens save. Amounts are re-checked under a lock, so two people cannot pay the same balance. */
class AccountsEntry
{
    /** Field staff keep cash until they hand it over. */
    private const FIELD_ROLES = ['delivery_man', 'engineer', 'sales_person'];

    public const SALE_TABLES = ['order' => 'orders', 'service' => 'service_request_quotations', 'amc' => 'amcs', 'invoice' => 'quotation_invoices', 'manual' => 'invoices', 'part' => 'service_request_product_request_parts'];

    public function __construct(private CustomerPaymentService $payments) {}

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ------------------------------------------------------------ audit log

    public static function log(string $type, int|string $id, string $text, array $extra = []): void
    {
        activity('accounts')->causedBy(auth('staff_web')->user())->withProperties(['record' => "{$type}:{$id}", 'ip' => request()->ip()] + $extra)->log($text);
    }

    public static function history(string $type, int|string $id): Collection
    {
        return Activity::inLog('accounts')->where('properties->record', "{$type}:{$id}")->with('causer')->latest('id')->get()
            ->map(fn ($a) => ['date' => $a->created_at, 'text' => $a->description, 'by' => $a->causer ? trim($a->causer->first_name.' '.$a->causer->last_name) : 'System']);
    }

    // ------------------------------------------------------------ customer receipts

    /**
     * @param  array{amount:float,mode:string,paid_on:string,reference:?string,employee_id:?int,remarks:?string}  $d
     * @return string key of the new receipt
     */
    public function receive(array $sale, array $d, bool $anyBranch = false): string
    {
        return DB::transaction(function () use ($sale, $d, $anyBranch) {
            DB::table(self::SALE_TABLES[$sale['type']])->where('id', $sale['id'])->lockForUpdate()->first();
            $sale = ($anyBranch ? app(AccountsLedger::class)->invoice($sale['key']) : app(AccountsLedger::class)->invoices()->get($sale['key'])) ?? abort(404);
            $amount = round((float) $d['amount'], 2);
            if ($sale['state'] !== 'open') {
                $this->fail('amount', 'Payment cannot be recorded: this invoice is '.strtolower($sale['status_label']).'.');
            }
            if ($amount > $sale['balance']) {
                $this->fail('amount', 'Amount is more than the balance due (₹'.number_format($sale['balance'], 2).').');
            }

            $collector = ! empty($d['employee_id']) ? DB::table('staff')->find($d['employee_id']) : null;
            $key = $d['mode'] === 'cash' && $collector && in_array($collector->staff_role, self::FIELD_ROLES, true) && in_array($sale['type'], ['order', 'service', 'invoice'], true)
                ? $this->cashWithStaff($sale, $amount, $collector->id, $d)
                : $this->received($sale, $amount, $d);

            self::log($sale['type'], $sale['id'], 'Payment of ₹'.number_format($amount, 2).' recorded ('.AccountsLedger::MODES[$d['mode']].')');
            self::log(...[...explode(':', $key, 2), 'Receipt recorded for '.$sale['number']]);

            return $key;
        });
    }

    private function cashWithStaff(array $sale, float $amount, int $staffId, array $d): string
    {
        $entry = new CashReceived([
            'customer_id' => $sale['customer_id'], 'staff_id' => $staffId, 'amount' => $amount, 'status' => CashReceived::STATUS_CUSTOMER_PAID,
            'order_id' => $sale['type'] === 'order' ? $sale['id'] : null,
            'service_request_id' => $sale['type'] === 'service' ? $sale['case_id'] : null,
            'quotation_invoice_id' => $sale['type'] === 'invoice' ? $sale['id'] : null,
        ]);
        $entry->created_at = Carbon::parse($d['paid_on'])->setTimeFrom(now());
        $entry->save();
        AccountRecord::put('cash_received', $entry->id, ['branch_id' => $sale['branch_id'], 'data' => ['remarks' => $d['remarks'] ?? null, 'reference' => $d['reference'] ?? null]]);
        if ($sale['type'] === 'order') {
            Order::whereKey($sale['id'])->update(['payment_status' => $amount >= $sale['balance'] ? 'completed' : 'partial']);
        }

        return 'cash_received:'.$entry->id;
    }

    private function received(array $sale, float $amount, array $d): string
    {
        $extra = ['branch_id' => $sale['branch_id'], 'employee_id' => $d['employee_id'] ?? null, 'source' => 'crm', 'data' => ['remarks' => $d['remarks'] ?? null]];

        if ($sale['type'] === 'manual') {
            $this->uniqueReference('in', $d['reference'] ?? null);
            $invoice = Invoice::findOrFail($sale['id']);
            $payment = AccountPayment::create(['direction' => 'in', 'record_type' => 'manual', 'record_id' => $invoice->id, 'amount' => $amount, 'mode' => $d['mode'], 'reference' => $d['reference'] ?? null, 'paid_on' => $d['paid_on'], 'employee_id' => $d['employee_id'] ?? null, 'remarks' => $d['remarks'] ?? null]);
            $paid = round((float) $invoice->paid_amount + $amount, 2);
            $settled = $amount >= $sale['balance'];
            $invoice->update(['paid_amount' => $paid, 'status' => $settled ? 'paid' : 'partially_paid', 'paid_at' => $d['paid_on']]);
            AccountRecord::put('account_payments', $payment->id, $extra);

            return 'account_payments:'.$payment->id;
        }

        if ($sale['type'] === 'part') {
            $mode = ['cash' => 'cash', 'upi' => 'upi', 'card' => 'card', 'bank_transfer' => 'bank_transfer', 'cheque' => 'cheque'][$d['mode']] ?? 'online';
            $part = ServiceRequestProductRequestPart::findOrFail($sale['id']);
            app(SparePartWorkflowService::class)->confirmPayment($part, $mode, $d['reference'] ?? null, $amount, (int) auth('staff_web')->id());
            $part->update(['paid_at' => Carbon::parse($d['paid_on'])]);
            AccountRecord::put('parts', $part->id, $extra);

            return 'parts:'.$part->id;
        }

        if ($sale['type'] === 'invoice') {
            $this->uniqueReference('in', $d['reference'] ?? null);
        }
        // Orders, service bills, AMCs and quotation invoices: same entry as the existing payment form.
        $payment = $this->payments->record([
            'type' => $sale['type'], 'id' => $sale['type'] === 'service' ? $sale['case_id'] : $sale['id'], 'amount' => $amount, 'reference' => $d['reference'] ?? null, 'paid_on' => $d['paid_on'],
            'method' => ['cash' => 'cod', 'cheque' => 'cheque', 'bank_transfer' => 'bank_transfer'][$d['mode']] ?? 'online',
            'gateway' => in_array($d['mode'], ['upi', 'card'], true) ? $d['mode'] : null,
            'employee_id' => $d['employee_id'] ?? null, 'remarks' => $d['remarks'] ?? null,
        ]);
        AccountRecord::put($payment->getTable(), $payment->getKey(), $extra);

        return $payment->getTable().':'.$payment->getKey();
    }

    private function uniqueReference(string $direction, ?string $reference): void
    {
        if ($reference && AccountPayment::where('direction', $direction)->where('reference', $reference)->exists()) {
            $this->fail('reference', 'A payment with this reference number is already recorded.');
        }
    }

    // ------------------------------------------------------------ cash handover

    /** Accounts got the cash from the staff member: the collection becomes money received. */
    public function settleCash(int $id, array $handover = []): CashReceived
    {
        return DB::transaction(function () use ($id, $handover) {
            $entry = CashReceived::lockForUpdate()->findOrFail($id);
            if ($entry->status === CashReceived::STATUS_RECEIVED) {
                $this->fail('amount', 'This cash is already confirmed.');
            }
            $entry->update(['status' => CashReceived::STATUS_RECEIVED]);

            if ($entry->order_id) {
                $this->settleOrderCash($entry);
            } elseif ($entry->service_request_id) {
                $this->settleServiceCash($entry);
            } elseif ($entry->quotation_invoice_id) {
                $this->payments->record(['type' => 'invoice', 'id' => $entry->quotation_invoice_id, 'amount' => (float) $entry->amount, 'method' => 'cod', 'reference' => 'CASH-'.$entry->id, 'paid_on' => $entry->created_at->toDateString(), 'employee_id' => $entry->staff_id]);
            }

            AccountRecord::put('cash_received', $entry->id, ['state' => 'confirmed', 'data' => [
                'handed_over' => $handover['handed_over'] ?? (float) $entry->amount, 'handover_date' => $handover['handover_date'] ?? today()->toDateString(),
                'verified_by' => auth('staff_web')->id(), 'handover_remarks' => $handover['remarks'] ?? null,
            ]]);
            self::log('cash_received', $entry->id, 'Cash handover of ₹'.number_format((float) $entry->amount, 2).' confirmed');

            return $entry;
        });
    }

    private function settleOrderCash(CashReceived $entry): void
    {
        // Payments typed in by the office (MAN-) are separate money.
        $cod = fn () => OrderPayment::where('order_id', $entry->order_id)->where('payment_method', 'cod')->where(fn ($q) => $q->whereNull('payment_id')->orWhere('payment_id', 'not like', 'MAN-%'));
        $confirmed = (float) CashReceived::where('order_id', $entry->order_id)->where('status', CashReceived::STATUS_RECEIVED)->sum('amount');
        $missing = round(min((float) $entry->amount, $confirmed - (float) $cod()->where('status', 'completed')->sum('amount')), 2);
        if ($missing <= 0) {
            return;
        }
        $due = $cod()->whereIn('status', ['pending', 'processing'])->first();
        if ($due && abs((float) $due->amount - $missing) < 0.01) {
            $due->update(['status' => 'completed', 'processed_at' => $entry->created_at]);

            return;
        }
        if ($due && (float) $due->amount > $missing) {
            $due->update(['amount' => round((float) $due->amount - $missing, 2)]); // the rest is still to be collected
        }
        OrderPayment::create(['order_id' => $entry->order_id, 'payment_id' => 'CASH-'.$entry->id, 'transaction_id' => 'CASH-'.$entry->id, 'payment_method' => 'cod', 'amount' => $missing, 'currency' => 'INR', 'status' => 'completed', 'processed_at' => $entry->created_at]);
    }

    private function settleServiceCash(CashReceived $entry): void
    {
        $cash = fn () => ServiceRequestPayment::where('service_request_id', $entry->service_request_id)->where('payment_method', 'cod')->where('transaction_id', 'not like', 'MAN-%')
            ->whereNotIn('id', AccountRecord::where('record_type', 'service_request_payments')->where('source', 'crm')->select('record_id'));
        $confirmed = (float) CashReceived::where('service_request_id', $entry->service_request_id)->where('status', CashReceived::STATUS_RECEIVED)->sum('amount');
        $missing = round(min((float) $entry->amount, $confirmed - (float) $cash()->where('payment_status', 'completed')->sum('total_amount')), 2);
        if ($missing <= 0) {
            return;
        }
        $due = $cash()->whereIn('payment_status', ['pending', 'processing'])->first();
        if ($due && abs((float) $due->total_amount - $missing) < 0.01) {
            $due->update(['payment_status' => 'completed', 'payment_date' => $entry->created_at]);

            return;
        }
        ServiceRequestPayment::create(['service_request_id' => $entry->service_request_id, 'transaction_id' => 'CASH-'.$entry->id, 'total_amount' => $missing, 'payment_method' => 'cod', 'payment_status' => 'completed', 'payment_date' => $entry->created_at]);
    }

    public function disputeCash(int $id, array $d): void
    {
        DB::transaction(function () use ($id, $d) {
            $entry = CashReceived::lockForUpdate()->findOrFail($id);
            if ($entry->status === CashReceived::STATUS_RECEIVED) {
                $this->fail('amount', 'This cash is already confirmed.');
            }
            AccountRecord::put('cash_received', $entry->id, ['state' => 'disputed', 'data' => ['handed_over' => $d['handed_over'], 'handover_date' => $d['handover_date'], 'handover_remarks' => $d['remarks'], 'verified_by' => auth('staff_web')->id()]]);
            self::log('cash_received', $entry->id, 'Cash handover disputed: ₹'.number_format((float) $d['handed_over'], 2).' offered of ₹'.number_format((float) $entry->amount, 2).'. '.$d['remarks']);
        });
    }

    // ------------------------------------------------------------ CRM invoices

    /** Totals of typed item rows: price x quantity - discount + GST. */
    public static function lines(array $items): array
    {
        $rows = array_map(function ($i) {
            $gross = round((float) $i['quantity'] * (float) $i['unit_price'], 2);
            $discount = round((float) ($i['discount'] ?? 0), 2);
            $tax = round(($gross - $discount) * (float) ($i['tax_rate'] ?? 0) / 100, 2);

            return ['product_id' => ($i['product_id'] ?? null) ?: null, 'description' => $i['description'], 'quantity' => $i['quantity'], 'unit' => $i['unit'] ?? null, 'serials' => $i['serials'] ?? null, 'warehouse_id' => ($i['warehouse_id'] ?? null) ?: null, 'unit_price' => round((float) $i['unit_price'], 2),
                'discount' => $discount, 'tax_rate' => (float) ($i['tax_rate'] ?? 0), 'tax' => $tax, 'gross' => $gross, 'total' => round($gross - $discount + $tax, 2)];
        }, array_values($items));
        foreach ($rows as $n => $r) {
            if ($r['discount'] > $r['gross']) {
                throw ValidationException::withMessages(["items.{$n}.discount" => 'Row '.($n + 1).': the discount is more than the price.']);
            }
        }
        $sum = fn ($k) => round(array_sum(array_column($rows, $k)), 2);

        return ['rows' => $rows, 'subtotal' => $sum('gross'), 'discount' => $sum('discount'), 'tax' => $sum('tax'), 'total' => $sum('total')];
    }

    /** Create a CRM invoice, or finish a saved draft. Generating it reserves the exact units; stock leaves when they are dispatched. */
    public function saveInvoice(array $d, ?int $draftId, ?int $branchId, bool $draft): Invoice
    {
        return DB::transaction(function () use ($d, $draftId, $branchId, $draft) {
            $sum = self::lines($d['items']);
            $invoice = $draftId ? Invoice::where('invoice_type', 'manual')->lockForUpdate()->findOrFail($draftId) : new Invoice(['invoice_type' => 'manual', 'invoice_id' => 'MAN-'.Str::ulid(), 'invoice_number' => 'TMP-'.Str::ulid(), 'currency' => 'INR', 'paid_amount' => 0]);
            if ($draftId && $invoice->status !== 'draft') {
                $this->fail('items', 'This invoice is already generated and can no longer be changed.');
            }
            $invoice->fill([
                'customer_id' => $d['customer_id'], 'invoice_date' => $d['invoice_date'], 'due_date' => $d['due_date'], 'subtotal' => $sum['subtotal'], 'discount_amount' => $sum['discount'],
                'tax_amount' => $sum['tax'], 'total_amount' => $sum['total'], 'status' => $draft ? 'draft' : 'sent', 'notes' => $d['notes'] ?? null, 'sent_at' => $draft ? null : now(),
            ])->save();
            if (str_starts_with($invoice->invoice_number, 'TMP-')) {
                $invoice->update(['invoice_number' => 'INV-'.Carbon::parse($d['invoice_date'])->format('Y').'-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT)]);
            }

            $invoice->items()->delete();
            $codes = [];
            foreach ($sum['rows'] as $r) {
                $serials = $draft ? $this->serials($r) : [];
                $item = $invoice->items()->create(['serial_ids' => $serials ? json_encode($serials) : null, 'warehouse_id' => $r['product_id'] ? $r['warehouse_id'] : null, 'product_id' => $r['product_id'], 'item_description' => $r['description'], 'quantity' => $r['quantity'], 'returned_quantity' => 0, 'unit' => $r['unit'], 'unit_price' => $r['unit_price'],
                    'discount_amount' => $r['discount'], 'tax_rate' => $r['tax_rate'], 'tax_amount' => $r['tax'], 'line_total' => $r['gross']]);
                $codes[$item->id] = Serials::parse($r['serials']);
            }
            if (! $draft) {
                app(InvoiceStock::class)->reserve($invoice, $codes);
            }

            $old = AccountRecord::for('manual', $invoice->id);
            AccountRecord::put('manual', $invoice->id, ['branch_id' => $branchId, 'employee_id' => $old->employee_id ?? auth('staff_web')->id(), 'category' => $d['kind'], 'data' => [
                'terms' => $d['terms'] ?? null, 'billing_address' => $d['billing_address'] ?? null, 'gstin' => $d['gstin'] ?? null, 'attachments' => array_merge($old->data['attachments'] ?? [], $d['files'] ?? []),
            ]]);
            self::log('manual', $invoice->id, $draft ? 'Draft saved' : 'Invoice '.$invoice->invoice_number.' generated for ₹'.number_format($sum['total'], 2));

            if (! $draft && (float) ($d['received'] ?? 0) > 0) {
                $sale = app(AccountsLedger::class)->invoices()->get('manual:'.$invoice->id) ?? abort(404);
                $this->receive($sale, ['amount' => $d['received'], 'mode' => $d['mode'], 'paid_on' => $d['invoice_date'], 'reference' => $d['reference'] ?? null]);
            }

            return $invoice->fresh();
        });
    }

    /** @return int[] ids of the serial numbers typed on a draft row; they are reserved when the invoice is generated */
    private function serials(array $r): array
    {
        $typed = collect(preg_split('/[,\s]+/', (string) $r['serials'], -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
        if ($typed->isEmpty()) {
            return [];
        }
        if (! $r['product_id'] || $typed->count() > (int) $r['quantity']) {
            $this->fail('items', $r['description'].': '.($r['product_id'] ? 'more serial numbers than the quantity.' : 'choose the product to give serial numbers.'));
        }
        $ids = [];
        foreach ($typed as $number) {
            $serial = ProductSerial::where('product_id', $r['product_id'])->where('status', 'active')->where(fn ($q) => $q->where('auto_generated_serial', $number)->orWhere('manual_serial', $number))->lockForUpdate()->first();
            if (! $serial) {
                $this->fail('items', "Serial number {$number} of {$r['description']} is not in stock.");
            }
            $ids[] = $serial->id;
        }

        return $ids;
    }

    private function moveStock(int $productId, int $delta, string $type, Invoice $invoice, string $note): void
    {
        $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
        if ($delta < 0 && (int) $product->stock_quantity < -$delta) {
            $this->fail('items', "Only {$product->stock_quantity} of {$product->product_name} in stock.");
        }
        app(SalesInvoicingController::class)->changeStock($product, $delta, $type, $invoice, $note);
    }

    public function cancelInvoice(array $sale, string $reason): void
    {
        DB::transaction(function () use ($sale, $reason) {
            DB::table(self::SALE_TABLES[$sale['type']])->where('id', $sale['id'])->lockForUpdate()->first();
            $sale = app(AccountsLedger::class)->invoices()->get($sale['key']) ?? abort(404);
            if (! in_array($sale['type'], ['manual', 'invoice'], true)) {
                $this->fail('reason', 'This invoice belongs to '.$sale['type_label'].' '.$sale['ref'].'. Cancel it there and it will show as cancelled here.');
            }
            if (! in_array($sale['state'], ['open', 'draft'], true)) {
                $this->fail('reason', 'This invoice is already '.strtolower($sale['status_label']).'.');
            }
            if ($sale['paid'] > 0) {
                $this->fail('reason', 'Money was received on this invoice. Use a return / refund instead of cancelling it.');
            }
            if ($sale['type'] === 'manual') {
                $invoice = Invoice::with('items')->findOrFail($sale['id']);
                if ($sale['state'] === 'open') {
                    app(InvoiceStock::class)->release($invoice);
                }
                // Invoices from before deliveries were tracked took their stock when they were made.
                if ($sale['state'] === 'open' && $invoice->fulfilment === 'legacy') {
                    foreach ($invoice->items->whereNotNull('product_id') as $item) {
                        if (($back = (int) $item->quantity - (int) $item->returned_quantity) > 0) {
                            $this->moveStock((int) $item->product_id, $back, 'sales_return', $invoice, 'CRM invoice cancelled');
                        }
                        ProductSerial::whereIn('id', json_decode($item->serial_ids ?? '[]', true))->where('status', 'sold')->get()->each(fn ($s) => $s->update(['status' => 'active']));
                    }
                }
                $invoice->update(['status' => 'cancelled']);
            } else {
                DB::table('quotation_invoices')->where('id', $sale['id'])->update(['status' => 'cancelled', 'updated_at' => now()]);
            }
            AccountRecord::put($sale['type'], $sale['id'], ['data' => ['cancel_reason' => $reason]]);
            self::log($sale['type'], $sale['id'], 'Invoice cancelled: '.$reason);
        });
    }

    // ------------------------------------------------------------ vendor bills

    public function saveBill(array $d, ?int $draftId, ?int $branchId, bool $draft): VendorPurchaseOrder
    {
        return DB::transaction(function () use ($d, $draftId, $branchId, $draft) {
            $sum = self::lines($d['items']);
            $bill = $draftId ? VendorPurchaseOrder::lockForUpdate()->findOrFail($draftId) : new VendorPurchaseOrder(['po_amount_paid' => 0]);
            if ($draftId && ($bill->po_status !== 'pending' || AccountRecord::for('bill', $bill->id)->state !== 'draft')) {
                $this->fail('items', 'This bill is already submitted and can no longer be changed here.');
            }
            if ((float) ($d['advance'] ?? 0) > $sum['total']) {
                $this->fail('advance', 'The amount already paid is more than the bill (₹'.number_format($sum['total'], 2).').');
            }
            // A rejected or deleted bill gives its numbers to the corrected one (both are unique in the database).
            $others = VendorPurchaseOrder::query()->when($bill->id, fn ($q) => $q->whereKeyNot($bill->id));
            $dead = fn ($q) => $q->whereIn('po_status', ['rejected', 'cancelled'])->orWhereNotNull('deleted_at');
            (clone $others)->where('vendor_id', $d['vendor_id'])->where('invoice_number', $d['invoice_number'])->where($dead)->get()
                ->each(fn ($old) => $old->update(['invoice_number' => "{$old->invoice_number} (old #{$old->id})"]));
            if (! empty($d['po_number'])) {
                (clone $others)->where('po_number', $d['po_number'])->where($dead)->get()->each(fn ($old) => $old->update(['po_number' => "{$old->po_number} (old #{$old->id})"]));
                if ((clone $others)->where('po_number', $d['po_number'])->exists()) {
                    $this->fail('po_number', 'This PO number is already used on another bill.');
                }
            }
            $bill->fill([
                'vendor_id' => $d['vendor_id'], 'invoice_number' => $d['invoice_number'], 'po_number' => $d['po_number'] ?? null, 'purchase_date' => $d['purchase_date'], 'po_amount_due_date' => $d['due_date'],
                'po_amount' => $sum['total'], 'po_amount_pending' => $sum['total'], 'taxable_amount' => round($sum['subtotal'] - $sum['discount'], 2), 'tax_amount' => $sum['tax'], 'vendor_gstin' => $d['gstin'] ?? null, 'po_status' => 'pending',
            ]);
            foreach (['purchase_order_id', 'warehouse_id'] as $link) {
                if (array_key_exists($link, $d)) {
                    $bill->$link = $d[$link] ?: null;
                }
            }
            if (! empty($d['file'])) {
                $bill->invoice_pdf = $d['file'];
            }
            $bill->save();
            VendorBillItem::where('vendor_purchase_order_id', $bill->id)->delete();
            foreach ($sum['rows'] as $r) {
                VendorBillItem::create(['vendor_purchase_order_id' => $bill->id, 'product_id' => $r['product_id'], 'description' => $r['description'], 'quantity' => $r['quantity'], 'unit_price' => $r['unit_price'],
                    'discount_amount' => $r['discount'], 'tax_rate' => $r['tax_rate'], 'tax_amount' => $r['tax'], 'line_total' => $r['total']]);
            }
            PurchaseRequest::where('vendor_purchase_order_id', $bill->id)->update(['vendor_purchase_order_id' => null]);
            if (! empty($d['purchase_request_id'])) {
                PurchaseRequest::whereKey($d['purchase_request_id'])->update(['vendor_purchase_order_id' => $bill->id, 'vendor_id' => $bill->vendor_id]);
            }
            AccountRecord::put('bill', $bill->id, ['branch_id' => $branchId, 'employee_id' => auth('staff_web')->id(), 'state' => $draft ? 'draft' : 'submitted', 'data' => [
                'grn' => $d['grn'] ?? null, 'advance' => (float) ($d['advance'] ?? 0) ?: null, 'advance_mode' => $d['mode'] ?? null, 'advance_reference' => $d['reference'] ?? null,
            ]]);
            self::log('bill', $bill->id, $draft ? 'Draft saved' : 'Bill of ₹'.number_format($sum['total'], 2).' submitted for approval');

            return $bill;
        });
    }

    public function decideBill(int $id, bool $approve, ?string $reason): void
    {
        DB::transaction(function () use ($id, $approve, $reason) {
            $bill = VendorPurchaseOrder::lockForUpdate()->findOrFail($id);
            $record = AccountRecord::for('bill', $id);
            if ($bill->po_status !== 'pending' || $record->state === 'draft') {
                $this->fail('decision', 'Only a bill waiting for approval can be approved or rejected.');
            }
            $bill->update(['po_status' => $approve ? 'approved' : 'rejected']);
            if (! $approve) {
                PurchaseRequest::where('vendor_purchase_order_id', $id)->update(['vendor_purchase_order_id' => null]); // free for the corrected bill
            }
            self::log('bill', $id, $approve ? 'Bill approved' : 'Bill rejected: '.$reason, ['approval' => true]);
            $advance = (float) ($record->data['advance'] ?? 0);
            if ($approve && $advance > 0) {
                $this->payBill($id, ['amount' => $advance, 'mode' => $record->data['advance_mode'] ?? 'bank_transfer', 'reference' => $record->data['advance_reference'] ?? null, 'paid_on' => $bill->purchase_date, 'remarks' => 'Paid when the bill was entered']);
            }
        });
    }

    public function payBill(int $id, array $d): void
    {
        DB::transaction(function () use ($id, $d) {
            $bill = VendorPurchaseOrder::lockForUpdate()->findOrFail($id);
            if ($bill->po_status !== 'approved') {
                $this->fail('amount', 'The bill must be approved before it is paid.');
            }
            $balance = round((float) $bill->po_amount - $this->goodsReturned($id) - (float) $bill->po_amount_paid, 2);
            $amount = round((float) $d['amount'], 2);
            if ($amount > $balance) {
                $this->fail('amount', 'Amount is more than the balance (₹'.number_format(max(0, $balance), 2).').');
            }
            $this->uniqueReference('out', $d['reference'] ?? null);
            AccountPayment::create(['direction' => 'out', 'record_type' => 'bill', 'record_id' => $id, 'amount' => $amount, 'mode' => $d['mode'], 'reference' => $d['reference'] ?? null, 'paid_on' => $d['paid_on'], 'remarks' => $d['remarks'] ?? null]);
            $bill->update(['po_amount_paid' => round((float) $bill->po_amount_paid + $amount, 2), 'po_amount_pending' => round($balance - $amount, 2)]);
            self::log('bill', $id, 'Payment of ₹'.number_format($amount, 2).' made ('.AccountsLedger::MODES[$d['mode']].')');
        });
    }

    private function goodsReturned(int $billId): float
    {
        return (float) AccountAdjustment::where('kind', 'purchase_return')->where('record_id', $billId)->where('status', 'approved')->sum('amount');
    }

    // ------------------------------------------------------------ refunds and purchase returns

    public function requestRefund(array $sale, float $amount, string $reason): void
    {
        DB::transaction(function () use ($sale, $amount, $reason) {
            DB::table(self::SALE_TABLES[$sale['type']])->where('id', $sale['id'])->lockForUpdate()->first();
            if ($sale['type'] === 'order') {
                $this->fail('amount', 'Refund an order from its return or cancellation in the E-commerce panel. It then shows here.');
            }
            $fresh = app(AccountsLedger::class)->receipts()->where('invoice_key', $sale['key']);
            $waiting = (float) AccountAdjustment::where('kind', 'refund')->where('record_type', $sale['type'])->where('record_id', $sale['id'])->whereIn('status', ['pending', 'approved'])->sum('amount');
            $most = round($fresh->sum('net') - $waiting, 2);
            if ($amount > $most) {
                $this->fail('amount', 'At most ₹'.number_format(max(0, $most), 2).' can be refunded on this invoice.');
            }
            AccountAdjustment::create(['kind' => 'refund', 'record_type' => $sale['type'], 'record_id' => $sale['id'], 'amount' => $amount, 'reason' => $reason, 'requested_by' => auth('staff_web')->id()]);
            self::log($sale['type'], $sale['id'], 'Refund of ₹'.number_format($amount, 2).' requested, waiting for approval: '.$reason);
        });
    }

    public function requestReturn(int $billId, float $amount, string $reason): void
    {
        DB::transaction(function () use ($billId, $amount, $reason) {
            $bill = VendorPurchaseOrder::lockForUpdate()->findOrFail($billId);
            if ($bill->po_status !== 'approved') {
                $this->fail('amount', 'Only an approved bill can have a purchase return.');
            }
            $pending = (float) AccountAdjustment::where('kind', 'purchase_return')->where('record_id', $billId)->where('status', 'pending')->sum('amount');
            $most = round((float) $bill->po_amount - (float) $bill->po_amount_paid - $this->goodsReturned($billId) - $pending, 2);
            if ($amount > $most) {
                $this->fail('amount', 'At most ₹'.number_format(max(0, $most), 2).' (the unpaid balance) can be returned on this bill.');
            }
            AccountAdjustment::create(['kind' => 'purchase_return', 'record_type' => 'bill', 'record_id' => $billId, 'amount' => $amount, 'reason' => $reason, 'requested_by' => auth('staff_web')->id()]);
            self::log('bill', $billId, 'Purchase return of ₹'.number_format($amount, 2).' entered, waiting for approval: '.$reason);
        });
    }

    public function decideAdjustment(AccountAdjustment $a, bool $approve, ?string $reason): void
    {
        DB::transaction(function () use ($a, $approve, $reason) {
            $bill = $a->kind === 'purchase_return' ? VendorPurchaseOrder::lockForUpdate()->findOrFail($a->record_id) : null;
            $a = AccountAdjustment::lockForUpdate()->findOrFail($a->id);
            if ($a->status !== 'pending') {
                $this->fail('decision', 'This request is already '.$a->status.'.');
            }
            if ($bill && $approve) {
                $left = round((float) $bill->po_amount - (float) $bill->po_amount_paid - $this->goodsReturned($bill->id) - (float) $a->amount, 2);
                if ($left < 0) {
                    $this->fail('decision', 'The bill was paid in the meantime, so this return is now more than the unpaid balance.');
                }
                $bill->update(['po_amount_pending' => $left]);
            }
            $a->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => auth('staff_web')->id()]);
            self::log($a->record_type, $a->record_id, ($a->kind === 'refund' ? 'Refund' : 'Purchase return').' of ₹'.number_format((float) $a->amount, 2).($approve ? ' approved' : ' rejected: '.$reason));
        });
    }

    public function payRefund(AccountAdjustment $a, array $d): void
    {
        DB::transaction(function () use ($a, $d) {
            $a = AccountAdjustment::lockForUpdate()->findOrFail($a->id);
            if ($a->kind !== 'refund' || $a->status !== 'approved') {
                $this->fail('mode', 'Only an approved refund that is not paid yet can be paid.');
            }
            $this->uniqueReference('out', $d['reference'] ?? null);
            if (! empty($d['reference']) && AccountAdjustment::where('reference', $d['reference'])->exists()) {
                $this->fail('reference', 'A payment with this reference number is already recorded.');
            }
            $a->update(['status' => 'paid', 'mode' => $d['mode'], 'reference' => $d['reference'] ?? null, 'paid_on' => $d['paid_on']]);
            self::log($a->record_type, $a->record_id, 'Refund of ₹'.number_format((float) $a->amount, 2).' paid ('.AccountsLedger::MODES[$d['mode']].')');
        });
    }

    // ------------------------------------------------------------ expenses and payouts

    /** @return array{0:string,1:int} type and id */
    public function saveExpense(string $type, array $d, ?int $draftId, ?int $branchId, bool $draft): array
    {
        return DB::transaction(function () use ($type, $d, $draftId, $branchId, $draft) {
            $extra = ['branch_id' => $branchId, 'data' => ['remarks' => $d['remarks'] ?? null]];
            if ($type === 'expense') {
                $row = $draftId ? CompanyExpense::lockForUpdate()->findOrFail($draftId) : new CompanyExpense(['created_by' => auth('staff_web')->id()]);
                if ($draftId && $row->approval_status !== 'draft') {
                    $this->fail('amount', 'This expense is already submitted and can no longer be changed.');
                }
                $row->fill(['expense_date' => $d['date'], 'category' => $d['category'], 'amount' => $d['amount'], 'payee' => $d['payee'], 'payment_mode' => $d['mode'] ?? null, 'notes' => $d['reason'], 'approval_status' => $draft ? 'draft' : 'pending', 'payment_status' => 'unpaid']);
                if (! empty($d['file'])) {
                    $row->attachment = $d['file'];
                }
                $row->save();
            } elseif ($type === 'reimbursement') {
                $row = new StaffWallet(['staff_type' => DB::table('staff')->where('id', $d['employee_id'])->value('staff_role') ?: 'staff', 'staff_id' => $d['employee_id'], 'amount' => $d['amount'], 'reason' => $d['reason'], 'receipt' => $d['file'] ?? null, 'status' => 'pending']);
                $row->created_at = Carbon::parse($d['date'])->setTimeFrom(now());
                $row->save();
                $extra += ['category' => $d['category'], 'source' => 'crm'];
            } else {
                $row = WithdrawalRequest::create(['staff_id' => $d['employee_id'], 'requester_role' => DB::table('staff')->where('id', $d['employee_id'])->value('staff_role') ?: 'staff', 'amount' => $d['amount'], 'reason' => $d['reason'], 'payout_method' => $d['mode'],
                    'payout_details' => $d['payout_details'] ?? null, 'withdrawal_no' => 'WDR-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)), 'requested_at' => Carbon::parse($d['date'])->setTimeFrom(now())]);
                $extra += ['category' => $d['category'], 'source' => 'crm'];
            }
            AccountRecord::put($type, $row->id, $extra);
            self::log($type, $row->id, $draft ? 'Draft saved' : 'Submitted for approval: ₹'.number_format((float) $d['amount'], 2));

            return [$type, $row->id];
        });
    }

    private function expenseRow(string $type, int $id): CompanyExpense|StaffWallet|WithdrawalRequest
    {
        return match ($type) {
            'expense' => CompanyExpense::lockForUpdate()->findOrFail($id),
            'reimbursement' => StaffWallet::lockForUpdate()->findOrFail($id),
            'payout' => WithdrawalRequest::lockForUpdate()->findOrFail($id),
            default => abort(404),
        };
    }

    public function submitExpense(int $id): void
    {
        DB::transaction(function () use ($id) {
            $row = $this->expenseRow('expense', $id);
            if ($row->approval_status !== 'draft') {
                $this->fail('amount', 'This expense is already submitted.');
            }
            $row->update(['approval_status' => 'pending']);
            self::log('expense', $id, 'Submitted for approval');
        });
    }

    public function decideExpense(string $type, int $id, bool $approve, ?string $reason): void
    {
        $row = DB::transaction(function () use ($type, $id, $approve, $reason) {
            $row = $this->expenseRow($type, $id);
            if (($type === 'expense' ? $row->approval_status : $row->status) !== 'pending') {
                $this->fail('decision', 'Only an entry waiting for approval can be approved or rejected.');
            }
            $row->update(match ($type) {
                'expense' => ['approval_status' => $approve ? 'approved' : 'rejected'],
                'reimbursement' => ['status' => $approve ? 'admin_approved' : 'admin_rejected'],
                'payout' => $approve ? ['status' => 'approved', 'approved_at' => now(), 'processed_by' => auth('staff_web')->id()] : ['status' => 'rejected', 'rejection_reason' => $reason, 'processed_by' => auth('staff_web')->id()],
            });
            AccountRecord::put($type, $id, ['data' => ['reject_reason' => $approve ? null : $reason]]);
            self::log($type, $id, $approve ? 'Approved' : 'Rejected: '.$reason, ['approval' => true]);

            return $row;
        });
        $this->tellStaff($row);
    }

    public function payExpense(string $type, int $id, array $d): void
    {
        $row = DB::transaction(function () use ($type, $id, $d) {
            $row = $this->expenseRow($type, $id);
            $ready = match ($type) {
                'expense' => $row->approval_status === 'approved' && $row->payment_status === 'unpaid',
                'reimbursement' => $row->status === 'admin_approved',
                'payout' => $row->status === 'approved',
            };
            if (! $ready) {
                $this->fail('amount', 'Only an approved entry that is not paid yet can be marked as paid.');
            }
            if (abs((float) $row->amount - (float) $d['amount']) >= 0.01) {
                $this->fail('amount', 'The payment must equal the approved amount (₹'.number_format((float) $row->amount, 2).').');
            }
            $this->uniqueReference('out', $d['reference'] ?? null);
            if ($type === 'payout') {
                if (! empty($d['reference']) && WithdrawalRequest::where('payment_reference', $d['reference'])->exists()) {
                    $this->fail('reference', 'A payment with this reference number is already recorded.');
                }
                $row->update(['status' => 'paid', 'payout_method' => in_array($d['mode'], ['cash', 'upi'], true) ? $d['mode'] : 'bank_transfer', 'payment_reference' => $d['reference'] ?? null, 'paid_at' => Carbon::parse($d['paid_on']), 'processed_by' => auth('staff_web')->id()]);
                AccountRecord::put('payout', $id, ['data' => ['remarks' => $d['remarks'] ?? null]]);
            } else {
                $row->update($type === 'expense' ? ['payment_status' => 'paid', 'payment_mode' => $d['mode'], 'reference' => $d['reference'] ?? null] : ['status' => 'paid']);
                AccountPayment::create(['direction' => 'out', 'record_type' => $type, 'record_id' => $id, 'amount' => $d['amount'], 'mode' => $d['mode'], 'reference' => $d['reference'] ?? null, 'paid_on' => $d['paid_on'], 'employee_id' => $row->staff_id ?? null, 'remarks' => $d['remarks'] ?? null]);
            }
            self::log($type, $id, 'Paid ₹'.number_format((float) $d['amount'], 2).' ('.AccountsLedger::MODES[$d['mode']].')');

            return $row;
        });
        $this->tellStaff($row);
    }

    /** Payout requests already notify the staff member's app; keep doing that from the new screen. */
    private function tellStaff($row): void
    {
        if ($row instanceof WithdrawalRequest) {
            app(\App\Http\Controllers\WithdrawController::class)->notifyStaff($row->fresh());
        }
    }
}
