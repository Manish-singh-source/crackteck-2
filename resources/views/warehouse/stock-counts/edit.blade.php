@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">{{ $count->count_number }} · {{ $count->warehouse?->name }}</h4>
            <p class="text-muted mb-0 fs-13">{{ $done }} of {{ $total }} products counted. Enter 0 when nothing is there. Leave empty when not counted yet.</p>
        </div>
        <div class="d-flex gap-2"><a href="{{ route('stock-counts.show', $count->id) }}" class="btn btn-sm btn-primary">Review and send</a><a href="{{ route('stock-counts.index') }}" class="btn btn-sm btn-light">Back to list</a></div>
    </div>
    @include('crm.partials.flash')
    @if ($count->decision_note)<div class="alert alert-warning">Sent back for a recount: {{ $count->decision_note }}</div>@endif

    <div class="card"><div class="card-body py-3 d-flex flex-wrap gap-3 justify-content-between align-items-end">
        <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
            <div><label class="form-label fs-13 mb-1" for="q">Product</label><input id="q" type="text" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" class="form-control form-control-sm" placeholder="Name or SKU"></div>
            <div><label class="form-label fs-13 mb-1" for="show">Show</label><select id="show" name="show" class="form-select form-select-sm"><option value="">All</option><option value="left" @selected(request('show') === 'left')>Not counted yet</option></select></div>
            <button class="btn btn-sm btn-primary">Search</button><a href="{{ route('stock-counts.edit', $count->id) }}" class="btn btn-sm btn-light">Reset</a>
        </form>
        <form method="POST" action="{{ route('stock-counts.add-product', $count->id) }}" class="d-flex gap-2 align-items-end">@csrf
            <div style="min-width: 260px"><label class="form-label fs-13 mb-1" for="product_id">Found something not on the list?</label>
                <select id="product_id" name="product_id" class="form-select form-select-sm searchable" required><option value="">Select product…</option>@foreach ($others as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
            <button class="btn btn-sm btn-outline-primary">Add</button>
        </form>
    </div></div>

    <form method="POST" action="{{ route('stock-counts.update', $count->id) }}" class="card" id="count-form"><div class="card-body">
        @csrf @method('PUT')
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Product</th><th>System</th><th style="width: 130px">Counted</th><th>Difference</th><th style="min-width: 240px">Serial numbers found</th><th style="min-width: 160px">Note</th></tr></thead>
                <tbody>
                @forelse ($items as $i)
                    @php
                        $live = (int) ($now[$i->product_id] ?? 0);
                        $moved = $i->counted_quantity !== null && $live !== $i->system_quantity;
                        $system = $i->counted_quantity === null ? $live : $i->system_quantity;
                    @endphp
                    <tr data-system="{{ $system }}">
                        <td><div class="fw-medium">{{ $i->product->product_name }}</div><div class="text-muted small">{{ $i->product->sku }}</div></td>
                        <td>{{ $system }}
                            @if ($moved)<div class="small text-warning">Now {{ $live }}</div>
                                <div class="form-check small"><input type="checkbox" class="form-check-input" id="again{{ $i->id }}" name="items[{{ $i->id }}][again]" value="1" @checked(old("items.{$i->id}.again"))><label class="form-check-label" for="again{{ $i->id }}">Counted again</label></div>@endif
                        </td>
                        <td><input type="number" min="0" step="1" name="items[{{ $i->id }}][counted]" value="{{ old("items.{$i->id}.counted", $i->counted_quantity) }}" class="form-control form-control-sm counted" aria-label="Counted {{ $i->product->product_name }}"></td>
                        <td class="difference fw-semibold"></td>
                        <td>@if ($i->product->isSerialized())<textarea name="items[{{ $i->id }}][serials]" rows="2" maxlength="50000" class="form-control form-control-sm serials" placeholder="Needed only when the count differs: scan every unit found" aria-label="Serial numbers of {{ $i->product->product_name }}">{{ old("items.{$i->id}.serials", implode("\n", $i->serials ?? [])) }}</textarea>@else<span class="text-muted">—</span>@endif</td>
                        <td><input type="text" maxlength="255" name="items[{{ $i->id }}][note]" value="{{ old("items.{$i->id}.note", $i->note) }}" class="form-control form-control-sm" aria-label="Note for {{ $i->product->product_name }}"></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No products to show.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->isNotEmpty())
            <button class="btn btn-primary">Save counts</button>
            <button class="btn btn-outline-primary" name="then" value="review">Save and review</button>
        @endif
        <div class="mt-3">{{ $items->links('pagination::bootstrap-5') }}</div>
    </div></form>
</div></div>
@endsection

@section('scripts')
@include('warehouse.module._scripts')
<script>
    (() => {
        const form = document.getElementById('count-form'); let changed = false;
        const paint = row => {
            const input = row.querySelector('.counted'), out = row.querySelector('.difference');
            if (!input) { return; }
            const d = input.value === '' ? null : Number(input.value) - Number(row.dataset.system);
            out.textContent = d === null ? '' : (d > 0 ? '+' + d : d === 0 ? 'OK' : d);
            out.className = 'difference fw-semibold ' + (d === 0 ? 'text-success' : 'text-danger');
        };
        form.querySelectorAll('tbody tr').forEach(paint);
        form.addEventListener('input', e => {
            changed = true;
            const row = e.target.closest('tr');
            // The scanned units are the count.
            if (e.target.classList.contains('serials')) { const n = new Set(e.target.value.split(/[\s,]+/).filter(Boolean)).size; row.querySelector('.counted').value = n || ''; }
            paint(row);
        });
        form.addEventListener('submit', () => { changed = false; });
        window.addEventListener('beforeunload', e => { if (changed) { e.preventDefault(); } });
    })();
</script>
@endsection
