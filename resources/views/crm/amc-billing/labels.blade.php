<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>AMC labels {{ $amc->request_id }}</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 16px; }
        .grid { display: flex; flex-wrap: wrap; gap: 8px; }
        .label { width: 62mm; border: 1px dashed #999; padding: 6px 8px; box-sizing: border-box; font-size: 10px; page-break-inside: avoid; }
        .label .t { font-weight: bold; font-size: 11px; }
        .code { font-family: monospace; font-size: 11px; letter-spacing: 1px; text-align: center; }
        .btn { padding: 6px 14px; border: 1px solid #222; background: #fff; cursor: pointer; text-decoration: none; color: #222; }
        @media print { .no-print { display: none; } .label { border-color: #ddd; } }
    </style>
</head>
<body>
<div class="no-print" style="display:flex;justify-content:space-between;margin-bottom:12px">
    <a class="btn" href="{{ url()->previous() }}">Back</a>
    <span>{{ $labels->count() }} label(s) · {{ $amc->request_id }}</span>
    <button class="btn" onclick="window.print()">Print</button>
</div>
@if ($labels->isEmpty())
    <p>No device on this AMC has a barcode yet. Use "Generate device barcodes" on the AMC page first.</p>
@endif
<div class="grid">
    @foreach ($labels as $l)
        <div class="label">
            <div class="t">AMC {{ $amc->request_id }}</div>
            <div>{{ \Illuminate\Support\Str::limit($l['device']->name, 34) }} {{ $l['device']->model_no }}</div>
            <div>{{ trim(($amc->customer->first_name ?? '').' '.($amc->customer->last_name ?? '')) }} · valid to {{ $amc->contractEnd()?->format('d M Y') ?? '—' }}</div>
            <div style="text-align:center;margin-top:4px">{!! $l['svg'] !!}</div>
            <div class="code">{{ $l['device']->barcode }}</div>
        </div>
    @endforeach
</div>
</body>
</html>
