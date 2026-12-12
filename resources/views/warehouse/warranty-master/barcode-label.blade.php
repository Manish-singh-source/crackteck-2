<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barcode Label - {{ $warranty->serial_number }}</title>
    <style>
        @page { margin: 8mm; }
        body { font-family: Arial, sans-serif; margin: 0; color: #111; }
        .toolbar { margin: 12px; text-align: center; }
        .toolbar button { padding: 8px 14px; cursor: pointer; }
        .label { width: 70mm; margin: 0 auto; border: 1px dashed #aaa; text-align: center; padding: 4mm; box-sizing: border-box; }
        .product { font-size: 11px; font-weight: 700; margin: 0 0 1mm; }
        .meta { font-size: 9px; margin: 1mm 0; }
        .serial { font-size: 11px; font-weight: 700; letter-spacing: .5px; margin: 1mm 0; }
        img { max-width: 100%; height: 16mm; object-fit: contain; }
        @media print { .toolbar { display: none; } .label { border-color: transparent; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print Label</button></div>
    <section class="label">
        <p class="product">{{ $warranty->product->product_name ?? '' }}</p>
        <p class="meta">SKU: {{ $warranty->product->sku ?? '-' }}</p>
        <img src="data:image/png;base64,{{ $barcode }}" alt="Barcode for {{ $warranty->serial_number }}">
        <p class="serial">{{ $warranty->serial_number }}</p>
        <p class="meta">Warranty {{ $warranty->warranty_number }} &middot; Valid until {{ $warranty->end_date->format('d M Y') }}</p>
    </section>
</body>
</html>
