<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Proof of Delivery {{ $order->order_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; max-width: 780px; margin: 0 auto; padding: 20px; font-size: 13px; }
        h1 { font-size: 20px; margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f2f2f2; }
        img.p { width: 120px; height: 120px; object-fit: cover; border: 1px solid #bbb; margin: 0 6px 6px 0; }
        .btn { padding: 6px 14px; border: 1px solid #222; background: #fff; cursor: pointer; text-decoration: none; color: #222; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
@php $a = $order->shippingAddress; $reasons = \App\Services\DeliveryAttemptService::REASONS; @endphp
<div class="no-print" style="display:flex;justify-content:space-between;margin-bottom:12px"><a class="btn" href="{{ url()->previous() }}">Back</a><button class="btn" onclick="window.print()">Print / Save as PDF</button></div>
<h1>Proof of Delivery</h1>
<table>
    <tr><th style="width:22%">Order</th><td>{{ $order->order_number }}</td><th style="width:22%">Status</th><td>{{ ucwords(str_replace('_', ' ', $order->status)) }}</td></tr>
    <tr><th>Customer</th><td>{{ trim(($order->customer->first_name ?? '').' '.($order->customer->last_name ?? '')) }}</td><th>Phone</th><td>{{ $order->customer->phone ?? '—' }}</td></tr>
    <tr><th>Delivered to</th><td colspan="3">{{ $a ? implode(', ', array_filter([$a->address1 ?? null, $a->address2 ?? null, $a->city ?? null, $a->state ?? null, $a->pincode ?? null])) : '—' }}</td></tr>
    <tr><th>Delivered at</th><td>{{ $order->delivered_at?->format('d M Y, h:i A') ?? '—' }}</td><th>Delivered by</th><td>{{ $order->assignedPerson ? trim($order->assignedPerson->first_name.' '.$order->assignedPerson->last_name) : '—' }}</td></tr>
    <tr><th>Confirmation</th><td>{{ $order->delivery_confirmation === 'otp' ? 'Customer OTP verified '.$order->otp_verified_at?->format('d M Y, h:i A') : 'Marked by office' }}</td><th>Received by</th><td>{{ $order->received_by_name ?: '—' }}</td></tr>
</table>
<table>
    <tr><th>Item</th><th style="width:12%">Qty</th></tr>
    @foreach ($order->orderItems as $i)<tr><td>{{ $i->product_name ?? ('Item #'.$i->id) }}</td><td>{{ $i->quantity }}</td></tr>@endforeach
</table>
@if ($order->delivery_signature)<p><strong>Customer signature</strong><br><img src="{{ \App\Support\ApiMediaUrl::make($order->delivery_signature) }}" style="max-width:300px;max-height:120px;border:1px solid #bbb"></p>@endif
@if (! empty($order->delivery_photos))<p><strong>Delivery photos</strong><br>@foreach ($order->delivery_photos as $p)<img class="p" src="{{ \App\Support\ApiMediaUrl::make($p) }}">@endforeach</p>@endif
@if ($attempts->isNotEmpty())
    <table><tr><th>Earlier attempt</th><th>Reason</th><th>Outcome</th></tr>
        @foreach ($attempts as $t)<tr><td>{{ \Carbon\Carbon::parse($t->attempted_at)->format('d M Y, h:i A') }}</td><td>{{ $reasons[$t->reason] ?? $t->reason }}{{ $t->notes ? ' – '.$t->notes : '' }}</td><td>{{ ucwords(str_replace('_', ' ', $t->status)) }}{{ $t->rescheduled_to ? ' to '.\Carbon\Carbon::parse($t->rescheduled_to)->format('d M Y') : '' }}</td></tr>@endforeach
    </table>
@endif
</body>
</html>
