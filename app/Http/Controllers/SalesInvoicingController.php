<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\StockMovement;
use App\Mail\ManualInvoiceMail;
use App\Services\Warehouse\InvoiceStock;
use App\Services\Warehouse\StockReturns;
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

    /** Invoices are made on the Accounts form, where the serial numbers are allocated. */
    public function create()
    {
        return redirect()->route('accounts.invoices.create');
    }

    public function store()
    {
        return redirect()->route('accounts.invoices.create')->with('error', 'Create the invoice here, so that the serial numbers can be reserved for it.');
    }

    public function show($id)
    {
        $invoice = Invoice::with(['customer', 'items.product', 'returns.items.product'])->findOrFail($id);
        return view('/crm/accounts/sales-invoicing/view', compact('invoice'));
    }

    public function edit($id)
    {
        $invoice = Invoice::where('invoice_type', 'manual')->findOrFail($id);

        return $invoice->status === 'draft' ? redirect()->route('accounts.invoices.edit', $invoice->id)
            : redirect()->route('sales.show', $invoice->id)->with('error', 'An issued invoice cannot be changed: its goods are reserved or delivered. Cancel it in Accounts and create a new one.');
    }

    public function update($id)
    {
        return $this->edit($id);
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
                $codes = $invoice->items->mapWithKeys(fn ($i) => [$i->id => \App\Models\ProductSerial::whereIn('id', InvoiceStock::serialIds($i))->pluck('auto_generated_serial')->all()])->all();
                app(InvoiceStock::class)->reserve($invoice, $codes);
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
        abort_if(in_array($invoice->fulfilment, ['reserved', 'dispatched'], true), 422, 'The goods are not delivered yet. Cancel the invoice in Accounts instead of returning it.');
        return view('/crm/accounts/sales-invoicing/return', compact('invoice'));
    }

    public function storeReturn(Request $request, $id)
    {
        $invoice = Invoice::with('items')->findOrFail($id);
        abort_if(in_array($invoice->status, ['draft', 'cancelled']) || in_array($invoice->fulfilment, ['reserved', 'dispatched'], true), 422, 'Only a delivered invoice can be returned.');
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

                // Goods wait in quarantine until the warehouse has inspected them (Warehouse, Returns).
                if ($item->product_id) {
                    app(StockReturns::class)->fromSalesReturn($salesReturn, $item, (int) $row['quantity'], $row['condition'] === 'good');
                }
            }

            $invoice->returned_amount += $returnAmount;
            $invoice->return_status = $invoice->returned_amount >= $invoice->total_amount ? 'full' : 'partial';
            $invoice->save();
            return $salesReturn;
        });

        return redirect()->route('sales.show', $invoice->id)->with('success', "Return {$return->return_number} created. The goods wait for inspection in the warehouse.");
    }

    public function changeStock(Product $product, int $delta, string $type, $reference, string $notes): void
    {
        $before = (int) $product->stock_quantity;
        $after = $before + $delta;
        abort_if($after < 0, 422, "Insufficient stock for {$product->product_name}.");
        $product->stock_quantity = $after;
        $product->stock_status = Product::stockStatusFor($after);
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
