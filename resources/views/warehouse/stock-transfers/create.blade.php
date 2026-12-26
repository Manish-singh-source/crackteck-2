@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">New Stock Transfer</h4>
        <p class="text-muted mb-0 fs-13">The transfer number is created automatically. Only available stock at the source can be sent. Serial numbers are entered at dispatch.</p></div>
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
        <table class="table table-sm align-middle" id="lines">
            <thead><tr><th>Product</th><th style="width:160px">Available Quantity</th><th style="width:140px">Transfer Quantity</th><th style="width:50px"></th></tr></thead>
            <tbody></tbody>
        </table>
        <button type="button" id="add_line" class="btn btn-sm btn-outline-secondary mb-3"><i class="mdi mdi-plus"></i> Add product</button>
        <p id="empty" class="text-muted small d-none">The source has no available stock.</p>
        <div class="mb-3"><label class="form-label" for="notes">Remarks</label><textarea name="notes" id="notes" class="form-control" rows="2" maxlength="1000">{{ old('notes') }}</textarea></div>
        <button class="btn btn-primary">Request transfer</button>
        <a href="{{ route('stock-transfers.index') }}" class="btn btn-light">Cancel</a>
    </div></form>
</div></div>
@endsection

@section('scripts')
@include('warehouse.module._scripts')
<script>
(function () {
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
    }
    function add(line) {
        const i = n++, tr = document.createElement('tr');
        tr.innerHTML = `<td><select name="lines[${i}][product_id]" class="form-select form-select-sm" required><option value="">Select…</option></select></td><td class="avail text-muted">—</td><td><input type="number" min="1" name="lines[${i}][quantity]" class="form-control form-control-sm" required></td><td><button type="button" class="btn btn-sm btn-light x" aria-label="Remove">&times;</button></td>`;
        tr.querySelector('input').value = line.quantity ?? ''; body.appendChild(tr); fill(tr, line.product_id);
        tr.querySelector('select').addEventListener('change', () => limit(tr));
        tr.querySelector('.x').addEventListener('click', () => { if (body.rows.length > 1) { tr.remove(); } });
    }
    from.addEventListener('change', () => { [...body.rows].forEach(tr => fill(tr, tr.querySelector('select').value)); document.getElementById('empty').classList.toggle('d-none', !from.value || Object.keys(have()).length > 0); });
    document.getElementById('add_line').addEventListener('click', () => add({}));
    Object.values(@json(old('lines', [[]]))).forEach(add);
})();
</script>
@endsection
