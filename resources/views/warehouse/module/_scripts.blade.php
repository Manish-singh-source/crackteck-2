<script>
    document.querySelectorAll('select.searchable').forEach(el => { if (window.Choices) { el._choices = new Choices(el, { shouldSort: false, itemSelectText: '', searchResultLimit: 50 }); } });
    // One submission per click: a second click must not book the stock twice.
    document.querySelectorAll('form[method="POST"]').forEach(f => f.addEventListener('submit', e => { if (f.dataset.sent) { e.preventDefault(); return; } f.dataset.sent = 1; }));
</script>
<script>
    // Coming back with the browser's Back button: allow the form to be sent again.
    window.addEventListener('pageshow', () => document.querySelectorAll('form[method="POST"]').forEach(f => delete f.dataset.sent));
</script>
<script>
    // Serial number boxes: check what is typed, or choose free units.
    window.serialCheck = async function (codes, mode, product, warehouse, out) {
        if (!codes.trim()) { out.textContent = 'Enter a serial number first.'; return; }
        const body = new FormData(); Object.entries({ codes, mode, product_id: product, warehouse_id: warehouse, _token: @json(csrf_token()) }).forEach(([k, v]) => body.append(k, v ?? ''));
        const reply = await fetch(@json(route('serials.check')), { method: 'POST', body, headers: { Accept: 'application/json' } }), data = await reply.json();
        out.replaceChildren(...(reply.ok ? data.results : [{ ok: false, code: '', message: data.message }]).map(r => { const d = document.createElement('div'); d.className = r.ok ? 'text-success' : 'text-danger'; d.textContent = (r.ok ? '✓ ' : '✗ ') + r.code + ' ' + r.message + (r.ok && r.srb ? ' · ' + r.srb + (r.manufacturer ? ' / Mfr. ' + r.manufacturer : '') + (r.rack ? ' · ' + r.rack : '') : ''); return d; }));
        return reply.ok && data.results.every(r => r.ok);
    };
    document.querySelectorAll('.sn-box').forEach(box => {
        const form = box.closest('form'), text = box.querySelector('textarea'), pick = box.querySelector('.sn-pick'), of = (k, f) => box.dataset[k] || form.querySelector('[name=' + f + ']')?.value || '';
        const load = async () => {
            pick.length = 1; const p = of('product', 'product_id'), w = of('warehouse', 'warehouse_id'); if (!p || !w) { return; }
            const reply = await fetch(@json(route('serials.units')) + '?' + new URLSearchParams({ product_id: p, warehouse_id: w }), { headers: { Accept: 'application/json' } });
            if (reply.ok) { (await reply.json()).units.forEach(u => pick.add(new Option(u.label, u.srb))); }
        };
        box.querySelector('.sn-check').addEventListener('click', () => window.serialCheck(text.value, box.dataset.mode, of('product', 'product_id'), of('warehouse', 'warehouse_id'), box.querySelector('.sn-result')));
        if (pick) {
            load(); form.addEventListener('change', e => { if (['product_id', 'warehouse_id'].includes(e.target.name)) { load(); } });
            pick.addEventListener('change', () => { if (pick.value && !text.value.split(/[\s,]+/).includes(pick.value)) { text.value = (text.value.trim() + '\n' + pick.value).trim(); } pick.value = ''; });
        }
    });
</script>
