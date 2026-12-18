<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Barcodes - {{ $product->product_name }}</title>
    <style id="dynamicPageStyle">
        @page { size: 50mm 25mm; margin: 0.5mm; }
    </style>
    <style>
        :root {
            --label-columns: 1;
            --label-track-min: 0px;
            --label-width: 50mm;
            --label-height: 25mm;
            --barcode-width: 40mm;
            --barcode-height: 7.5mm;
            --price-font-size: 9px;
            --serial-font-size: 9.5px;
            --title-font-size: 8.5px;
        }
        body { font-family: Arial, sans-serif; margin: 0; color: #000; background: #fff; }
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
            gap: 10px;
            flex-wrap: wrap;
        }
        .toolbar button { padding: 7px 14px; cursor: pointer; font-weight: 600; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
        .toolbar .print-btn { background: #0d6efd; color: #fff; border-color: #0d6efd; }
        .toolbar .control { font-size: 12px; display: inline-flex; align-items: center; gap: 5px; }
        .toolbar select, .toolbar input[type="number"] { padding: 4px 6px; border: 1px solid #ccc; border-radius: 4px; font-size: 12px; }
        .toolbar input[type="number"] { width: 54px; }
        .toolbar input[type="range"] { width: 75px; cursor: pointer; }
        .labels {
            width: 100%;
            padding: 8px 16px 24px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            box-sizing: border-box;
        }
        .labels.grid-mode {
            display: grid;
            grid-template-columns: repeat(var(--label-columns), minmax(var(--label-track-min), 1fr));
            gap: 5mm;
            padding: 0 4mm 8mm;
        }
        .label {
            width: var(--label-width);
            height: var(--label-height);
            min-width: 0;
            border: 1px dashed #aaa;
            text-align: center;
            padding: 1mm 2mm;
            box-sizing: border-box;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }
        .labels.grid-mode .label {
            width: 100%;
            height: auto;
            min-height: var(--label-height);
            padding: 3mm;
        }
        .product {
            font-size: var(--title-font-size);
            line-height: 1.15;
            font-weight: 500;
            margin: 0 0 0.5mm;
            max-width: 100%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .label img {
            display: block;
            margin: 0.3mm auto;
            width: var(--barcode-width);
            max-width: 100%;
            height: var(--barcode-height);
            object-fit: fill;
            image-rendering: pixelated;
            flex-shrink: 0;
        }
        .serial {
            font-size: var(--serial-font-size);
            line-height: 1.15;
            font-weight: 500;
            letter-spacing: 0.3px;
            margin: 0.4mm 0 0.2mm;
            max-width: 100%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .price {
            font-size: var(--price-font-size);
            line-height: 1.15;
            font-weight: 600;
            margin: 0.2mm 0 0;
        }
        @media print {
            .toolbar { display: none; }
            .labels {
                display: block;
                width: 100%;
                padding: 0;
                margin: 0;
            }
            .labels .label {
                display: block;
                width: 100%;
                height: auto;
                max-height: calc(var(--label-height) - 1.5mm);
                border: 0;
                margin: 0;
                padding: 0.5mm 1mm;
                overflow: hidden;
                text-align: center;
                break-inside: avoid;
                page-break-inside: avoid;
                break-after: page;
                page-break-after: always;
            }
            .labels .label:last-child {
                break-after: auto;
                page-break-after: auto;
            }
            .labels.grid-mode {
                display: grid;
                width: 100%;
                max-width: 100%;
                padding: 0;
                gap: 4mm;
            }
            .labels.grid-mode .label {
                display: flex;
                height: auto;
                max-height: none;
                min-height: var(--label-height);
                padding: 3mm;
                break-after: auto;
                page-break-after: auto;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="print-btn" onclick="window.print()">Print {{ $serials->count() }} Barcode Label(s)</button>
        <label class="control">
            Printer / Size:
            <select id="sizePreset">
                <option value="thermal_50_25" selected>Thermal 50 × 25 mm</option>
                <option value="thermal_50_30">Thermal 50 × 30 mm</option>
                <option value="thermal_40_30">Thermal 40 × 30 mm</option>
                <option value="thermal_58_40">Thermal 58 × 40 mm</option>
                <option value="a4_auto">A4 Sheet (Auto Grid)</option>
                <option value="custom">Custom</option>
            </select>
        </label>
        <label class="control">
            Label W (mm):
            <input type="number" id="labelWidth" value="50" min="20" max="210" step="1">
        </label>
        <label class="control">
            Label H (mm):
            <input type="number" id="labelHeight" value="25" min="15" max="150" step="1">
        </label>
        <label class="control">
            Barcode W (mm):
            <input type="range" id="barcodeWidthRange" value="40" min="15" max="160" step="1">
            <input type="number" id="barcodeWidth" value="40" min="15" max="160" step="1">
        </label>
        <label class="control">
            Barcode H (mm):
            <input type="range" id="barcodeHeightRange" value="7.5" min="5" max="50" step="0.5">
            <input type="number" id="barcodeHeight" value="7.5" min="5" max="50" step="0.5">
        </label>
        <label class="control">
            Price Font (px):
            <input type="number" id="priceFontSize" value="9" min="7" max="26" step="1">
        </label>
        <label class="control" id="columnsWrap" style="display: none;">
            Columns:
            <select id="labelColumns">
                <option value="auto" selected>Auto</option>
                <option value="1">1</option>
                <option value="2">2</option>
                <option value="3">3</option>
                <option value="4">4</option>
            </select>
        </label>
        <button type="button" id="resetBarcodeSize">Reset</button>
    </div>
    <main class="labels" id="labelsContainer">
        @foreach ($serials as $serial)
            @php
                $price = $serial->final_price ?? $serial->selling_price ?? $product->final_price ?? $product->selling_price;
                $formattedPrice = is_numeric($price)
                    ? (fmod((float) $price, 1.0) == 0.0 ? number_format((float) $price, 0, '.', '') : number_format((float) $price, 2, '.', ''))
                    : null;
                $barcodeSrc = ($serial->barcode_url && file_exists(public_path($serial->barcode_url)))
                    ? asset($serial->barcode_url)
                    : 'data:image/png;base64,' . \Milon\Barcode\Facades\DNS1DFacade::getBarcodePNG($serial->final_serial, 'C128', 2, 50);
            @endphp
            <section class="label">
                <p class="product">{{ $product->product_name }}</p>
                <img src="{{ $barcodeSrc }}" alt="Barcode for {{ $serial->final_serial }}">
                <p class="serial">{{ $serial->final_serial }}</p>
                @if ($formattedPrice !== null)
                    <p class="price">SRB PRICE: ₹{{ $formattedPrice }}/-</p>
                @endif
            </section>
        @endforeach
    </main>
    <script>
        const STORAGE_KEY = 'warehouse_barcode_print_settings_v6';
        const PRESETS = {
            thermal_50_25: { mode: 'thermal', labelWidth: 50, labelHeight: 25, width: 40, height: 7.5, priceFont: 9, serialFont: 9.5, titleFont: 8.5, columns: '1' },
            thermal_50_30: { mode: 'thermal', labelWidth: 50, labelHeight: 30, width: 42, height: 9.5, priceFont: 10.5, serialFont: 11, titleFont: 9.5, columns: '1' },
            thermal_40_30: { mode: 'thermal', labelWidth: 40, labelHeight: 30, width: 34, height: 9, priceFont: 9.5, serialFont: 9.5, titleFont: 8.5, columns: '1' },
            thermal_58_40: { mode: 'thermal', labelWidth: 58, labelHeight: 40, width: 50, height: 14, priceFont: 12, serialFont: 12, titleFont: 11, columns: '1' },
            a4_auto:       { mode: 'grid', labelWidth: 55, labelHeight: 42, width: 48, height: 18, priceFont: 13, serialFont: 11, titleFont: 11, columns: 'auto' }
        };

        const root = document.documentElement;
        const dynamicPageStyle = document.getElementById('dynamicPageStyle');
        const labelsContainer = document.getElementById('labelsContainer');
        const columnsWrap = document.getElementById('columnsWrap');
        const presetSelect = document.getElementById('sizePreset');
        const labelWidthInput = document.getElementById('labelWidth');
        const labelHeightInput = document.getElementById('labelHeight');
        const columnsSelect = document.getElementById('labelColumns');
        const widthRange = document.getElementById('barcodeWidthRange');
        const widthInput = document.getElementById('barcodeWidth');
        const heightRange = document.getElementById('barcodeHeightRange');
        const heightInput = document.getElementById('barcodeHeight');
        const priceFontInput = document.getElementById('priceFontSize');
        const resetBtn = document.getElementById('resetBarcodeSize');

        function applySettings(settings, save = true) {
            const mode = settings.mode === 'grid' ? 'grid' : 'thermal';
            const labelWidth = Math.min(210, Math.max(20, Number(settings.labelWidth) || 50));
            const labelHeight = Math.min(150, Math.max(15, Number(settings.labelHeight) || 25));
            const width = Math.min(160, Math.max(15, Number(settings.width) || 40));
            const height = Math.min(50, Math.max(5, Number(settings.height) || 7.5));
            const priceFont = Math.min(26, Math.max(7, Number(settings.priceFont) || 9));
            const serialFont = Number(settings.serialFont) || 9.5;
            const titleFont = Number(settings.titleFont) || (mode === 'grid' ? 11 : 8.5);
            const rawCols = settings.columns ?? (mode === 'grid' ? 'auto' : '1');
            const isAutoCols = rawCols === 'auto';
            const cols = isAutoCols ? 'auto' : String(Math.min(4, Math.max(1, Number(rawCols) || 3)));

            labelsContainer.classList.toggle('grid-mode', mode === 'grid');
            columnsWrap.style.display = mode === 'grid' ? 'inline-flex' : 'none';

            if (mode === 'thermal') {
                dynamicPageStyle.textContent = `@page { size: ${labelWidth}mm ${labelHeight}mm; margin: 0.5mm; }`;
            } else {
                dynamicPageStyle.textContent = `@page { margin: 8mm; }`;
                root.style.setProperty('--label-columns', isAutoCols ? 'auto-fit' : cols);
                root.style.setProperty('--label-track-min', isAutoCols ? `min(100%, ${width + 10}mm)` : '0px');
            }

            root.style.setProperty('--label-width', `${labelWidth}mm`);
            root.style.setProperty('--label-height', `${labelHeight}mm`);
            root.style.setProperty('--barcode-width', `${width}mm`);
            root.style.setProperty('--barcode-height', `${height}mm`);
            root.style.setProperty('--price-font-size', `${priceFont}px`);
            root.style.setProperty('--serial-font-size', `${serialFont}px`);
            root.style.setProperty('--title-font-size', `${titleFont}px`);

            labelWidthInput.value = String(labelWidth);
            labelHeightInput.value = String(labelHeight);
            columnsSelect.value = cols;
            widthRange.value = String(width);
            widthInput.value = String(width);
            heightRange.value = String(height);
            heightInput.value = String(height);
            priceFontInput.value = String(priceFont);
            if (settings.preset) {
                presetSelect.value = settings.preset;
            }

            if (save) {
                localStorage.setItem(STORAGE_KEY, JSON.stringify({
                    preset: presetSelect.value,
                    mode,
                    labelWidth,
                    labelHeight,
                    columns: cols,
                    width,
                    height,
                    priceFont,
                    serialFont,
                    titleFont
                }));
            }
        }

        function currentSettings(preset = 'custom') {
            const isGrid = labelsContainer.classList.contains('grid-mode');
            return {
                preset,
                mode: isGrid ? 'grid' : 'thermal',
                labelWidth: labelWidthInput.value,
                labelHeight: labelHeightInput.value,
                columns: columnsSelect.value,
                width: widthInput.value,
                height: heightInput.value,
                priceFont: priceFontInput.value,
                serialFont: isGrid ? 11 : 9.5,
                titleFont: isGrid ? 11 : 8.5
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

        [labelWidthInput, labelHeightInput, columnsSelect, priceFontInput].forEach(el => {
            el.addEventListener('input', () => applySettings(currentSettings(presetSelect.value === 'a4_auto' ? 'a4_auto' : 'custom')));
            el.addEventListener('change', () => applySettings(currentSettings(presetSelect.value === 'a4_auto' ? 'a4_auto' : 'custom')));
        });

        resetBtn.addEventListener('click', () => {
            localStorage.removeItem(STORAGE_KEY);
            applySettings({ ...PRESETS.thermal_50_25, preset: 'thermal_50_25' }, false);
        });

        try {
            const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
            if (saved) {
                applySettings(saved, false);
            } else {
                applySettings({ ...PRESETS.thermal_50_25, preset: 'thermal_50_25' }, false);
            }
        } catch (e) {
            applySettings({ ...PRESETS.thermal_50_25, preset: 'thermal_50_25' }, false);
        }
    </script>
</body>
</html>
