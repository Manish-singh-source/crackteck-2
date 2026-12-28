{{-- Item rows shared by the invoice and vendor bill forms. $products, $rows (saved draft rows), $qtyStep, $withUnit --}}
@php($list = old('items', $rows ?: [['product_id' => '', 'description' => '', 'quantity' => 1, 'unit' => '', 'unit_price' => '', 'discount' => '', 'tax_rate' => '']]))
<div class="table-responsive"><table class="table table-sm align-middle" id="item-table">
    <thead><tr><th style="min-width: 190px">Product / Service</th><th style="min-width: 190px">Description *</th><th style="min-width: 80px">Qty *</th>@if ($withUnit)<th style="min-width: 80px">Unit</th>@endif<th style="min-width: 110px">Price (₹) *</th><th style="min-width: 100px">Discount (₹)</th><th style="min-width: 80px">GST %</th><th class="text-end" style="min-width: 90px">Tax</th><th class="text-end" style="min-width: 100px">Total</th><th></th></tr></thead>
    <tbody>
        @foreach (array_values($list) as $n => $i)
            <tr>
                <td><select class="form-select form-select-sm it-product" name="items[{{ $n }}][product_id]" aria-label="Product"><option value="">Other / service</option>@foreach ($products as $p)<option value="{{ $p->id }}" data-price="{{ $p->selling_price }}" data-tax="{{ $p->tax }}" data-serial="{{ (int) (($p->product_type ?? '') === 'serialized') }}" data-wh="{{ $p->warehouse_id ?? '' }}" @selected((string) ($i['product_id'] ?? '') === (string) $p->id)>{{ $p->product_name }} ({{ $p->stock_quantity }} in stock)</option>@endforeach</select></td>
                <td><input class="form-control form-control-sm it-desc" name="items[{{ $n }}][description]" maxlength="255" required value="{{ $i['description'] ?? '' }}" aria-label="Description">@if ($withUnit)
                    <div class="it-stock border rounded p-2 mt-1 d-none">
                        <select class="form-select form-select-sm it-wh" name="items[{{ $n }}][warehouse_id]" aria-label="Warehouse">@foreach ($warehouses as $wid => $wname)<option value="{{ $wid }}" @selected((string) ($i['warehouse_id'] ?? '') === (string) $wid)>{{ $wname }}</option>@endforeach</select>
                        <div class="it-serial d-none">
                            <textarea class="form-control form-control-sm mt-1 it-serials" name="items[{{ $n }}][serials]" rows="2" maxlength="20000" placeholder="Scan or type one serial number per line" aria-label="Serial numbers">{{ $i['serials'] ?? '' }}</textarea>
                            <select class="form-select form-select-sm mt-1 it-pick" aria-label="Choose an available serial number"><option value="">Choose from stock…</option></select>
                        </div>
                        <div class="small text-muted it-note"></div>
                    </div>@endif</td>
                <td><input type="number" class="form-control form-control-sm it-qty" name="items[{{ $n }}][quantity]" min="{{ $qtyStep }}" step="{{ $qtyStep }}" required value="{{ $i['quantity'] ?? 1 }}" aria-label="Quantity"></td>
                @if ($withUnit)<td><input class="form-control form-control-sm" name="items[{{ $n }}][unit]" maxlength="20" value="{{ $i['unit'] ?? '' }}" placeholder="pcs" aria-label="Unit"></td>@endif
                <td><input type="number" class="form-control form-control-sm it-price" name="items[{{ $n }}][unit_price]" min="0" step="0.01" required value="{{ $i['unit_price'] ?? '' }}" aria-label="Price"></td>
                <td><input type="number" class="form-control form-control-sm it-disc" name="items[{{ $n }}][discount]" min="0" step="0.01" value="{{ $i['discount'] ?? '' }}" aria-label="Discount"></td>
                <td><input type="number" class="form-control form-control-sm it-rate" name="items[{{ $n }}][tax_rate]" min="0" max="100" step="0.01" value="{{ $i['tax_rate'] ?? '' }}" aria-label="GST percent"></td>
                <td class="text-end it-tax">0.00</td><td class="text-end it-total">0.00</td>
                <td><button type="button" class="btn btn-sm btn-outline-danger it-remove" aria-label="Remove row">&times;</button></td>
            </tr>
        @endforeach
    </tbody>
</table></div>
<button type="button" class="btn btn-sm btn-outline-primary" id="item-add">+ Add Item</button>
<div class="row justify-content-end"><div class="col-md-5 col-lg-4"><table class="table table-sm mb-0">
    <tr><td>Subtotal</td><td class="text-end" id="sum-sub">0.00</td></tr><tr><td>Discount</td><td class="text-end" id="sum-disc">0.00</td></tr><tr><td>GST</td><td class="text-end" id="sum-tax">0.00</td></tr>
    <tr class="fw-bold"><td>Total Amount (₹)</td><td class="text-end" id="sum-total">0.00</td></tr><tr><td>{{ $paidLabel }}</td><td class="text-end" id="sum-paid">0.00</td></tr><tr class="fw-bold"><td>Balance (₹)</td><td class="text-end" id="sum-balance">0.00</td></tr>
