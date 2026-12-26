<!DOCTYPE html><html><head><meta charset="utf-8"><title>{{ $title }}</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}h2{margin:0 0 2px}table{width:100%;border-collapse:collapse}.grid td,.grid th,.table td,.table th{border:1px solid #ccc;padding:4px 5px;text-align:left}.grid th,.table th{background:#f0f0f0}.text-end{text-align:right!important}.fw-bold td{font-weight:bold;background:#f7f7f7}.muted,.text-muted{color:#666}.plain td{vertical-align:top;padding:2px 0} body{font-size:8.5px}</style></head><body>
<h2>SRB Computers</h2><strong>{{ $title }}</strong>
<p class="muted">@foreach ($selected as $l => $v){{ $l }}: {{ $v }}{{ $loop->last ? '' : ' | ' }}@endforeach</p>
<p>@foreach ($boxes as [$label, $value, $count]){{ $label }}: <strong>{{ $count ? $value : \App\Http\Controllers\Accounts\AccountsController::money($value) }}</strong>{{ $loop->last ? '' : ' | ' }}@endforeach</p>
@include('crm.accounts.module._report-table')
</body></html>
