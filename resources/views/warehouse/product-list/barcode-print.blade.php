<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Barcodes - {{ $product->product_name }}</title>
    <style>
        :root {
            --label-columns: auto-fit;
            --label-track-min: min(100%, 55mm);
            --label-min-height: 42mm;
            --barcode-width: 100%;
            --barcode-height: auto;
            --barcode-max-height: 22mm;
            --price-font-size: 13px;
        }
        @page { margin: 8mm; }
        body { font-family: Arial, sans-serif; margin: 0; color: #111; }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            background: #f8f9fa;
            border-bottom: 1px solid #ddd;
            padding: 10px 14px;
            margin-bottom: 12px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .toolbar button { padding: 7px 14px; cursor: pointer; font-weight: 600; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
        .toolbar .print-btn { background: #0d6efd; color: #fff; border-color: #0d6efd; }
        .toolbar .control { font-size: 12px; display: inline-flex; align-items: center; gap: 6px; }
        .toolbar select, .toolbar input[type="number"] { padding: 4px 6px; border: 1px solid #ccc; border-radius: 4px; font-size: 12px; }
        .toolbar input[type="number"] { width: 58px; }
        .toolbar input[type="range"] { width: 85px; cursor: pointer; }
        .labels {
            width: 100%;
            padding: 0 4mm 8mm;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(var(--label-columns), minmax(var(--label-track-min), 1fr));
            gap: 5mm;
            box-sizing: border-box;
        }
        .label {
            min-width: 0;
            min-height: var(--label-min-height);
            border: 1px dashed #aaa;
            text-align: center;
            padding: 3mm;
            box-sizing: border-box;
            break-inside: avoid;
            page-break-inside: avoid;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }
        .product { font-size: 11px; font-weight: 700; margin: 0 0 1.5mm; max-width: 100%; overflow-wrap: break-word; }
        .sku, .serial { font-size: 10px; margin: 1mm 0; max-width: 100%; overflow-wrap: break-word; }
        .price { font-size: var(--price-font-size); font-weight: 700; margin: 1.5mm 0; }
        .label img {
            display: block;
            margin: 1.5mm auto;
            width: var(--barcode-width);
            max-width: 100%;
            height: var(--barcode-height);
            max-height: var(--barcode-max-height);
            object-fit: contain;
        }
        @media print {
            .toolbar { display: none; }
            .labels { width: 100%; max-width: 100%; padding: 0; gap: 4mm; }
            .label { border-color: transparent; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="print-btn" onclick="window.print()">Print {{ $serials->count() }} Barcode Label(s)</button>
        <label class="control">
            Size Preset:
            <select id="sizePreset">
                <option value="auto" selected>Auto (Fit Page)</option>
                <option value="small">Small</option>
                <option value="medium">Medium</option>
                <option value="large">Large</option>
                <option value="xlarge">Extra Large</option>
                <option value="custom">Custom</option>
            </select>
        </label>
        <label class="control">
            Columns:
            <select id="labelColumns">
                <option value="auto" selected>Auto</option>
                <option value="1">1</option>
                <option value="2">2</option>
                <option value="3">3</option>
                <option value="4">4</option>
            </select>
        </label>
        <label class="control">
            Width (mm):
            <input type="range" id="barcodeWidthRange" value="50" min="15" max="160" step="1">
            <input type="number" id="barcodeWidth" value="50" min="15" max="160" step="1">
        </label>
        <label class="control">
            Height (mm):
            <input type="range" id="barcodeHeightRange" value="20" min="8" max="60" step="1">
            <input type="number" id="barcodeHeight" value="20" min="8" max="60" step="1">
        </label>
        <label class="control">
            Label Height (mm):
            <input type="number" id="labelHeight" value="42" min="25" max="120" step="1">
        </label>
        <label class="control">
            Price Font (px):
            <input type="number" id="priceFontSize" value="13" min="9" max="26" step="1">
        </label>
        <button type="button" id="resetBarcodeSize">Reset</button>
    </div>
    <main class="labels">
        @foreach ($serials as $serial)
            @php
                $price = $serial->final_price ?? $serial->selling_price ?? $product->final_price ?? $product->selling_price;
            @endphp
            <section class="label">
                <p class="product">{{ $product->product_name }}</p>
                <p class="sku">SKU: {{ $product->sku }}</p>
                @if (is_numeric($price))
                    <p class="price">Price: ₹{{ number_format((float) $price, 2) }}</p>
                @endif
                <img src="{{ asset($serial->barcode_url) }}" alt="Barcode for {{ $serial->final_serial }}">
                <p class="serial">{{ $serial->final_serial }}</p>
            </section>
        @endforeach
    </main>
    <script>
        const STORAGE_KEY = 'warehouse_barcode_print_settings_v3';
        const PRESETS = {
            auto:   { columns: 'auto', width: 'auto', height: 'auto', labelHeight: 42, priceFont: 13 },
            small:  { columns: 'auto', width: 32, height: 12, labelHeight: 34, priceFont: 11 },
            medium: { columns: 'auto', width: 48, height: 18, labelHeight: 42, priceFont: 13 },
            large:  { columns: 'auto', width: 72, height: 26, labelHeight: 54, priceFont: 15 },
            xlarge: { columns: 'auto', width: 120, height: 34, labelHeight: 64, priceFont: 18 }
        };

        const root = document.documentElement;
        const presetSelect = document.getElementById('sizePreset');
        const columnsSelect = document.getElementById('labelColumns');
        const widthRange = document.getElementById('barcodeWidthRange');
        const widthInput = document.getElementById('barcodeWidth');
        const heightRange = document.getElementById('barcodeHeightRange');
        const heightInput = document.getElementById('barcodeHeight');
        const labelHeightInput = document.getElementById('labelHeight');
        const priceFontInput = document.getElementById('priceFontSize');
        const resetBtn = document.getElementById('resetBarcodeSize');

        function applySettings(settings, save = true) {
            const isAutoPreset = settings.preset === 'auto';
            const rawCols = settings.columns ?? 'auto';
            const isAutoCols = rawCols === 'auto';
            const cols = isAutoCols ? 'auto' : String(Math.min(4, Math.max(1, Number(rawCols) || 3)));
            const isAutoBarcode = isAutoPreset || settings.width === 'auto' || settings.height === 'auto';
            const width = isAutoBarcode ? 50 : Math.min(160, Math.max(15, Number(settings.width) || 48));
            const height = isAutoBarcode ? 20 : Math.min(60, Math.max(8, Number(settings.height) || 18));
            const labelHeight = Math.min(120, Math.max(25, Number(settings.labelHeight) || 42));
            const priceFont = Math.min(26, Math.max(9, Number(settings.priceFont) || 13));

            root.style.setProperty('--label-columns', isAutoCols ? 'auto-fit' : cols);
            root.style.setProperty(
                '--label-track-min',
                isAutoCols
                    ? (isAutoBarcode ? 'min(100%, 55mm)' : `min(100%, ${width + 10}mm)`)
                    : '0px'
            );
            root.style.setProperty('--barcode-width', isAutoBarcode ? '100%' : `${width}mm`);
            root.style.setProperty('--barcode-height', isAutoBarcode ? 'auto' : `${height}mm`);
            root.style.setProperty('--barcode-max-height', isAutoBarcode ? '22mm' : 'none');
            root.style.setProperty('--label-min-height', `${labelHeight}mm`);
            root.style.setProperty('--price-font-size', `${priceFont}px`);

            columnsSelect.value = cols;
            widthRange.value = String(width);
            widthInput.value = String(width);
            heightRange.value = String(height);
            heightInput.value = String(height);
            labelHeightInput.value = String(labelHeight);
            priceFontInput.value = String(priceFont);
            if (settings.preset) {
                presetSelect.value = settings.preset;
            }

            if (save) {
                localStorage.setItem(STORAGE_KEY, JSON.stringify({
                    preset: presetSelect.value,
                    columns: cols,
                    width: isAutoBarcode ? 'auto' : width,
                    height: isAutoBarcode ? 'auto' : height,
                    labelHeight,
                    priceFont
                }));
            }
        }

        function currentSettings(preset = 'custom') {
            return {
                preset,
                columns: columnsSelect.value,
                width: preset === 'auto' ? 'auto' : widthInput.value,
                height: preset === 'auto' ? 'auto' : heightInput.value,
                labelHeight: labelHeightInput.value,
                priceFont: priceFontInput.value
            };
        }

        presetSelect.addEventListener('change', () => {
            const chosen = PRESETS[presetSelect.value];
            if (chosen) {
                applySettings({ ...chosen, preset: presetSelect.value });
            }
        });

        widthRange.addEventListener('input', () => {
            widthInput.value = widthRange.value;
            applySettings(currentSettings('custom'));
        });
        widthInput.addEventListener('input', () => {
            if (widthInput.value) {
                widthRange.value = widthInput.value;
                applySettings(currentSettings('custom'));
            }
        });

        heightRange.addEventListener('input', () => {
            heightInput.value = heightRange.value;
            applySettings(currentSettings('custom'));
        });
        heightInput.addEventListener('input', () => {
            if (heightInput.value) {
                heightRange.value = heightInput.value;
                applySettings(currentSettings('custom'));
            }
        });

        [columnsSelect, labelHeightInput, priceFontInput].forEach(el => {
            el.addEventListener('input', () => applySettings(currentSettings(presetSelect.value === 'auto' ? 'auto' : 'custom')));
            el.addEventListener('change', () => applySettings(currentSettings(presetSelect.value === 'auto' ? 'auto' : 'custom')));
        });

        resetBtn.addEventListener('click', () => {
            localStorage.removeItem(STORAGE_KEY);
            applySettings({ ...PRESETS.auto, preset: 'auto' }, false);
        });

        try {
            const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
            if (saved) {
                applySettings(saved, false);
            }
        } catch (e) {
            applySettings({ ...PRESETS.auto, preset: 'auto' }, false);
        }
    </script>
</body>
</html>
