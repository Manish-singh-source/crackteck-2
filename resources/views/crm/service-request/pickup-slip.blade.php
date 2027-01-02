<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pickup Slip {{ $pickup->slip_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; max-width: 780px; margin: 0 auto; padding: 20px; font-size: 13px; }
        h1 { font-size: 20px; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f2f2f2; width: 22%; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; border-bottom: 2px solid #222; padding-bottom: 8px; }
        .photos img { width: 110px; height: 110px; object-fit: cover; border: 1px solid #bbb; margin: 0 6px 6px 0; }
        .terms { font-size: 11px; color: #555; }
        .sign { display: flex; justify-content: space-between; margin-top: 50px; }
        .sign div { border-top: 1px solid #222; width: 40%; padding-top: 6px; text-align: center; }
        .btn { padding: 6px 14px; border: 1px solid #222; background: #fff; cursor: pointer; text-decoration: none; color: #222; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
        @if ($pdf ?? false)
            /* The PDF writer has no flexbox. */
            .no-print { display: none; }
            .head, .sign { display: block; }
            .sign div { display: inline-block; margin-right: 12%; }
        @endif
    </style>
</head>
<body>
@php
    $case = $pickup->serviceRequest;
    $device = $pickup->serviceRequestProduct;
    $c = $case?->customer;
    $a = $case?->addressDetail;
    $by = $pickup->assignedPerson ? trim($pickup->assignedPerson->first_name.' '.$pickup->assignedPerson->last_name) : null;
@endphp
@unless ($pdf ?? false)
<div class="no-print" style="display:flex;justify-content:space-between;margin-bottom:12px">
    <a class="btn" href="{{ url()->previous() }}">Back</a>
    <button class="btn" onclick="window.print()">Print / Save as PDF</button>
</div>
@endunless

<div class="head">
    @include('crm.service-request.partials.company-header')
    <div style="text-align:right;line-height:1.6;white-space:nowrap">
        <h1>{{ $pickup->walk_in ? 'Device Receipt (walk-in)' : 'Device Pickup Slip' }}</h1>
        <div><strong>Slip No:</strong> {{ $pickup->slip_number }}</div>
        <div><strong>Case:</strong> {{ $case?->request_id }}</div>
        <div><strong>{{ $pickup->walk_in ? 'Received' : 'Picked up' }}:</strong> {{ ($pickup->walk_in ? $pickup->received_at : ($pickup->picked_at ?? $pickup->received_at))?->format('d M Y, h:i A') ?? '—' }}</div>
    </div>
</div>

<table>
    <tr><th>Customer</th><td>{{ $c ? trim($c->first_name.' '.$c->last_name) : '—' }}</td><th>Phone</th><td>{{ $c->phone ?? '—' }}</td></tr>
    <tr><th>Address</th><td colspan="3">{{ $a ? implode(', ', array_filter([$a->address1, $a->address2, $a->city, $a->state, $a->pincode])) : '—' }}</td></tr>
</table>

<table>
    <tr><th>Device</th><td>{{ $device->name ?? '—' }}</td><th>Brand / Model</th><td>{{ trim(($device?->brandLabel() ?? '').' '.($device->model_no ?? '')) ?: '—' }}</td></tr>
    <tr><th>Serial / MAC</th><td>{{ $device->mac_address ?? '—' }}</td><th>Type</th><td>{{ $device?->typeLabel() ?? '—' }}</td></tr>
    <tr><th>Reported issue</th><td colspan="3">{{ $device->description ?? '—' }}</td></tr>
    <tr><th>Condition at {{ $pickup->walk_in ? 'receipt' : 'pickup' }}</th><td colspan="3">{{ $pickup->condition_notes ?: 'Not recorded' }}</td></tr>
    <tr><th>Accessories received</th><td colspan="3">{{ $pickup->accessories ?: 'None' }}</td></tr>
    <tr><th>{{ $pickup->walk_in ? 'Received by' : 'Collected by' }}</th><td colspan="3">{{ $by ?? '—' }} {{ $pickup->assigned_person_type ? '('.str_replace('_', ' ', $pickup->assigned_person_type).')' : '' }}</td></tr>
</table>

@if (! empty($pickup->pickup_photos))
    <div class="photos"><strong>Photos at {{ $pickup->walk_in ? 'receipt' : 'pickup' }}</strong><br>
        @foreach ($pickup->pickup_photos as $p)<img src="{{ ($pdf ?? false) ? \Illuminate\Support\Facades\Storage::disk('public')->path($p) : \App\Support\ApiMediaUrl::make($p) }}" alt="photo">@endforeach
    </div>
@endif

<p class="terms">Keep this slip and quote the slip number to collect the device. The device is checked and a repair estimate is sent for approval before any chargeable work. Data on storage media is the customer's responsibility; please keep a backup. Devices not collected within 30 days of repair completion may attract storage charges.</p>

<div class="sign"><div>Customer signature</div><div>{{ $pickup->walk_in ? 'Received by (service centre)' : 'Collected by' }}</div></div>
</body>
</html>
