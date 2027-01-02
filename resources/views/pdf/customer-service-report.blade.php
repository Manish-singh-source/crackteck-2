<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 17px; margin: 0 0 2px; }
        h2 { font-size: 13px; margin: 16px 0 6px; border-bottom: 1px solid #999; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #ccc; padding: 4px 6px; text-align: left; vertical-align: top; }
    </style>
</head>
<body>
    <h1>{{ config('company.name') }} &mdash; Onsite Technical Report</h1>
    <div>{{ config('company.address') }} | {{ config('company.phone') }}</div>

    <h2>Case</h2>
    <table>
        <tr><th>Case ID</th><td>{{ $case->request_id }}</td><th>Date</th><td>{{ \Illuminate\Support\Carbon::parse($case->request_date ?? $case->created_at)->format('d M Y') }}</td></tr>
        <tr><th>Service</th><td>{{ \Illuminate\Support\Str::headline($case->service_type) }}</td><th>Status</th><td>{{ \Illuminate\Support\Str::headline($case->status) }}</td></tr>
        <tr><th>Customer</th><td>{{ trim(($case->customer?->first_name ?? '').' '.($case->customer?->last_name ?? '')) }}</td><th>Engineer(s)</th><td>{{ $engineers->join(', ') ?: '-' }}</td></tr>
        <tr><th>Address</th><td colspan="3">{{ collect([$case->customerAddress?->address1, $case->customerAddress?->address2, $case->customerAddress?->city, $case->customerAddress?->pincode])->filter()->join(', ') ?: '-' }}</td></tr>
    </table>

    <h2>Devices and work done</h2>
    <table>
        <tr><th>Device</th><th>Issue reported</th><th>Findings</th><th>Solution</th></tr>
        @foreach ($devices as $d)
            <tr>
                <td>{{ $d['name'] }}<br>{{ collect([$d['brand'], $d['model_no'], $d['serial']])->filter()->join(' / ') }}</td>
                <td>{{ $d['issue'] ?: '-' }}</td>
                <td>{{ implode('; ', $d['findings']) ?: '-' }}</td>
                <td>{{ implode('; ', $d['solution']) ?: '-' }}@if ($d['recommendation'])<br>Recommendation: {{ $d['recommendation'] }}@endif</td>
            </tr>
        @endforeach
    </table>

    <h2>Spare parts used</h2>
    @if ($parts->isEmpty())
        <p>No spare parts used.</p>
    @else
        <table>
            <tr><th>Part</th><th>Quantity</th></tr>
            @foreach ($parts as $part)
                <tr><td>{{ $part['name'] }}</td><td>{{ $part['quantity'] }}</td></tr>
            @endforeach
        </table>
    @endif
</body>
</html>
