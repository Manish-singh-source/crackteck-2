<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice #{{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; margin: 0; padding: 20px; color: #333; font-size: 12px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
        .company-name { font-size: 24px; font-weight: bold; margin-bottom: 5px; }
        .invoice-title { font-size: 20px; color: #666; margin-top: 10px; }
        .invoice-info, .addresses { width: 100%; margin-bottom: 30px; }
        .invoice-info td, .addresses td { width: 50%; vertical-align: top; }
        .text-right { text-align: right; }
        h3, h4 { margin-top: 0; color: #333; border-bottom: 1px solid #ddd; padding-bottom: 5px; }
        .table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .table th, .table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .table th { background-color: #f5f5f5; font-weight: bold; }
        .table .text-center { text-align: center; }
        .table .text-right { text-align: right; }
        .totals { width: 300px; margin-left: auto; margin-bottom: 30px; }
        .totals table { width: 100%; border-collapse: collapse; }
        .totals td { padding: 5px 10px; border-bottom: 1px solid #ddd; }
        .totals .total-row { font-weight: bold; background-color: #f5f5f5; }
        .footer { text-align: center; margin-top: 50px; padding-top: 20px; border-top: 1px solid #ddd; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="company-name">SRB Computers</div>
        <div>Your Technology Partner</div>
        <div class="invoice-title">INVOICE</div>
    </div>

    <table class="invoice-info">
        <tr>
            <td>
                <h3>Invoice Details</h3>
                <p><strong>Invoice Number:</strong> #{{ $invoice->invoice_number }}</p>
                <p><strong>Invoice Date:</strong> {{ $invoice->invoice_date }}</p>
                <p><strong>Due Date:</strong> {{ $invoice->due_date }}</p>
                <p><strong>Status:</strong> {{ ucwords(str_replace('_', ' ', $invoice->status)) }}</p>
            </td>
            <td>
                <h3>Customer Details</h3>
                <p><strong>Name:</strong> {{ trim(($invoice->customer->first_name ?? '') . ' ' . ($invoice->customer->last_name ?? '')) }}</p>
                <p><strong>Email:</strong> {{ $invoice->customer->email ?? 'N/A' }}</p>
                <p><strong>Phone:</strong> {{ $invoice->customer->phone ?? 'N/A' }}</p>
            </td>
        </tr>
    </table>

    <table class="table">
        <thead>
            <tr>
                <th class="text-center" style="width: 40px;">S.No</th>
                <th>Item Description</th>
                <th>Product</th>
                <th class="text-center">QTY</th>
                <th class="text-right">Rate</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $index => $item)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td>{{ $item->item_description }}</td>
                <td>{{ $item->product->product_name ?? 'Service / Other' }}</td>
                <td class="text-center">{{ $item->quantity }}</td>
                <td class="text-right">{{ $invoice->currency }} {{ number_format($item->unit_price, 2) }}</td>
                <td class="text-right">{{ $invoice->currency }} {{ number_format($item->line_total, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr style="background-color: #f5f5f5; font-weight: bold;">
                <td colspan="3"><strong>Total</strong></td>
                <td class="text-center"><strong>{{ $invoice->items->sum('quantity') }}</strong></td>
                <td></td>
                <td class="text-right"><strong>{{ $invoice->currency }} {{ number_format($invoice->subtotal, 2) }}</strong></td>
            </tr>
        </tfoot>
    </table>

    <div class="totals">
        <table>
            <tr><td>Subtotal:</td><td class="text-right">{{ $invoice->currency }} {{ number_format($invoice->subtotal, 2) }}</td></tr>
            <tr><td>Discount:</td><td class="text-right">-{{ $invoice->currency }} {{ number_format($invoice->discount_amount, 2) }}</td></tr>
            <tr><td>Tax:</td><td class="text-right">{{ $invoice->currency }} {{ number_format($invoice->tax_amount, 2) }}</td></tr>
            <tr class="total-row"><td><strong>Total Amount:</strong></td><td class="text-right"><strong>{{ $invoice->currency }} {{ number_format($invoice->total_amount, 2) }}</strong></td></tr>
        </table>
    </div>

    @if($invoice->notes)
        <p><strong>Notes:</strong> {{ $invoice->notes }}</p>
    @endif

    <div class="footer">
        <p>Thank you for your business!</p>
        <p>This is a computer generated invoice and does not require signature.</p>
    </div>
</body>
</html>
