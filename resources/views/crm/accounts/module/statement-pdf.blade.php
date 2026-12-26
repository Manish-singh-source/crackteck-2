@php($m = fn ($v) => \App\Http\Controllers\Accounts\AccountsController::money($v))
@php($balance = $opening)
<!DOCTYPE html><html><head><meta charset="utf-8"><title>Statement</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}h2{margin:0 0 2px}table{width:100%;border-collapse:collapse}.grid td,.grid th,.table td,.table th{border:1px solid #ccc;padding:4px 5px;text-align:left}.grid th,.table th{background:#f0f0f0}.text-end{text-align:right!important}.fw-bold td{font-weight:bold;background:#f7f7f7}.muted,.text-muted{color:#666}.plain td{vertical-align:top;padding:2px 0}</style></head><body>
<h2>SRB Computers</h2><strong>{{ $type === 'customer' ? 'CUSTOMER' : 'VENDOR' }} STATEMENT: {{ $name }}</strong>
<p class="muted">Period: {{ $f['from'] ? \Illuminate\Support\Carbon::parse($f['from'])->format('d M Y') : 'Beginning' }} to {{ \Illuminate\Support\Carbon::parse($f['to'] ?? today())->format('d M Y') }}</p>
<table class="grid"><tr><th>Date</th><th>Details</th><th class="text-end">Billed</th><th class="text-end">Paid</th><th class="text-end">Balance</th></tr>
@if ($opening != 0)<tr><td></td><td>Opening balance</td><td></td><td></td><td class="text-end">{{ $m($opening) }}</td></tr>@endif
@forelse ($moves as $x)@php($balance = round($balance + $x['debit'] - $x['credit'], 2))<tr><td>{{ $x['date']->format('d M Y') }}</td><td>{{ $x['text'] }}</td><td class="text-end">{{ $x['debit'] ? $m($x['debit']) : '' }}</td><td class="text-end">{{ $x['credit'] ? $m($x['credit']) : '' }}</td><td class="text-end">{{ $m($balance) }}</td></tr>@empty<tr><td colspan="5">No records found</td></tr>@endforelse
<tr class="fw-bold"><td></td><td>Closing balance</td><td class="text-end">{{ $m($moves->sum('debit')) }}</td><td class="text-end">{{ $m($moves->sum('credit')) }}</td><td class="text-end">{{ $m($balance) }}</td></tr></table>
</body></html>
