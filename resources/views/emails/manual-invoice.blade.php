<!doctype html>
<html>
<body style="font-family:Arial,sans-serif;color:#222;line-height:1.6;">
    <p>Hello {{ $invoice->customer->first_name ?? 'Customer' }},</p>
    <p>Please find your invoice <strong>{{ $invoice->invoice_number }}</strong> attached to this email.</p>
    <p>Total amount: <strong>{{ $invoice->currency }} {{ number_format($invoice->total_amount, 2) }}</strong></p>
    <p>Regards,<br>SRB Computers Team</p>
</body>
</html>
