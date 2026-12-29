<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; max-width: 820px; margin: 0 auto; padding: 20px; font-size: 13px; }
        h1 { font-size: 22px; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f2f2f2; }
        .r { text-align: right; }
        .head { display: flex; justify-content: space-between; border-bottom: 2px solid #222; padding-bottom: 8px; }
        .btn { padding: 6px 14px; border: 1px solid #222; background: #fff; cursor: pointer; text-decoration: none; color: #222; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $c = $amc->customer; $ad = $amc->customerAddress; $co = $c?->companyDetails;
    $rate = (float) ($amc->amcPlan?->tax ?? 0);
    $balance = max(0, $invoice->total_amount - $invoice->paid_amount);
@endphp
<div class="no-print" style="display:flex;justify-content:space-between;margin-bottom:12px">
    <a class="btn" href="{{ url()->previous() }}">Back</a>
    <button class="btn" onclick="window.print()">Print / Save as PDF</button>
</div>
<div class="head">
    <div><h1>Tax Invoice</h1><div>{{ $invoice->invoice_type === 'amc_renewal' ? 'AMC renewal' : 'Annual Maintenance Contract' }}</div>@if (config('company.gstin'))<div>Seller GSTIN: {{ config('company.gstin') }}</div>@endif</div>
    <div class="r">
        <div><strong>Invoice no:</strong> {{ $invoice->invoice_number }}</div>
        <div><strong>Date:</strong> {{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') }}</div>
        <div><strong>Due:</strong> {{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '—' }}</div>
        <div><strong>AMC:</strong> {{ $amc->request_id }}</div>
    </div>
</div>

<table>
    <tr><th style="width:20%">Bill to</th><td>{{ trim(($c->first_name ?? '').' '.($c->last_name ?? '')) }}<br>{{ $c->phone ?? '' }} {{ $c->email ? '· '.$c->email : '' }}
        @if ($ad)<br>{{ implode(', ', array_filter([$ad->address1, $ad->address2, $ad->city, $ad->state, $ad->pincode])) }}@endif
        @if ($co?->company_name)<br>{{ $co->company_name }}@endif
        @if ($co?->gst_no)<br><strong>GSTIN:</strong> {{ strtoupper($co->gst_no) }}@endif</td></tr>
    <tr><th>Contract period</th><td>{{ $amc->contractStart()?->format('d M Y') }} to {{ $amc->contractEnd()?->format('d M Y') ?? '—' }} ({{ $amc->amcPlan?->duration }} months, {{ $amc->amcPlan?->total_visits ?? '—' }} visits, {{ ucfirst($amc->amc_type ?? '') }})</td></tr>
    @if ($amc->renewed_from_id)<tr><th>Renewal of</th><td>{{ optional($amc->renewedFrom)->request_id }}</td></tr>@endif
</table>

<table>
    <tr><th>Description</th><th class="r" style="width:18%">Taxable value</th><th class="r" style="width:14%">GST {{ $rate }}%</th><th class="r" style="width:16%">Amount</th></tr>
    <tr><td>{{ $amc->amcPlan?->plan_name ?? 'AMC' }} – maintenance of {{ $amc->amcProducts->count() }} device(s)
            <div style="font-size:11px;color:#555">{{ $amc->amcProducts->map(fn ($d) => trim($d->name.' '.$d->model_no).($d->barcode ? ' ['.$d->barcode.']' : ''))->implode('; ') }}</div></td>
        <td class="r">{{ $money($invoice->subtotal) }}</td><td class="r">{{ $money($invoice->tax_amount) }}</td><td class="r">{{ $money($invoice->total_amount) }}</td></tr>
    <tr><td class="r" colspan="3">CGST {{ $rate / 2 }}% / SGST {{ $rate / 2 }}% (intra-state)</td><td class="r">{{ $money($invoice->tax_amount / 2) }} + {{ $money($invoice->tax_amount / 2) }}</td></tr>
    <tr><th class="r" colspan="3">Total</th><th class="r">{{ $money($invoice->total_amount) }}</th></tr>
    <tr><td class="r" colspan="3">Paid</td><td class="r">{{ $money($invoice->paid_amount) }}</td></tr>
    <tr><th class="r" colspan="3">Balance due</th><th class="r">{{ $money($balance) }}</th></tr>
</table>
<p style="font-size:11px;color:#555">{{ $invoice->notes }}</p>
<div style="display:flex;justify-content:flex-end;margin-top:50px"><div style="border-top:1px solid #222;width:40%;text-align:center;padding-top:6px">Authorised signatory</div></div>
</body>
</html>