</table></div></div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const body = document.querySelector('#item-table tbody'), form = body.closest('form'), paid = form.querySelector('[data-paid]');
        const n = el => parseFloat(el.value) || 0, r2 = v => Math.round((v + Number.EPSILON) * 100) / 100, show = (id, v) => document.getElementById(id).textContent = v.toFixed(2);
        function sums() {
            let sub = 0, disc = 0, tax = 0;
            body.querySelectorAll('tr').forEach(tr => {
                const gross = r2(n(tr.querySelector('.it-qty')) * n(tr.querySelector('.it-price'))), d = r2(n(tr.querySelector('.it-disc'))), t = r2((gross - d) * n(tr.querySelector('.it-rate')) / 100);
                tr.querySelector('.it-tax').textContent = t.toFixed(2); tr.querySelector('.it-total').textContent = r2(gross - d + t).toFixed(2);
                sub += gross; disc += d; tax += t;
            });
            const total = r2(sub - disc + tax), p = paid ? n(paid) : 0;
            show('sum-sub', sub); show('sum-disc', disc); show('sum-tax', tax); show('sum-total', total); show('sum-paid', p); show('sum-balance', r2(total - p));
        }
        document.getElementById('item-add').addEventListener('click', () => {
            const row = body.rows[0].cloneNode(true), next = 1 + Math.max(...[...body.querySelectorAll('.it-qty')].map(e => +e.name.match(/\d+/)[0]));
            row.querySelectorAll('[name]').forEach(e => { e.name = e.name.replace(/\d+/, next); e.value = e.classList.contains('it-qty') ? 1 : ''; });
            body.appendChild(row); sums();
        });
        body.addEventListener('click', e => { if (e.target.closest('.it-remove') && body.rows.length > 1) { e.target.closest('tr').remove(); sums(); } });
        body.addEventListener('change', e => {
            if (! e.target.matches('.it-product')) return;
            const o = e.target.selectedOptions[0], tr = e.target.closest('tr');
            if (o.value) { tr.querySelector('.it-desc').value = o.text.replace(/ \(-?\d+ in stock\)$/, ''); tr.querySelector('.it-price').value = o.dataset.price || ''; tr.querySelector('.it-rate').value = o.dataset.tax || ''; }
            sums();
        });
        form.addEventListener('input', sums); sums();
        @if ($withUnit)
        // Serial number allocation: warehouse, free units and how many are still missing.
        const list = tr => tr.querySelector('.it-serials').value.split(/[\s,]+/).filter(Boolean);
        function count(tr) {
            const o = tr.querySelector('.it-product').selectedOptions[0], want = parseInt(tr.querySelector('.it-qty').value) || 0, free = tr.dataset.free;
            const got = new Set(list(tr)).size, note = tr.querySelector('.it-note');
            note.textContent = (free === undefined ? '' : free + ' available. ') + (o.dataset.serial === '1' ? got + ' of ' + want + ' serial numbers chosen.' : '');
            note.classList.toggle('text-danger', (o.dataset.serial === '1' && got !== want) || (free !== undefined && want > +free));
        }
        async function stock(tr, reset) {
            const o = tr.querySelector('.it-product').selectedOptions[0], wh = tr.querySelector('.it-wh'), pick = tr.querySelector('.it-pick');
            tr.querySelector('.it-stock').classList.toggle('d-none', !o.value); tr.querySelector('.it-serial').classList.toggle('d-none', o.dataset.serial !== '1');
            wh.disabled = !o.value; if (reset) { tr.querySelector('.it-serials').value = ''; }
            pick.length = 1; delete tr.dataset.free;
            if (!o.value) { return; }
            const reply = await fetch(@json(route('accounts.invoices.units')) + '?' + new URLSearchParams({ product_id: o.value, warehouse_id: wh.value }), { headers: { Accept: 'application/json' } });
            if (reply.ok) { const d = await reply.json(); tr.dataset.free = d.available; d.units.forEach(u => pick.add(new Option(u.label, u.srb))); }
            count(tr);
        }
        body.addEventListener('change', e => {
            const tr = e.target.closest('tr');
            if (e.target.matches('.it-product')) { const w = e.target.selectedOptions[0].dataset.wh, s = tr.querySelector('.it-wh'); if (w && [...s.options].some(x => x.value === w)) { s.value = w; } else { s.selectedIndex = 0; } stock(tr, true); }
            if (e.target.matches('.it-wh')) { stock(tr, true); }
            if (e.target.matches('.it-pick') && e.target.value) { const v = list(tr); if (!v.includes(e.target.value)) { v.push(e.target.value); } tr.querySelector('.it-serials').value = v.join('\n'); e.target.value = ''; count(tr); }
        });
        body.addEventListener('input', e => { if (e.target.matches('.it-serials, .it-qty')) { count(e.target.closest('tr')); } });
        document.getElementById('item-add').addEventListener('click', () => stock(body.rows[body.rows.length - 1], true));
        [...body.rows].forEach(tr => stock(tr, false));
        @endif
    });
</script>
