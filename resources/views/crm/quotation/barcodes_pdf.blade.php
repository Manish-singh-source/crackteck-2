<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Device Barcodes - {{ $quotation->quote_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            margin: 0;
            padding: 16px;
            color: #1f2937;
            font-size: 11px;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #2c3e50;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .muted {
            color: #6c757d;
            font-size: 10px;
        }
        .labels-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 8px;
        }
        .label-cell {
            width: 33.33%;
            border: 1px solid #333333;
            border-radius: 4px;
            padding: 10px 8px;
            text-align: center;
            vertical-align: top;
            background-color: #ffffff;
        }
        .empty-cell {
            width: 33.33%;
            border: none;
        }
        .product-name {
            font-size: 11px;
            font-weight: bold;
            margin: 4px 0 2px 0;
        }
        .barcode-code {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 11px;
            font-weight: bold;
            margin-top: 4px;
        }
    </style>
</head>
<body>
    @php
        $customer = $quotation->leadDetails?->customer;
        $logoPath = public_path('frontend-assets/images/logo/header-logo.png');
        $logoDataUri = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;
        $barcodeProducts = $quotation->products->filter(fn ($p) => ! empty($p->barcode_value))->values();
    @endphp

    <table class="header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td>
                @if ($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="SRB Computers" style="height: 30px; width: auto; margin-bottom: 2px;">
                @else
                    <div style="font-size: 16px; font-weight: bold;">SRB Computers</div>
                @endif
                <div class="muted">Device Barcode Labels</div>
            </td>
            <td style="text-align: right;">
                <div style="font-size: 14px; font-weight: bold; color: #0d6efd;">{{ $quotation->quote_number }}</div>
                <div class="muted">
                    Client: {{ trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: 'N/A' }}
                    &nbsp;|&nbsp; Total Labels: {{ $barcodeProducts->count() }}
                </div>
            </td>
        </tr>
    </table>

    @if ($barcodeProducts->isEmpty())
        <p style="text-align: center; color: #6c757d;">No generated barcodes found for this quotation.</p>
    @else
        <table class="labels-table">
            @foreach ($barcodeProducts->chunk(3) as $row)
                <tr>
                    @foreach ($row as $product)
                        @php
                            $imgPath = $product->barcode_image_url ? public_path($product->barcode_image_url) : null;
                            $imgDataUri = ($imgPath && file_exists($imgPath))
                                ? 'data:image/png;base64,' . base64_encode(file_get_contents($imgPath))
                                : null;
                        @endphp
                        <td class="label-cell">
                            <div class="muted">{{ $quotation->quote_number }} • {{ $product->device_type ?? ($product->type ?? 'Device') }}</div>
                            <div class="product-name">{{ $product->name }}</div>
                            <div class="muted" style="margin-bottom: 6px;">
                                {{ trim(($product->brand ?? '') . ' ' . ($product->model_no ?? '')) }}
                                @if ($product->serial_number)
                                    <br>SN: {{ $product->serial_number }}
                                @endif
                            </div>
                            @if ($imgDataUri)
                                <img src="{{ $imgDataUri }}" alt="{{ $product->barcode_value }}" style="max-width: 100%; height: 48px;">
                            @endif
                            <div class="barcode-code">{{ $product->barcode_value }}</div>
                        </td>
                    @endforeach
                    @for ($pad = $row->count(); $pad < 3; $pad++)
                        <td class="empty-cell"></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
