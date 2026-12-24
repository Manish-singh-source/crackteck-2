@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">New Stock Transfer</h4>
        <p class="text-muted mb-0 fs-13">Pick the source and destination. Only stock that is in the source warehouse can be sent.</p></div>

    @include('crm.partials.flash')

    <form method="POST" action="{{ route('stock-transfers.store') }}" class="card"><div class="card-body">
        @csrf
        <div class="row g-3 mb-3">
            <div class="col-md-5"><label class="form-label">From warehouse *</label>
                <select name="from_warehouse_id" id="from_wh" class="form-select" required><option value="">Select…</option>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}" data-branch="{{ $w->branch_id }}" @selected(old('from_warehouse_id') == $w->id)>{{ $w->name }} · {{ $w->branch?->name ?? 'no branch' }}</option>@endforeach</select></div>
            <div class="col-md-5"><label class="form-label">To warehouse *</label>
                <select name="to_warehouse_id" id="to_wh" class="form-select" required><option value="">Select…</option>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}" data-branch="{{ $w->branch_id }}" @selected(old('to_warehouse_id') == $w->id)>{{ $w->name }} · {{ $w->branch?->name ?? 'no branch' }}</option>@endforeach</select></div>
            <div class="col-md-2 d-flex align-items-end"><span id="transfer_type" class="badge bg-light text-dark border p-2 w-100"></span></div>
        </div>

        <table class="table table-sm align-middle" id="lines">
            <thead><tr><th>Product</th><th style="width:160px">Available at source</th><th style="width:140px">Quantity</th><th style="width:50px"></th></tr></thead>
            <tbody>
            @foreach (old('lines', [['product_id' => '', 'quantity' => '']]) as $i => $line)
                <tr>
                    <td><select name="lines[{{ $i }}][product_id]" class="form-select form-select-sm product"><option value="">Select…</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(($line['product_id'] ?? '') == $p->id)>{{ $p->product_name }} ({{ $p->sku }})</option>@endforeach</select></td>
                    <td class="avail text-muted">—</td>
                    <td><input type="number" min="1" name="lines[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" class="form-control form-control-sm"></td>
                    <td><button type="button" class="btn btn-sm btn-light remove">&times;</button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <button type="button" id="add_line" class="btn btn-sm btn-outline-secondary mb-3"><i class="mdi mdi-plus"></i> Add product</button>

        <div class="mb-3"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2" maxlength="1000" placeholder="Why is the stock moving?">{{ old('notes') }}</textarea></div>
        <button class="btn btn-primary">Request transfer</button>
        <a href="{{ route('stock-transfers.index') }}" class="btn btn-light">Cancel</a>
    </div></form>
</div></div>
@endsection

@section('scripts')
<script>
(function () {
    const stock = @json($stock);
    const from = document.getElementById('from_wh'), to = document.getElementById('to_wh'), tbody = document.querySelector('#lines tbody');
    function refresh() {
        const s = stock[from.value] || {};
        tbody.querySelectorAll('tr').forEach(tr => {
            const pid = tr.querySelector('.product').value;
            tr.querySelector('.avail').textContent = from.value && pid ? (s[pid] || 0) : '—';
        });
        const fb = from.selectedOptions[0]?.dataset.branch, tb = to.selectedOptions[0]?.dataset.branch;
        document.getElementById('transfer_type').textContent = from.value && to.value ? (fb && fb === tb ? 'Between warehouses' : 'Between branches') : '';
    }
    document.getElementById('add_line').addEventListener('click', () => {
        const i = tbody.querySelectorAll('tr').length, tr = tbody.querySelector('tr').cloneNode(true);
        tr.querySelectorAll('select, input').forEach(el => { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); el.value = ''; });
        tbody.appendChild(tr); refresh();
    });
    tbody.addEventListener('click', e => { if (e.target.classList.contains('remove') && tbody.rows.length > 1) { e.target.closest('tr').remove(); } });
    tbody.addEventListener('change', refresh); from.addEventListener('change', refresh); to.addEventListener('change', refresh);
    refresh();
})();
</script>
@endsection
