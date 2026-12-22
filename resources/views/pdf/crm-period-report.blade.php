<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #10243d; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 18px 0 6px; color: #0d3b66; border-bottom: 1px solid #d9e2ec; padding-bottom: 4px; }
        .muted { color: #68798f; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #ecf0f4; text-align: left; }
        th { background: #f4f7fb; font-size: 10px; text-transform: uppercase; color: #52606d; }
        td.num, th.num { text-align: right; }
        .up { color: #15803d; } .down { color: #b91c1c; }
    </style>
</head>
<body>
    <h1>{{ $report['title'] }}</h1>
    <div class="muted">Period: {{ $report['from'] }} to {{ $report['to'] }} &middot; Generated {{ $report['generated_at'] }}</div>

    <h2>Activity in this period</h2>
    <table>
        <thead><tr><th>Metric</th><th class="num">This period</th><th class="num">{{ $report['compare_label'] }}</th><th class="num">Change</th></tr></thead>
        <tbody>
        @foreach ($report['activity'] as $r)
            <tr>
                <td>{{ $r['label'] }}</td>
                <td class="num">{{ number_format($r['current'], is_float($r['current']) ? 2 : 0) }}</td>
                <td class="num">{{ number_format($r['previous'], is_float($r['previous']) ? 2 : 0) }}</td>
                <td class="num {{ $r['change'] > 0 ? 'up' : ($r['change'] < 0 ? 'down' : '') }}">{{ $r['change'] > 0 ? '+' : '' }}{{ $r['change'] }}%</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>Open work right now</h2>
    <table>
        <tbody>
        @foreach ($report['snapshot'] as $r)
            <tr><td>{{ $r['label'] }}</td><td class="num">{{ number_format($r['value']) }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if (count($report['overdue_cases']))
        <h2>Overdue service cases</h2>
        <table>
            <thead><tr><th>Case ID</th><th>Type</th><th>Customer</th><th>Status</th><th class="num">Overdue by</th></tr></thead>
            <tbody>
            @foreach ($report['overdue_cases'] as $c)
                <tr><td>#{{ $c['request_id'] }}</td><td>{{ $c['service_type'] }}</td><td>{{ $c['customer'] }}</td><td>{{ $c['status'] }}</td><td class="num">{{ $c['overdue'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
