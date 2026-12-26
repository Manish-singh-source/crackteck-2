<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Barcode labels</title>
<style>
    body { font-family: Arial, sans-serif; margin: 10px; }
    .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .label { border: 1px dashed #999; padding: 6px; text-align: center; page-break-inside: avoid; }
    .label .name { font-size: 11px; margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .label .code { font-size: 12px; font-family: monospace; margin-top: 2px; }
    .codes { display: flex; justify-content: center; align-items: center; gap: 8px; }
    @media print { .no-print { display: none; } }
</style></head>
<body>
<div class="no-print" style="margin-bottom:10px"><button onclick="window.print()">Print</button> {{ $labels->count() }} label(s){{ $total > $labels->count() ? ' of '.$total.'. Narrow the search to print the others.' : '' }}</div>
<div class="grid">
@forelse ($labels as $l)
    <div class="label"><div class="name">{{ $l['name'] }}</div><div class="codes">{!! $l['svg'] !!}{!! $l['qr'] !!}</div><div class="code">{{ $l['code'] }}</div>@if ($l['maker'] && $l['maker'] !== $l['code'])<div class="name">Mfr. {{ $l['maker'] }}</div>@endif</div>
@empty
    <p>No units match the filter.</p>
@endforelse
</div>
</body></html>
