<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
    body{font-family:"DejaVu Sans",Arial,sans-serif;font-size:{{ $pdf ? '8px' : '12px' }};color:#111;margin:{{ $pdf ? '0' : '24px' }}}h1{font-size:16px;margin:0 0 4px}p{color:#555;margin:0 0 10px}
    table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:3px 4px;text-align:left;vertical-align:top;overflow-wrap:anywhere}th{background:#f1f3f5}thead{display:table-header-group}tr{page-break-inside:avoid}a{color:inherit;text-decoration:none}
    @media print{.no-print{display:none}body{margin:0}@page{size:landscape;margin:10mm}}
</style></head><body>
    @unless ($pdf)<button class="no-print" onclick="print()" style="margin-bottom:12px">Print</button>@endunless
    <h1>SRB Computers · {{ $title }}</h1><p>{{ now()->format('d M Y, h:i A') }} · {{ count($rows) }} record(s){{ $used ? ' · '.$used : '' }}</p>
    <table><thead><tr>@foreach (array_keys($columns) as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
    <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $cell)<td>{{ $cell($row) }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">Nothing to show.</td></tr>@endforelse</tbody></table>
</body></html>