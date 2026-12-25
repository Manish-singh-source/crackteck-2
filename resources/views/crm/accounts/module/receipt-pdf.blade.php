@php($m = fn ($v) => \App\Http\Controllers\Accounts\AccountsController::money($v))
<!DOCTYPE html><html><head><meta charset="utf-8"><title>{{ $r['number'] }}</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}h2{margin:0 0 2px}table{width:100%;border-collapse:collapse}.grid td,.grid th,.table td,.table th{border:1px solid #ccc;padding:4px 5px;text-align:left}.grid th,.table th{background:#f0f0f0}.text-end{text-align:right!important}.fw-bold td{font-weight:bold;background:#f7f7f7}.muted,.text-muted{color:#666}.plain td{vertical-align:top;padding:2px 0}</style></head><body>
<h2>SRB Computers</h2><strong>PAYMENT RECEIPT</strong><hr>
<table class="grid">@foreach (['Receipt No.' => $r['number'], 'Date' => $r['date']->format('d M Y'), 'Received From' => $r['customer'], 'Phone' => $r['phone'], 'Against' => $r['invoice_number'], 'Payment Mode' => $r['mode_label'], 'Reference' => $r['reference'], 'Collected By' => $r['employee'], 'Branch' => $r['branch']] as $l => $v)@continue(! $v)<tr><th style="width:35%">{{ $l }}</th><td>{{ $v }}</td></tr>@endforeach
<tr class="fw-bold"><td>Amount Received</td><td>{{ $m($r['amount']) }}</td></tr></table>
<p class="muted">This is a computer generated receipt and does not require a signature.</p>
</body></html>
