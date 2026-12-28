<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Job Sheet {{ $case->jobSheetNumber() }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; max-width: 900px; margin: 0 auto; padding: 20px; font-size: 14px; }
        h1 { font-size: 22px; margin: 0; }
        .head { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #222; padding-bottom: 10px; margin-bottom: 12px; }
        .head .doc { text-align: right; line-height: 1.6; white-space: nowrap; }
        h2 { font-size: 15px; border-bottom: 2px solid #222; padding-bottom: 4px; margin-top: 24px; }
        h3 { font-size: 14px; margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f2f2f2; }
        .text { white-space: pre-line; }
        textarea { width: 100%; box-sizing: border-box; padding: 6px; font: inherit; }
        button, .btn { padding: 6px 14px; border: 1px solid #222; background: #fff; color: #222; cursor: pointer; text-decoration: none; font-size: 13px; }
        .toolbar { display: flex; justify-content: space-between; margin-bottom: 16px; }
        .alert { border: 1px solid #2e7d32; color: #2e7d32; padding: 8px; margin-bottom: 12px; }
        .error { border-color: #c62828; color: #c62828; }
        .sign { display: flex; justify-content: space-between; padding-top: 60px; }
        .sign div { border-top: 1px solid #222; width: 40%; padding-top: 6px; text-align: center; }
        @media print { .no-print { display: none !important; } body { padding: 0; font-size: 12px; } th, td { padding: 4px 8px; } h2 { margin-top: 16px; } h3 { margin: 10px 0 5px; } p { margin: 4px 0; } tr, .sign { break-inside: avoid; } h2, h3 { break-after: avoid; } }
    </style>
</head>
<body>
@php
    $label = fn ($value) => $value ? ucwords(str_replace('_', ' ', $value)) : 'N/A';
    $name = fn ($person) => $person ? trim("{$person->first_name} {$person->last_name}") : null;
    $address = $case->addressDetail;
    $engineer = $name($case->activeAssignment?->engineer) ?? $name($case->remoteSupportJob?->engineer);
@endphp

<div class="toolbar no-print">
    <a class="btn" href="{{ route($case->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request', $case->id) }}">Back to Case</a>
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
</div>

@if (session('success'))
    <div class="alert no-print">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert error no-print">{{ $errors->first() }}</div>
@endif

<div class="head">
    @include('crm.service-request.partials.company-header')
    <div class="doc">
        <h1>Job Sheet</h1>
        <div><strong>No:</strong> {{ $case->jobSheetNumber() }}</div>
        <div><strong>Date:</strong> {{ $case->job_sheet_at?->format('d M Y') }}</div>
    </div>
</div>
<table>
    <tr><th>Case ID</th><td>{{ $case->request_id }}</td><th>Service Type</th><td>{{ $case->service_type === 'amc' ? 'AMC' : $label($case->service_type) }}</td></tr>
    <tr><th>Request Date</th><td>{{ \Carbon\Carbon::parse($case->request_date ?? $case->created_at)->format('d M Y') }}</td><th>Status</th><td>{{ $label($case->status) }}</td></tr>
    <tr><th>Customer</th><td>{{ $name($case->customer) ?? 'N/A' }}</td><th>Phone</th><td>{{ $case->customer?->phone ?? 'N/A' }}</td></tr>
    <tr><th>Address</th><td>{{ $address ? implode(', ', array_filter([$address->address1, $address->address2, $address->city, $address->state, $address->pincode])) : 'N/A' }}</td><th>Engineer</th><td>{{ $engineer ?? 'Not assigned' }}</td></tr>
</table>

@forelse ($case->products as $product)
    <h2>{{ $loop->iteration }}. {{ $product->name }}</h2>
    <table>
        <tr><th>Type</th><td>{{ $product->typeLabel() }}</td><th>Brand</th><td>{{ $product->brandLabel() }}</td></tr>
        <tr><th>Model No</th><td>{{ $product->model_no ?: 'N/A' }}</td><th>Serial / MAC</th><td>{{ $product->mac_address ?: 'N/A' }}</td></tr>
        <tr><th>Status</th><td colspan="3">{{ $label($product->status) }}</td></tr>
        <tr><th>Reported Issue</th><td colspan="3" class="text">{{ $product->description ?: 'N/A' }}</td></tr>
    </table>

    @php $intake = $pickups->get($product->id)?->first(); $est = $estimates->get($product->id)?->first(); @endphp
    @if ($intake || $est)
        <h3>Workshop repair</h3>
        <table>
            @if ($intake)
                <tr><th>Received in workshop</th><td>{{ $intake->received_at?->format('d M Y, h:i A') ?? 'In transit' }}{{ $intake->walk_in ? ' (walk-in)' : '' }}</td><th>Slip no.</th><td>{{ $intake->slip_number ?: '—' }}</td></tr>
                <tr><th>Condition at receipt</th><td>{{ $intake->condition_notes ?: 'Not recorded' }}</td><th>Accessories</th><td>{{ $intake->accessories ?: 'None' }}</td></tr>
            @endif
            <tr><th>Workshop engineer</th><td colspan="3">{{ $staff[$product->workshop_engineer_id] ?? 'Not assigned' }}</td></tr>
            @if ($est)
                <tr><th>Estimate</th><td>{{ $est->estimate_number }} · ₹{{ number_format($est->grand_total, 2) }}</td><th>Customer decision</th><td>{{ $label($est->status) }}{{ $est->responded_at ? ' · '.\Carbon\Carbon::parse($est->responded_at)->format('d M Y') : '' }}</td></tr>
                <tr><th>Repair</th><td>{{ $label($est->repair_status) }}{{ $est->repair_completed_at ? ' · done '.\Carbon\Carbon::parse($est->repair_completed_at)->format('d M Y').' by '.($staff[$est->repair_completed_by] ?? '—') : '' }}</td>
                    <th>Quality check</th><td>{{ $label($est->qc_status) }}{{ $est->qc_at ? ' · '.\Carbon\Carbon::parse($est->qc_at)->format('d M Y').' by '.($staff[$est->qc_by] ?? '—') : '' }}{{ $est->qc_failed_count ? ' (failed '.$est->qc_failed_count.'×)' : '' }}</td></tr>
                @if ($est->repair_notes || $est->qc_notes)<tr><th>Repair / QC notes</th><td colspan="3" class="text">{{ trim($est->repair_notes."\n".$est->qc_notes) }}</td></tr>@endif
                @foreach (json_decode((string) $est->qc_history, true) ?: [] as $check)
                    @if ($check['result'] === 'failed')<tr><th>Failed quality check</th><td colspan="3" class="text">{{ \Carbon\Carbon::parse($check['at'])->format('d M Y') }}: {{ $check['notes'] }}</td></tr>@endif
                @endforeach
                @foreach (json_decode((string) $est->items, true) ?: [] as $it)
                    @if ($loop->first)<tr><th colspan="4">Estimate lines</th></tr>@endif
                    <tr><td colspan="2">{{ $it['description'] ?? ($it['name'] ?? 'Item') }}</td><td>{{ $it['quantity'] ?? ($it['qty'] ?? 1) }} × ₹{{ number_format((float) ($it['unit_price'] ?? ($it['price'] ?? 0)), 2) }}</td><td>{{ $label($it['type'] ?? null) }}</td></tr>
                @endforeach
            @endif
            @if ($return = $returns->get($product->id)?->first())
                <tr><th>{{ $return->reinstallation ? 'Delivery and reinstallation' : 'Delivery' }}</th><td colspan="3" class="text">{{ $name($return->assignedPerson) ?? '—' }} · {{ $return->delivered_at ? 'delivered '.$return->delivered_at->format('d M Y') : $label($return->status) }}{{ $return->reinstallation ? ' · '.($return->installed_at ? 'installed '.$return->installed_at->format('d M Y')."\n".$return->installation_notes : 'installation pending') : '' }}</td></tr>
            @endif
        </table>
    @endif

    @php $deviceHistory = $product->repairHistory(); @endphp
    @if ($deviceHistory->isNotEmpty())
        <h3>Previous repairs of this device</h3>
        <table>
            <tr><th>Date</th><th>Case</th><th>Status</th><th>Work performed</th></tr>
            @foreach ($deviceHistory as $h)
                <tr>
                    <td>{{ $h->created_at?->format('d M Y') }}</td>
                    <td>#{{ $h->serviceRequest?->request_id }}</td>
                    <td>{{ $label($h->status) }}</td>
                    <td class="text">{{ \Illuminate\Support\Str::limit($h->work_performed ?: 'N/A', 200) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h3>Diagnosis</h3>
    <table>
        <tr><th>Check</th><th>Result</th><th>Remarks</th><th>Engineer</th></tr>
        @php $rows = 0; @endphp
        @foreach ($product->diagnosisDetails as $diagnosis)
            @foreach (json_decode($diagnosis->diagnosis_list, true) ?: [] as $item)
                @php $rows++; @endphp
                <tr>
                    <td>{{ is_array($item) ? ($item['name'] ?? 'N/A') : $item }}</td>
                    <td>{{ $label(is_array($item) ? ($item['status'] ?? null) : null) }}</td>
                    <td>{{ is_array($item) ? ($item['report'] ?? '') : '' }}</td>
                    <td>{{ $name($diagnosis->assignedEngineer?->engineer) ?? 'N/A' }}</td>
                </tr>
            @endforeach
            @if ($diagnosis->diagnosis_notes)
                <tr><th>Notes</th><td colspan="3" class="text">{{ $diagnosis->diagnosis_notes }}</td></tr>
            @endif
        @endforeach
        @if ($rows === 0)
            <tr><td colspan="4">No diagnosis recorded.</td></tr>
        @endif
    </table>

    <h3>Engineer Recommendation</h3>
    @if ($product->recommendation_type)
        <p class="text"><strong>{{ $product->recommendationLabel() }}</strong>{{ $product->recommendation ? ': '.$product->recommendation : '' }}</p>
        <small>Recorded by {{ $name($product->recommendedBy) ?? 'N/A' }} on {{ $product->recommendation_at?->format('d M Y, h:i A') ?? 'N/A' }}</small>
    @else
        <p>Not recorded yet.</p>
    @endif

    <h3>Work Performed</h3>
    @foreach ($remoteFixes->get($product->id, []) as $fix)
        <p class="text"><strong>Remote support:</strong> {{ $fix->fix_description }}</p>
    @endforeach
    @if ($product->work_performed)
        <p class="text">{{ $product->work_performed }}</p>
        <small>Recorded by {{ $staff[$product->work_performed_by] ?? 'N/A' }} on {{ \Carbon\Carbon::parse($product->work_performed_at)->format('d M Y, h:i A') }}</small>
    @elseif (! $remoteFixes->has($product->id))
        <p>Not recorded yet.</p>
    @endif
    <form class="no-print" method="POST" action="{{ route('service-request.work-performed', [$case->id, $product->id]) }}">
        @csrf
        <textarea name="work_performed" rows="3" maxlength="5000" required placeholder="Describe the work done on this product">{{ $product->work_performed }}</textarea>
        <button type="submit">Save work performed</button>
    </form>
@empty
    <p>No products on this case.</p>
@endforelse

<h2>Parts</h2>
<table>
    <tr><th>Part</th><th>For Product</th><th>Requested</th><th>Used</th><th>Status</th></tr>
    @forelse ($parts as $part)
        <tr>
            <td>{{ $part->part_name ?? 'N/A' }}</td>
            <td>{{ $case->products->firstWhere('id', $part->product_id)?->name ?? 'N/A' }}</td>
            <td>{{ $part->requested_quantity }}</td>
            <td>{{ $part->used_quantity ?? ($part->status === 'used' ? $part->requested_quantity : 0) }}</td>
            <td>{{ $label($part->status) }}</td>
        </tr>
    @empty
        <tr><td colspan="5">No parts on this case.</td></tr>
    @endforelse
</table>

<div class="sign">
    <div>Engineer Signature</div>
    <div>Customer Signature</div>
</div>
</body>
</html>
