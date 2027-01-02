<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px}table{width:100%;border-collapse:collapse;margin-top:10px}td,th{border:1px solid #ccc;padding:5px;text-align:left;vertical-align:top}</style></head>
<body>
    <h2>{{ config('company.name') }} &mdash; AMC Maintenance Visit Report</h2>
    <table>
        <tr><th>AMC</th><td>{{ $amc->request_id }}</td><th>Visit</th><td>{{ $visit->visits_count }}</td></tr>
        <tr><th>Customer</th><td>{{ trim(($amc->customer?->first_name ?? '').' '.($amc->customer?->last_name ?? '')) }}</td><th>Completed on</th><td>{{ $visit->completed_at ? \Illuminate\Support\Carbon::parse($visit->completed_at)->format('d M Y') : '-' }}</td></tr>
        <tr><th>Remarks</th><td colspan="3">{{ $visit->remarks ?: '-' }}</td></tr>
        <tr><th>Report</th><td colspan="3">{{ is_string($visit->report) && ! str_starts_with($visit->report, 'uploads') ? $visit->report : '-' }}</td></tr>
    </table>
    <table>
        <tr><th>Covered device</th><th>Brand / model</th><th>Serial</th></tr>
        @foreach ($amc->amcProducts as $d)
            <tr><td>{{ $d->name }}</td><td>{{ collect([$d->brand, $d->model_no])->filter()->join(' / ') }}</td><td>{{ $d->sku ?: $d->mac_address }}</td></tr>
        @endforeach
    </table>
</body>
</html>
