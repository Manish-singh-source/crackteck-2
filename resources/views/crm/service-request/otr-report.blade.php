<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OTR {{ $case->request_id }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; max-width: 900px; margin: 0 auto; padding: 20px; font-size: 13px; }
        h1 { font-size: 20px; margin: 0; }
        h2 { font-size: 14px; border-bottom: 2px solid #222; padding-bottom: 4px; margin: 22px 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #bbb; padding: 5px 8px; text-align: left; vertical-align: top; }
        th { background: #f2f2f2; }
        .head { display: flex; justify-content: space-between; border-bottom: 2px solid #222; padding-bottom: 8px; }
        .photos img { width: 100px; height: 100px; object-fit: cover; border: 1px solid #bbb; margin: 0 6px 6px 0; }
        .text { white-space: pre-line; }
        .btn { padding: 6px 14px; border: 1px solid #222; background: #fff; cursor: pointer; text-decoration: none; color: #222; }
        .sign { display: flex; justify-content: space-between; margin-top: 50px; }
        .sign div { border-top: 1px solid #222; width: 40%; padding-top: 6px; text-align: center; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
@php
    $label = fn ($v) => $v ? ucwords(str_replace('_', ' ', $v)) : '—';
    $name = fn ($p) => $p ? trim("{$p->first_name} {$p->last_name}") : null;
    $a = $case->addressDetail;
    $media = fn ($json) => is_array($json) ? $json : (json_decode((string) $json, true) ?: []);
@endphp
<div class="no-print" style="display:flex;justify-content:space-between;margin-bottom:12px">
    <a class="btn" href="{{ url()->previous() }}">Back</a>
    <button class="btn" onclick="window.print()">Print / Save as PDF</button>
</div>

<div class="head">
    <div><h1>Onsite Technical Report (OTR)</h1><div>{{ config('app.name', 'Crackteck') }}</div></div>
    <div style="text-align:right">
        <div><strong>Case:</strong> {{ $case->request_id }}</div>
        <div><strong>Type:</strong> {{ $case->service_type === 'amc' ? 'AMC' : $label($case->service_type) }}</div>
        <div><strong>Report date:</strong> {{ now()->format('d M Y') }}</div>
    </div>
</div>

<h2>Customer &amp; site</h2>
<table>
    <tr><th style="width:18%">Customer</th><td>{{ $name($case->customer) ?? '—' }}</td><th style="width:18%">Phone</th><td>{{ $case->customer->phone ?? '—' }}</td></tr>
    <tr><th>Site address</th><td colspan="3">{{ $a ? implode(', ', array_filter([$a->branch_name, $a->address1, $a->address2, $a->city, $a->state, $a->pincode])) : '—' }}</td></tr>
    <tr><th>Requested</th><td>{{ \Carbon\Carbon::parse($case->request_date ?? $case->created_at)->format('d M Y') }}</td><th>Visit date</th><td>{{ $case->visit_date ? \Carbon\Carbon::parse($case->visit_date)->format('d M Y') : '—' }}{{ $case->reschedule_date ? ' (rescheduled '.\Carbon\Carbon::parse($case->reschedule_date)->format('d M Y').')' : '' }}</td></tr>
    <tr><th>Case status</th><td>{{ $label($case->status) }}</td><th>Engineer(s)</th><td>{{ $assignments->map(fn ($x) => $name($x->engineer).($x->status === 'active' ? '' : ' (earlier)'))->filter()->implode(', ') ?: 'Not assigned' }}</td></tr>
</table>

@foreach ($case->products as $product)
    <h2>{{ $loop->iteration }}. {{ $product->name }}</h2>
    <table>
        <tr><th style="width:18%">Brand / Model</th><td>{{ trim($product->brandLabel().' '.$product->model_no) ?: '—' }}</td><th style="width:18%">Serial / MAC</th><td>{{ $product->mac_address ?: '—' }}</td></tr>
        <tr><th>Complaint</th><td colspan="3" class="text">{{ $product->description ?: '—' }}</td></tr>
    </table>
    @forelse ($product->diagnosisDetails as $d)
        <table>
            <tr><th>Checked item</th><th style="width:16%">Result</th><th>Observation</th></tr>
            @forelse ($media($d->diagnosis_list) as $item)
                <tr><td>{{ is_array($item) ? ($item['name'] ?? '—') : $item }}</td><td>{{ $label(is_array($item) ? ($item['status'] ?? null) : null) }}</td><td>{{ is_array($item) ? ($item['report'] ?? '') : '' }}</td></tr>
            @empty
                <tr><td colspan="3">No checks recorded.</td></tr>
            @endforelse
            @if ($d->diagnosis_notes)<tr><th>Engineer's notes</th><td colspan="2" class="text">{{ $d->diagnosis_notes }}</td></tr>@endif
            <tr><th>Diagnosed by</th><td colspan="2">{{ $name($d->assignedEngineer?->engineer) ?? '—' }} {{ $d->completed_at ? '· '.\Carbon\Carbon::parse($d->completed_at)->format('d M Y, h:i A') : '' }}</td></tr>
        </table>
        @php $photos = array_merge($media($d->before_photos), $media($d->after_photos)); $videos = $media($d->diagnosis_videos); @endphp
        @if ($photos)
            <div class="photos">@foreach ($media($d->before_photos) as $p)<img src="{{ \App\Support\ApiMediaUrl::make($p) }}" title="Before">@endforeach @foreach ($media($d->after_photos) as $p)<img src="{{ \App\Support\ApiMediaUrl::make($p) }}" title="After">@endforeach</div>
        @endif
        @if ($videos)<p><strong>Videos on record:</strong> {{ count($videos) }} (see the case in the CRM)</p>@endif
    @empty
        <p>No diagnosis recorded.</p>
    @endforelse
    @if ($product->recommendation_type)<p class="text"><strong>Engineer recommendation:</strong> {{ $product->recommendationLabel() }}{{ $product->recommendation ? ': '.$product->recommendation : '' }}</p>@endif
    <p><strong>Work performed:</strong>
        @foreach ($remoteFixes->get($product->id, []) as $fix)<span class="text">{{ $fix->fix_description }} (remote)</span> @endforeach
        {{ $product->work_performed ?: ($remoteFixes->has($product->id) ? '' : 'Not recorded') }}
    </p>
@endforeach

<h2>Parts</h2>
<table>
    <tr><th>Part</th><th>Qty requested</th><th>Qty used</th><th>Status</th></tr>
    @forelse ($parts as $p)
        <tr><td>{{ $p->part_name ?? '—' }}</td><td>{{ $p->requested_quantity }}</td><td>{{ $p->used_quantity ?? 0 }}</td><td>{{ $label($p->status) }}</td></tr>
    @empty
        <tr><td colspan="4">No parts used.</td></tr>
    @endforelse
</table>

<h2>Outcome</h2>
<table>
    <tr><th style="width:18%">Charges</th><td>{{ $quotation ? '₹'.number_format($quotation->grand_total, 2).' ('.$label($quotation->payment_status).')' : 'No invoice' }}</td>
        <th style="width:18%">Closure</th><td>{{ $closure ? $label($closure->type).' – '.$label($closure->status).($closure->reason ? ': '.$closure->reason : '') : ($case->status === 'completed' ? 'Completed' : 'Open') }}</td></tr>
    <tr><th>Customer rating</th><td colspan="3">{{ $feedback ? str_repeat('★', (int) $feedback->rating).str_repeat('☆', 5 - (int) $feedback->rating).($feedback->comments ? ' – '.$feedback->comments : '') : 'Not rated yet' }}</td></tr>
</table>

<div class="sign"><div>Engineer signature</div><div>Customer signature &amp; seal</div></div>
</body>
</html>
