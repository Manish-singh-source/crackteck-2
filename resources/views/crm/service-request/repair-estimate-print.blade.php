<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Repair Estimate {{ $estimate->estimate_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; margin: 32px; font-size: 13px; }
        h1 { font-size: 20px; margin: 0; }
        .muted { color: #666; }
        .row { display: flex; justify-content: space-between; gap: 24px; margin: 16px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
        th { background: #f3f3f3; }
        .r { text-align: right; }
        .total td { font-weight: bold; }
        .status { display: inline-block; padding: 2px 8px; border: 1px solid #999; border-radius: 4px; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
@php
    $sr = $estimate->serviceRequest;
    $customer = $sr?->customer;
    $address = $sr?->customerAddress;
@endphp
<button class="no-print" onclick="window.print()" style="float:right">Print / Save as PDF</button>
<h1>Repair Estimate</h1>
<div class="muted">{{ $estimate->estimate_number }} · {{ $estimate->created_at->format('d M Y') }}</div>
<div class="status">{{ \App\Models\RepairEstimate::STATUS_LABELS[$estimate->status][0] ?? $estimate->status }}</div>

<div class="row">
    <div>
        <strong>Customer</strong><br>
        {{ trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: 'N/A' }}<br>
        {{ $customer->phone ?? '' }}<br>
        @if ($address)
            {{ $address->address1 }} {{ $address->address2 }}, {{ $address->city }} {{ $address->pincode }}
        @endif
    </div>
    <div>
        <strong>Service request</strong><br>
        {{ $sr->request_id ?? '#' . $estimate->service_request_id }}<br>
        Device: {{ $estimate->product->name ?? 'N/A' }}
        @if ($estimate->product?->model_no) ({{ $estimate->product->model_no }}) @endif<br>
        @if ($estimate->valid_until) Valid until {{ $estimate->valid_until->format('d M Y') }} @endif
    </div>
</div>

<table>
    <thead><tr><th>#</th><th>Type</th><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead>
    <tbody>
    @foreach ($estimate->items ?? [] as $i => $line)
        <tr>
            <td>{{ $i + 1 }}</td><td>{{ ucfirst($line['type']) }}</td><td>{{ $line['description'] }}</td>
            <td class="r">{{ $line['quantity'] }}</td><td class="r">₹{{ number_format($line['unit_price'], 2) }}</td><td class="r">₹{{ number_format($line['amount'], 2) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="5" class="r">Parts</td><td class="r">₹{{ number_format($estimate->parts_total, 2) }}</td></tr>
        <tr><td colspan="5" class="r">Labour</td><td class="r">₹{{ number_format($estimate->labour_total, 2) }}</td></tr>
        <tr><td colspan="5" class="r">Tax ({{ rtrim(rtrim(number_format($estimate->tax_percent, 2), '0'), '.') }}%)</td><td class="r">₹{{ number_format($estimate->tax_amount, 2) }}</td></tr>
        <tr class="total"><td colspan="5" class="r">Total</td><td class="r">₹{{ number_format($estimate->grand_total, 2) }}</td></tr>
    </tfoot>
</table>

@if ($estimate->notes)<p><strong>Notes:</strong> {{ $estimate->notes }}</p>@endif
@if ($estimate->responded_at)
    <p><strong>Customer decision:</strong> {{ ucfirst($estimate->status) }} on {{ $estimate->responded_at->format('d M Y, h:i A') }}
        ({{ $estimate->responded_via === 'customer_app' ? 'customer app' : 'recorded by staff' }})@if ($estimate->response_note) - {{ $estimate->response_note }}@endif</p>
@endif
</body>
</html>
