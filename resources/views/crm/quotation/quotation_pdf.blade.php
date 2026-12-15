<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Quotation {{ $quotation->quote_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: #2c3e50;
            font-size: 12px;
            line-height: 1.45;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #2c3e50;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .company-name {
            font-size: 20px;
            font-weight: bold;
            color: #1f2937;
        }
        .doc-title {
            font-size: 22px;
            font-weight: bold;
            color: #0d6efd;
            text-align: right;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 18px;
        }
        .meta-table td {
            vertical-align: top;
            padding: 4px 0;
        }
        .box {
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 10px 12px;
            margin-bottom: 16px;
            background-color: #f8f9fa;
        }
        .box-title {
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            color: #495057;
            margin: 0 0 6px 0;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .items-table th {
            background-color: #2c3e50;
            color: #ffffff;
            padding: 8px 6px;
            text-align: left;
            font-size: 11px;
        }
        .items-table td {
            padding: 8px 6px;
            border-bottom: 1px solid #dee2e6;
            vertical-align: top;
            font-size: 11px;
        }
        .text-right {
            text-align: right;
        }
        .totals-table {
            width: 280px;
            margin-left: auto;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .totals-table td {
            padding: 5px 8px;
            border-bottom: 1px solid #eee;
        }
        .totals-table .grand-total td {
            border-top: 2px solid #2c3e50;
            border-bottom: 2px solid #2c3e50;
            font-weight: bold;
            font-size: 13px;
            color: #198754;
            padding: 8px;
        }
        .muted {
            color: #6c757d;
            font-size: 10px;
        }
        .danger {
            color: #dc3545;
            font-size: 10px;
        }
        .footer {
            margin-top: 28px;
            border-top: 1px solid #dee2e6;
            padding-top: 10px;
            text-align: center;
            color: #6c757d;
            font-size: 10px;
        }
    </style>
</head>
<body>
    @php
        $customer = $quotation->leadDetails?->customer;
        $address  = $quotation->leadDetails?->customerAddress;
        $amc      = $quotation->amcDetail->first();
        $logoPath = public_path('frontend-assets/images/logo/header-logo.png');
        $logoDataUri = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;
    @endphp

    <table class="header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td>
                @if ($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="SRB Computers" style="height: 36px; width: auto; margin-bottom: 4px;">
                @else
                    <div class="company-name">SRB Computers</div>
                @endif
                <div class="muted">IT Hardware, AMC &amp; Service Solutions</div>
            </td>
            <td class="text-right">
                <div class="doc-title">QUOTATION</div>
                <div><strong>#{{ $quotation->quote_number }}</strong></div>
            </td>
        </tr>
    </table>

    <table class="meta-table" cellpadding="0" cellspacing="0">
        <tr>
            <td width="55%">
                <div class="box" style="margin-right: 10px; margin-bottom: 0;">
                    <div class="box-title">Customer / Service Location</div>
                    @if ($customer)
                        <div><strong>{{ trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) }}</strong></div>
                        @if ($customer->phone)<div>Phone: {{ $customer->phone }}</div>@endif
                        @if ($customer->email)<div>Email: {{ $customer->email }}</div>@endif
                    @else
                        <div>N/A</div>
                    @endif
                    @if ($address)
                        <div class="muted" style="margin-top: 4px;">
                            {{ trim(($address->address1 ?? '') . ' ' . ($address->address2 ?? '')) }}<br>
                            {{ trim(($address->city ?? '') . ', ' . ($address->state ?? '') . ' - ' . ($address->pincode ?? '')) }}
                        </div>
                    @endif
                </div>
            </td>
            <td width="45%">
                <div class="box" style="margin-bottom: 0;">
                    <div class="box-title">Quotation Info</div>
                    <div><strong>Quote No:</strong> {{ $quotation->quote_number }}</div>
                    <div><strong>Lead No:</strong> {{ $quotation->leadDetails?->lead_number ?? ('#' . $quotation->lead_id) }}</div>
                    <div><strong>Quote Date:</strong> {{ $quotation->quote_date ? \Carbon\Carbon::parse($quotation->quote_date)->format('d M Y') : 'N/A' }}</div>
                    <div><strong>Valid Until:</strong> {{ $quotation->expiry_date ? \Carbon\Carbon::parse($quotation->expiry_date)->format('d M Y') : 'N/A' }}</div>
                    <div><strong>Status:</strong> {{ ucfirst($quotation->status ?? 'draft') }}</div>
                </div>
            </td>
        </tr>
    </table>

    @if ($amc)
        <div class="box">
            <div class="box-title">AMC Plan Details</div>
            <table width="100%" cellpadding="2" cellspacing="0">
                <tr>
                    <td><strong>Plan:</strong> {{ $amc->amcPlan->plan_name ?? 'N/A' }}</td>
                    <td><strong>Duration:</strong> {{ $amc->plan_duration }} Month(s)</td>
                    <td><strong>Priority:</strong> {{ $amc->priority_level ?? 'N/A' }}</td>
                </tr>
                <tr>
                    <td><strong>Start Date:</strong> {{ $amc->plan_start_date ? \Carbon\Carbon::parse($amc->plan_start_date)->format('d M Y') : 'N/A' }}</td>
                    <td><strong>End Date:</strong> {{ $amc->plan_end_date ? \Carbon\Carbon::parse($amc->plan_end_date)->format('d M Y') : 'N/A' }}</td>
                    <td><strong>Plan Cost:</strong> ₹{{ number_format($amc->total_amount ?? 0, 2) }}</td>
                </tr>
            </table>
        </div>
    @endif

    <table class="items-table">
        <thead>
            <tr>
                <th width="4%">#</th>
                <th width="28%">Device / Product</th>
                <th width="10%">Type</th>
                <th width="14%">Serial No.</th>
                <th width="12%">Warranty</th>
                <th width="6%" class="text-right">Qty</th>
                <th width="10%" class="text-right">Unit Price</th>
                <th width="7%" class="text-right">Tax</th>
                <th width="9%" class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($quotation->products as $index => $product)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                        <strong>{{ $product->name ?? 'Item' }}</strong>
                        @if ($product->brand || $product->model_no)
                            <div class="muted">{{ trim(($product->brand ?? '') . ' ' . ($product->model_no ?? '')) }}</div>
                        @endif
                        @if ($product->existing_issues)
                            <div class="danger">Issues: {{ $product->existing_issues }}</div>
                        @endif
                    </td>
                    <td>{{ $product->type ?? ($product->device_type ?? '—') }}</td>
                    <td>{{ $product->serial_number ?: '—' }}</td>
                    <td>{{ ucwords(str_replace('_', ' ', $product->warranty_status ?? 'unknown')) }}</td>
                    <td class="text-right">{{ $product->quantity ?? 1 }}</td>
                    <td class="text-right">₹{{ number_format($product->unit_price ?? 0, 2) }}</td>
                    <td class="text-right">{{ number_format($product->tax_rate ?? 0, 1) }}%</td>
                    <td class="text-right"><strong>₹{{ number_format($product->line_total ?? 0, 2) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="text-align:center;padding:16px;">No items in this quotation.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals-table">
        <tr>
            <td><strong>Subtotal:</strong></td>
            <td class="text-right">₹{{ number_format($quotation->subtotal ?? 0, 2) }}</td>
        </tr>
        <tr>
            <td><strong>Total Discount:</strong></td>
            <td class="text-right">- ₹{{ number_format($quotation->discount_amount ?? 0, 2) }}</td>
        </tr>
        <tr>
            <td><strong>Total Tax:</strong></td>
            <td class="text-right">₹{{ number_format($quotation->tax_amount ?? 0, 2) }}</td>
        </tr>
        <tr class="grand-total">
            <td>Grand Total:</td>
            <td class="text-right">₹{{ number_format($quotation->total_amount ?? 0, 2) }}</td>
        </tr>
    </table>

    @if ($quotation->notes || $quotation->terms_conditions)
        <div class="box">
            @if ($quotation->notes)
                <div><strong>Notes:</strong> {{ $quotation->notes }}</div>
            @endif
            @if ($quotation->terms_conditions)
                <div style="margin-top:4px;"><strong>Terms &amp; Conditions:</strong> {{ $quotation->terms_conditions }}</div>
            @endif
        </div>
    @endif

    <div class="footer">
        This is a computer-generated quotation from SRB Computers.
    </div>
</body>
</html>
