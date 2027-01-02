<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px}table{width:100%;border-collapse:collapse;margin-top:10px}td,th{border:1px solid #ccc;padding:5px;text-align:left}.r{text-align:right}</style></head>
<body>
    <h2>{{ config('company.name') }} &mdash; Tax Invoice</h2>
    <div>{{ config('company.address') }} @if (config('company.gstin')) | GSTIN: {{ config('company.gstin') }} @endif</div>
    <table>
        <tr><th>Invoice</th><td>{{ $invoice->invoice_number }}</td><th>Date</th><td>{{ \Illuminate\Support\Carbon::parse($invoice->invoice_date ?? $invoice->created_at)->format('d M Y') }}</td></tr>
        <tr><th>Customer</th><td colspan="3">{{ trim($customer->first_name.' '.$customer->last_name) }}</td></tr>
    </table>
    <table>
        <tr><th>Item</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">GST %</th><th class="r">Amount</th></tr>
        @foreach ($invoice->items as $item)
            <tr><td>{{ $item->name }}</td><td class="r">{{ $item->quantity }}</td><td class="r">{{ number_format((float) $item->unit_price, 2) }}</td><td class="r">{{ (float) $item->tax_rate }}</td><td class="r">{{ number_format((float) $item->line_total, 2) }}</td></tr>
        @endforeach
        <tr><td colspan="4" class="r">Subtotal</td><td class="r">{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
        <tr><td colspan="4" class="r">Discount</td><td class="r">{{ number_format((float) $invoice->total_discount, 2) }}</td></tr>
        <tr><td colspan="4" class="r">GST</td><td class="r">{{ number_format((float) $invoice->total_tax, 2) }}</td></tr>
        <tr><th colspan="4" class="r">Total (INR)</th><th class="r">{{ number_format((float) $invoice->grand_total, 2) }}</th></tr>
        <tr><td colspan="4" class="r">Paid</td><td class="r">{{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
    </table>
</body>
</html>
