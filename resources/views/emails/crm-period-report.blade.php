<div style="font-family: Arial, sans-serif; color: #10243d; max-width: 600px;">
    <h2 style="margin-bottom: 4px;">{{ $report['title'] }}</h2>
    <p style="color: #68798f; margin-top: 0;">{{ $report['from'] }} to {{ $report['to'] }}</p>

    <table cellpadding="6" style="border-collapse: collapse; width: 100%;">
        <tr style="background: #f4f7fb;"><th align="left">Metric</th><th align="right">This period</th><th align="right">{{ $report['compare_label'] }}</th></tr>
        @foreach ($report['activity'] as $r)
            <tr style="border-bottom: 1px solid #ecf0f4;">
                <td>{{ $r['label'] }}</td>
                <td align="right"><strong>{{ number_format($r['current'], is_float($r['current']) ? 2 : 0) }}</strong></td>
                <td align="right">{{ number_format($r['previous'], is_float($r['previous']) ? 2 : 0) }}</td>
            </tr>
        @endforeach
    </table>

    <h3 style="margin-top: 20px;">Open work right now</h3>
    <ul>
        @foreach ($report['snapshot'] as $r)
            <li>{{ $r['label'] }}: <strong>{{ number_format($r['value']) }}</strong></li>
        @endforeach
    </ul>

    <p>The full report is attached as a PDF.@if ($url) You can also <a href="{{ $url }}">view it in the CRM</a>.@endif</p>
</div>
