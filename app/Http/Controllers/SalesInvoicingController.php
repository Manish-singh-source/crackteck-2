<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\StockMovement;
use App\Mail\ManualInvoiceMail;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SalesInvoicingController extends Controller
{
    //
    public function index()
    {
        $manualInvoices = Invoice::with('customer')->where('invoice_type', 'manual')->latest()->get();
        return view('/crm/accounts/sales-invoicing/index', compact('manualInvoices'));
    }

    public function create()
    {
        return view('/crm/accounts/sales-invoicing/create', [
            'customers' => Customer::orderBy('first_name')->get(),
            'products' => Product::where('status', 'active')->orderBy('product_name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'invoice_number' => 'nullable|string|max:100|unique:invoices,invoice_number',
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'status' => 'required|in:draft,issued',
            'discount_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'product_id' => 'nullable|array',
            'product_id.*' => 'nullable|exists:products,id',
            'item_description' => 'required|array|min:1',
            'item_description.*' => 'required|string|max:255',
            'quantity' => 'required|array|min:1',
            'quantity.*' => 'required|integer|min:1',
            'unit_price' => 'required|array|min:1',
            'unit_price.*' => 'required|numeric|min:0',
            'tax_rate' => 'nullable|array',
            'tax_rate.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $discount = (float) ($data['discount_amount'] ?? 0);
        $tax = (float) ($data['tax_amount'] ?? 0);
        $paid = (float) ($data['paid_amount'] ?? 0);

        $invoice = DB::transaction(function () use ($data, $discount, $tax, $paid, $request) {
            $subtotal = 0;
            $items = [];
            foreach ($data['item_description'] as $index => $description) {
                $quantity = (int) $data['quantity'][$index];
                $unitPrice = (float) $data['unit_price'][$index];
                $lineTotal = round($quantity * $unitPrice, 2);
                $subtotal += $lineTotal;
                $items[] = compact('index', 'description', 'quantity', 'unitPrice', 'lineTotal');
            }
            $total = max(0, round($subtotal - $discount + $tax, 2));
            if ($paid > $total) {
                abort(422, 'Paid amount cannot be greater than invoice total.');
            }

            $status = $data['status'];
            $invoice = Invoice::create([
                'customer_id' => $data['customer_id'],
                'invoice_number' => $data['invoice_number'] ?: 'INV-' . now()->format('YmdHis'),
                'invoice_id' => 'MAN-' . strtoupper(uniqid()),
                'invoice_type' => 'manual',
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'currency' => 'INR',
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'paid_amount' => $paid,
                // The invoices table uses "sent" as the issued/sent state.
                'status' => $status === 'issued' && $paid >= $total ? 'paid' : ($paid > 0 ? 'partially_paid' : ($status === 'issued' ? 'sent' : 'draft')),
                'notes' => $data['notes'] ?? null,
                'paid_at' => $paid >= $total && $total > 0 ? now() : null,
            ]);

            foreach ($items as $item) {
                $productId = $data['product_id'][$item['index']] ?? null;
                $invoiceItem = InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'product_id' => $productId ?: null,
                    'item_description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'returned_quantity' => 0,
                    'unit_price' => $item['unitPrice'],
                    'tax_rate' => $data['tax_rate'][$item['index']] ?? 0,
                    'line_total' => $item['lineTotal'],
                ]);

                if ($status === 'issued' && $productId) {
                    $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
                    if ($product->stock_quantity < $item['quantity']) {
                        abort(422, "Insufficient stock for {$product->product_name}.");
                    }
                    $this->changeStock($product, -$item['quantity'], 'sale', $invoice, 'Manual invoice stock deduction');
                }
            }

            return $invoice;
        });

        return redirect()->route('sales.show', $invoice->id)->with('success', 'Invoice created successfully.');
    }

    public function show($id)
    {
        $invoice = Invoice::with(['customer', 'items.product', 'returns.items.product'])->findOrFail($id);
        return view('/crm/accounts/sales-invoicing/view', compact('invoice'));
    }

    public function downloadPdf($id)
    {
        $invoice = Invoice::with(['customer', 'items.product', 'returns.items.product'])->findOrFail($id);
        $pdf = Pdf::loadView('crm.accounts.sales-invoicing.pdf', compact('invoice'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('invoice-' . $invoice->invoice_number . '.pdf');
    }

    public function sendPdf(Request $request, $id)
    {
        $invoice = Invoice::with(['customer', 'items.product'])->findOrFail($id);
        abort_if(! $invoice->customer?->email, 422, 'Customer email is not available for this invoice.');

        $pdfContent = Pdf::loadView('crm.accounts.sales-invoicing.pdf', compact('invoice'))
            ->setPaper('a4', 'portrait')
            ->output();

        Mail::to($invoice->customer->email)->send(new ManualInvoiceMail($invoice, $pdfContent));
        $invoice->sent_at = now();
        $invoice->save();

        return redirect()->route('sales.show', $invoice->id)
            ->with('success', 'Invoice PDF sent to ' . $invoice->customer->email . '.');
    }

    public function updateStatus(Request $request, $id)
    {
        $data = $request->validate(['status' => 'required|in:sent,cancelled']);
        $invoice = Invoice::with('items')->findOrFail($id);

        abort_if($invoice->status !== 'draft', 422, 'Only draft invoices can be issued or cancelled.');

        DB::transaction(function () use ($invoice, $data) {
            if ($data['status'] === 'sent') {
                foreach ($invoice->items as $item) {
                    if (! $item->product_id) {
                        continue;
                    }
                    $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                    if ($product->stock_quantity < $item->quantity) {
                        abort(422, "Insufficient stock for {$product->product_name}.");
                    }
                    $this->changeStock($product, -$item->quantity, 'sale', $invoice, 'Draft invoice issued');
                }
            }
            $invoice->status = $data['status'];
            $invoice->save();
        });

        return redirect()->route('sales.show', $invoice->id)->with('success', 'Invoice status updated successfully.');
    }

    public function destroy($id)
    {
        $invoice = Invoice::findOrFail($id);
        abort_if($invoice->status !== 'draft', 422, 'Only draft invoices can be deleted. Issued invoices must be cancelled or returned.');

        DB::transaction(function () use ($invoice) {
            $invoice->items()->delete();
            $invoice->delete();
        });

        return redirect()->route('sales.index')->with('success', 'Draft invoice deleted successfully.');
    }

    public function view()
    {
        return redirect()->route('sales.index');
    }

    public function createReturn($id)
    {
        $invoice = Invoice::with(['customer', 'items.product'])->findOrFail($id);
        abort_if(in_array($invoice->status, ['draft', 'cancelled']), 422, 'Only an issued invoice can be returned.');
        return view('/crm/accounts/sales-invoicing/return', compact('invoice'));
    }

    public function storeReturn(Request $request, $id)
    {
        $invoice = Invoice::with('items')->findOrFail($id);
        $data = $request->validate([
            'return_date' => 'required|date',
            'reason' => 'nullable|string|max:255',
            'refund_method' => 'required|in:refund,credit_note,adjustment',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.invoice_item_id' => 'required|exists:invoice_items,id',
            'items.*.quantity' => 'nullable|integer|min:0',
            'items.*.condition' => 'nullable|in:good,damaged',
        ]);

        $return = DB::transaction(function () use ($data, $invoice, $request) {
            $returnAmount = 0;
            $returnItems = [];
            $selectedRows = array_values(array_filter($data['items'], fn ($row) => (int) ($row['quantity'] ?? 0) > 0));
            abort_if(count($selectedRows) === 0, 422, 'Select at least one item quantity to return.');
            foreach ($selectedRows as $row) {
                $item = $invoice->items->firstWhere('id', $row['invoice_item_id']);
                abort_unless($item, 422, 'Invalid invoice item selected.');
                $available = $item->quantity - $item->returned_quantity;
                abort_if($row['quantity'] > $available, 422, 'Return quantity exceeds the remaining invoice quantity.');
                $lineTotal = round($row['quantity'] * (float) $item->unit_price, 2);
                $returnAmount += $lineTotal;
                $row['condition'] = $row['condition'] ?? 'good';
                $returnItems[] = compact('item', 'row', 'lineTotal');
            }
            abort_if($returnAmount > ((float) $invoice->total_amount - (float) $invoice->returned_amount), 422, 'Return amount exceeds invoice balance.');

            $salesReturn = SalesReturn::create([
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'return_number' => 'RET-' . now()->format('YmdHis') . '-' . random_int(10, 99),
                'return_date' => $data['return_date'],
                'reason' => $data['reason'] ?? null,
                'refund_method' => $data['refund_method'],
                'refund_amount' => $returnAmount,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            foreach ($returnItems as $returnItem) {
                $item = $returnItem['item'];
                $row = $returnItem['row'];
                SalesReturnItem::create([
                    'sales_return_id' => $salesReturn->id,
                    'invoice_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $row['quantity'],
                    'unit_price' => $item->unit_price,
                    'condition' => $row['condition'],
                    'line_total' => $returnItem['lineTotal'],
                ]);
                $item->increment('returned_quantity', $row['quantity']);

                if ($item->product_id && $row['condition'] === 'good') {
                    $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                    $this->changeStock($product, (int) $row['quantity'], 'sales_return', $salesReturn, 'Good-condition invoice return');
                }
            }

            $invoice->returned_amount += $returnAmount;
            $invoice->return_status = $invoice->returned_amount >= $invoice->total_amount ? 'full' : 'partial';
            $invoice->save();
            return $salesReturn;
        });

        return redirect()->route('sales.show', $invoice->id)->with('success', "Return {$return->return_number} created and stock updated.");
    }

    private function changeStock(Product $product, int $delta, string $type, $reference, string $notes): void
    {
        $before = (int) $product->stock_quantity;
        $after = $before + $delta;
        abort_if($after < 0, 422, "Insufficient stock for {$product->product_name}.");
        $product->stock_quantity = $after;
        $product->stock_status = $after <= 0 ? 'out_of_stock' : ($after <= 10 ? 'low_stock' : 'in_stock');
        $product->save();
        StockMovement::create([
            'product_id' => $product->id,
            'movement_type' => $type,
            'quantity' => abs($delta),
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => get_class($reference),
            'reference_id' => $reference->id,
            'created_by' => Auth::id(),
            'notes' => $notes,
        ]);
    }
}
