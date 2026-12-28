@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">New Stock Transfer</h4>
        <p class="text-muted mb-0 fs-13">The transfer number is created automatically. Only available stock at the source can be sent; it is blocked for other use until the transfer is decided. Requested by {{ $me }}.</p></div>
    @include('crm.partials.flash')
    <form method="POST" action="{{ route('stock-transfers.store') }}" class="card"><div class="card-body">
        @csrf
        <div class="row g-3 mb-3">
            @foreach (['from' => 'From Warehouse / Branch / Engineer', 'to' => 'To Warehouse / Branch / Engineer'] as $name => $label)
                <div class="col-md-5"><label class="form-label" for="{{ $name }}">{{ $label }} *</label>
                    <select name="{{ $name }}" id="{{ $name }}" class="form-select" required><option value="">Select…</option>
                        @foreach ($places as $group => $list)<optgroup label="{{ $group }}">@foreach ($list as $v => $n)<option value="{{ $v }}" @selected(old($name) === $v)>{{ $n }}</option>@endforeach</optgroup>@endforeach
                    </select>@error($name)<div class="text-danger small">{{ $message }}</div>@enderror</div>
            @endforeach
            <div class="col-md-2"><label class="form-label" for="transfer_date">Transfer Date *</label><input type="date" name="transfer_date" id="transfer_date" class="form-control" required value="{{ old('transfer_date', now()->toDateString()) }}"></div>
        </div>
        <div class="mb-3"><label class="form-label" for="reason">Reason *</label><input name="reason" id="reason" class="form-control" maxlength="255" required value="{{ old('reason') }}">@error('reason')<div class="text-danger small">{{ $message }}</div>@enderror</div>
        <table class="table table-sm" id="lines">
            <thead><tr><th style="min-width:240px">Product</th><th style="width:100px">Available</th><th style="width:110px">Quantity</th><th style="min-width:280px">Serial numbers</th><th style="min-width:170px">Destination Rack</th><th style="width:50px"></th></tr></thead>
            <tbody></tbody>
        </table>
        <button type="button" id="add_line" class="btn btn-sm btn-outline-secondary mb-3"><i class="mdi mdi-plus"></i> Add product</button>
        <p id="empty" class="text-muted small d-none">The source has no available stock.</p>
        <div class="mb-3"><label class="form-label" for="notes">Remarks</label><textarea name="notes" id="notes" class="form-control" rows="2" maxlength="1000">{{ old('notes') }}</textarea></div>
        <button class="btn btn-primary">Submit for Approval</button>
        <a href="{{ route('stock-transfers.index') }}" class="btn btn-light">Cancel</a>
    </div></form>
</div></div>
@endsection

@section('scripts')
@include('warehouse.module._scripts')
<script>
(function () {
    const serialized = @json($serialized).map(String), racks = @json((object) $racks->all()), to = document.getElementById('to');
    const stock = @json((object) $stock), products = @json((object) $products), from = document.getElementById('from'), body = document.querySelector('#lines tbody'); let n = 0;
    const have = () => stock[from.value] || {};
    function fill(tr, value) {
        const sel = tr.querySelector('select'); sel.length = 1;
        Object.entries(products).filter(([id]) => have()[id]).sort((a, b) => a[1].localeCompare(b[1])).forEach(([id, name]) => sel.add(new Option(name, id, false, id === String(value ?? ''))));
        limit(tr);
    }
    function limit(tr) {
        const q = have()[tr.querySelector('select').value];
        tr.querySelector('.avail').textContent = q ?? '—'; q ? tr.querySelector('input').max = q : tr.querySelector('input').removeAttribute('max');
        const p = tr.querySelector('select').value, on = serialized.includes(p) && from.value.startsWith('w:'), box = tr.querySelector('.sn');
        box.classList.toggle('d-none', !on); box.querySelector('textarea').required = on; tr.querySelector('.later').textContent = serialized.includes(p) && !on ? 'Scanned at dispatch' : (p && !on ? 'Not serialized' : '');
        if (on && box.dataset.key !== from.value + p) { box.dataset.key = from.value + p; pickList(tr, p); }
    }
    async function pickList(tr, p) {
        const pick = tr.querySelector('.pick'); pick.length = 1;
        const reply = await fetch(@json(route('serials.units')) + '?' + new URLSearchParams({ product_id: p, warehouse_id: from.value.slice(2) }), { headers: { Accept: 'application/json' } });
        if (reply.ok) { (await reply.json()).units.forEach(u => pick.add(new Option(u.label, u.srb))); }
    }
    function rackList(tr, value) { const s = tr.querySelector('.rack'); s.length = 1; (racks[to.value] || []).forEach(r => s.add(new Option(r.label, r.id, false, String(r.id) === String(value ?? '')))); }
    const count = tr => { const c = new Set(tr.querySelector('.sn textarea').value.split(/[\s,]+/).filter(Boolean)).size; tr.querySelector('.n').textContent = c + ' of ' + (tr.querySelector('input').value || 0) + ' chosen'; };
    function add(line) {
        const i = n++, tr = document.createElement('tr');
        tr.innerHTML = `<td><select name="lines[${i}][product_id]" class="form-select form-select-sm" required><option value="">Select…</option></select></td><td class="avail text-muted">—</td><td><input type="number" min="1" name="lines[${i}][quantity]" class="form-control form-control-sm" required></td>
            <td><span class="later text-muted small"></span><div class="sn d-none"><textarea name="lines[${i}][serials]" rows="2" class="form-control form-control-sm" placeholder="Scan or type one per line"></textarea><select class="form-select form-select-sm mt-1 pick" aria-label="Choose from stock"><option value="">Choose from stock…</option></select><div class="n small text-muted"></div></div></td>
            <td><select name="lines[${i}][warehouse_rack_id]" class="form-select form-select-sm rack" aria-label="Destination rack"><option value="">Choose at receipt</option></select></td><td><button type="button" class="btn btn-sm btn-light x" aria-label="Remove">&times;</button></td>`;
        tr.querySelector('input').value = line.quantity ?? ''; tr.querySelector('textarea').value = line.serials ?? ''; body.appendChild(tr); fill(tr, line.product_id); rackList(tr, line.warehouse_rack_id); count(tr);
        tr.addEventListener('input', () => count(tr));
        tr.querySelector('.pick').addEventListener('change', e => { const t = tr.querySelector('textarea'); if (e.target.value && !t.value.split(/[\s,]+/).includes(e.target.value)) { t.value = (t.value.trim() + '\n' + e.target.value).trim(); } e.target.value = ''; count(tr); });
        tr.querySelector('select').addEventListener('change', () => limit(tr));
        tr.querySelector('.x').addEventListener('click', () => { if (body.rows.length > 1) { tr.remove(); } });
    }
    to.addEventListener('change', () => [...body.rows].forEach(tr => rackList(tr)));
    from.addEventListener('change', () => { [...body.rows].forEach(tr => fill(tr, tr.querySelector('select').value)); document.getElementById('empty').classList.toggle('d-none', !from.value || Object.keys(have()).length > 0); });
    document.getElementById('add_line').addEventListener('click', () => add({}));
    Object.values(@json(old('lines', [[]]))).forEach(add);
})();
</script>
@endsection
