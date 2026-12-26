<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }} {{ $number }}</title>
<style>
    body{font-family:Arial,sans-serif;font-size:13px;color:#111;margin:32px}h1{font-size:20px;margin:0}
    .top{display:flex;justify-content:space-between;border-bottom:2px solid #111;padding-bottom:10px;margin-bottom:14px}.top img{height:44px}
    .facts{display:grid;grid-template-columns:repeat(3,1fr);gap:8px 20px;margin-bottom:16px}.facts small{color:#666;display:block}
    table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:6px;text-align:left;vertical-align:top;overflow-wrap:anywhere}th{background:#f1f3f5}
    .totals{margin:12px 0 0 auto;width:280px}.sign{display:flex;justify-content:space-between;margin-top:70px}.sign div{border-top:1px solid #111;padding-top:4px;width:200px;text-align:center}
    @media print{.no-print{display:none}body{margin:0}}
</style></head><body>
    <button class="no-print" onclick="print()" style="margin-bottom:16px">Print</button>
    <div class="top"><img src="{{ asset('assets/images/logo-dark.png') }}" alt="SRB Computers"><div style="text-align:right"><h1>{{ $title }}</h1><strong>{{ $number }}</strong></div></div>
    <div class="facts">@foreach ($facts as $k => $v)@continue($v === null || $v === '')<div><small>{{ $k }}</small>{{ $v }}</div>@endforeach</div>
    <table><thead><tr>@foreach ($heads as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>@foreach ($rows as $r)<tr>@foreach ($r as $c)<td>{{ $c }}</td>@endforeach</tr>@endforeach</tbody></table>
    @if (! empty($totals))<table class="totals">@foreach ($totals as $k => $v)<tr><th>{{ $k }}</th><td style="text-align:right">{{ $v }}</td></tr>@endforeach</table>@endif
    <div class="sign">@foreach ($sign ?? ['Prepared by', 'Authorised by'] as $s)<div>{{ $s }}</div>@endforeach</div>
</body></html>
