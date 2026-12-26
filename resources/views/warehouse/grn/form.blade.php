@extends('warehouse/layouts/master')

@section('content')
@php
    // Purchases without product lines (older bills): the products are chosen here.
    $free = $lines->isEmpty();
    $rows = $free ? ($saved->isNotEmpty() ? $saved->keys()->all() : [null]) : $lines->keys()->all();
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">{{ $receipt ? 'GRN '.$receipt->receipt_number.' (draft)' : 'Create GRN' }}</h4>
            <p class="text-muted mb-0 fs-13">{{ $isPo ? 'Purchase order '.$source->po_number : 'Direct purchase, invoice '.$source->invoice_number }} · {{ $source->vendor?->displayName() }}. Leave a product at 0 when it has not come yet.</p></div>
        <a href="{{ route('grn.index') }}" class="btn btn-light">Back</a>
    </div>
    @include('crm.partials.flash')
    <form method="POST" action="{{ $receipt ? route('grn.update', $receipt->id) : route('grn.store') }}" enctype="multipart/form-data">
        @csrf @if ($receipt) @method('PUT') @endif
        <input type="hidden" name="{{ $isPo ? 'po' : 'bill' }}" value="{{ $source->id }}">
        <div class="card"><div class="card-body">
            @include('warehouse.module.fields', ['fields' => [
                'warehouse_id' => ['label' => 'Receive into', 'type' => 'select', 'options' => $warehouses, 'value' => $defaultWarehouse, 'required' => true, 'col' => 'col-md-4'],
                'received_date' => ['label' => 'Received Date', 'type' => 'date', 'value' => $receipt?->received_at ?? now(), 'max' => now()->toDateString(), 'required' => true, 'col' => 'col-md-3'],
                'attachment' => ['label' => 'Delivery Challan / Invoice', 'type' => 'file', 'col' => 'col-md-5', 'hint' => $receipt?->attachment ? 'A file is saved. Choose another to replace it.' : 'PDF or image, up to 5 MB'],
            ]])
        </div></div>

        <div id="lines">
        @foreach ($rows as $n => $pid)
            @php $p = $pid ? $products->get($pid) : null; $l = $pid ? $lines->get($pid) : null; $s = $pid ? $saved->get($pid) : null; $o = fn ($k, $d = null) => old("items.{$n}.{$k}", $d); @endphp
            <div class="card line"><div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    @if ($free)
                        <select name="items[{{ $n }}][product_id]" class="form-select product" style="max-width:520px"><option value="">Select product…</option>@foreach ($products as $x)<option value="{{ $x->id }}" data-serial="{{ (int) $x->isSerialized() }}" @selected($o('product_id', $pid) == $x->id)>{{ $x->product_name }} ({{ $x->sku }})</option>@endforeach</select>
                    @else
                        <input type="hidden" name="items[{{ $n }}][product_id]" value="{{ $pid }}">
                        <div><strong>{{ $p->product_name }}</strong> <span class="text-muted">{{ $p->sku }}</span> <span class="badge bg-light text-dark border">{{ \App\Models\Product::TYPES[$p->product_type] }}</span></div>
                        <div class="text-muted">Ordered {{ $l['ordered'] }} · accepted {{ $l['accepted'] }} · <strong>to receive {{ $l['pending'] }}</strong></div>
                    @endif
                </div>
                <div class="row g-2">
                    <div class="col-4 col-md-2"><label class="form-label small mb-1">Received Quantity</label><input type="number" min="0" @if ($l) max="{{ $l['pending'] }}" @endif name="items[{{ $n }}][received_quantity]" value="{{ $o('received_quantity', $s->received_quantity ?? 0) }}" class="form-control rec"></div>
                    <div class="col-4 col-md-2"><label class="form-label small mb-1">Damaged / Rejected</label><input type="number" min="0" name="items[{{ $n }}][damaged_quantity]" value="{{ $o('damaged_quantity', $s->damaged_quantity ?? 0) }}" class="form-control dam"></div>
                    <div class="col-4 col-md-2"><label class="form-label small mb-1">Accepted Quantity</label><input type="number" name="items[{{ $n }}][quantity]" value="{{ $o('quantity', $s->quantity ?? 0) }}" class="form-control acc" readonly></div>
                    <div class="col-md-3"><label class="form-label small mb-1">Rack / Storage Location</label><select name="items[{{ $n }}][warehouse_rack_id]" class="form-select rack"><option value="">No rack</option>@foreach ($racks as $r)<option value="{{ $r->id }}" data-wh="{{ $r->warehouse_id }}" @selected($o('warehouse_rack_id', $s?->warehouse_rack_id) == $r->id)>{{ $names[$r->warehouse_id] ?? '' }} · {{ $r->label() }}{{ $r->quantity ? ' · free '.$r->freeSpace() : '' }}</option>@endforeach</select></div>
                    <div class="col-md-3 damage"><label class="form-label small mb-1">Damage reason</label><input name="items[{{ $n }}][damage_reason]" maxlength="500" value="{{ $o('damage_reason', $s?->damage_reason) }}" class="form-control"></div>
                    <div class="col-md-8 serial" data-on="{{ $p ? (int) $p->isSerialized() : 0 }}">
                        <label class="form-label small mb-1">Serial numbers of accepted units <span class="count text-muted"></span></label>
                        <textarea name="items[{{ $n }}][serials]" rows="3" class="form-control sn" placeholder="Scan or type one serial number per line">{{ $o('serials', implode("\n", $s->serials ?? [])) }}</textarea>
                        <div class="form-check mt-1"><input type="hidden" name="items[{{ $n }}][auto_serials]" value="0"><input type="checkbox" class="form-check-input auto" id="auto{{ $n }}" name="items[{{ $n }}][auto_serials]" value="1" @checked($o('auto_serials', $s?->auto_serials))><label class="form-check-label small" for="auto{{ $n }}">The units have no serial number: generate them</label></div>
                    </div>
                    <div class="col-md-4 serial damage" data-on="{{ $p ? (int) $p->isSerialized() : 0 }}"><label class="form-label small mb-1">Serial numbers of damaged units (if readable)</label><textarea name="items[{{ $n }}][damaged_serials]" rows="3" class="form-control">{{ $o('damaged_serials', implode("\n", $s->damaged_serials ?? [])) }}</textarea></div>
                </div>
            </div></div>
        @endforeach
        </div>
        @if ($free)<button type="button" id="add" class="btn btn-sm btn-outline-secondary mb-3"><i class="mdi mdi-plus"></i> Add product</button>@endif

        <div class="card"><div class="card-body">
            @include('warehouse.module.fields', ['fields' => ['notes' => ['label' => 'Remarks', 'type' => 'textarea', 'value' => $receipt?->notes, 'col' => 'col-12']]])
            <div class="mt-3 d-flex gap-2"><button name="save_as" value="draft" class="btn btn-outline-primary">Save Draft</button><button name="save_as" value="submit" class="btn btn-primary">Submit GRN (updates stock)</button></div>
        </div></div>
    </form>
</div></div>
@endsection

@section('scripts')
@include('warehouse.module._scripts')
<script>
(function () {
    const box = document.getElementById('lines'), wh = document.querySelector('[name=warehouse_id]');
    function refresh() {
        box.querySelectorAll('.line').forEach(l => {
            const v = c => Math.max(0, parseInt(l.querySelector(c).value) || 0), acc = Math.max(0, v('.rec') - v('.dam')), sel = l.querySelector('.product');
            l.querySelector('.acc').value = acc;
            const on = sel ? sel.selectedOptions[0]?.dataset.serial === '1' : l.querySelector('.serial').dataset.on === '1', auto = l.querySelector('.auto').checked;
            l.querySelectorAll('.damage').forEach(d => d.classList.toggle('d-none', v('.dam') === 0 || (d.classList.contains('serial') && !on)));
            l.querySelectorAll('.serial:not(.damage)').forEach(d => d.classList.toggle('d-none', !on || acc === 0));
            l.querySelector('.sn').disabled = auto;
            l.querySelector('.count').textContent = auto ? '' : '(' + new Set(l.querySelector('.sn').value.split(/[\s,]+/).filter(Boolean)).size + ' of ' + acc + ')';
            l.querySelectorAll('.rack option[data-wh]').forEach(o => { o.hidden = o.dataset.wh !== wh.value; if (o.hidden && o.selected) { l.querySelector('.rack').value = ''; } });
        });
    }
    box.addEventListener('input', refresh); box.addEventListener('change', refresh); wh.addEventListener('change', refresh);
    document.getElementById('add')?.addEventListener('click', () => {
        const i = box.children.length, c = box.children[0].cloneNode(true);
        c.querySelectorAll('[name]').forEach(e => { e.name = e.name.replace(/items\[\d+\]/, 'items[' + i + ']'); if (e.type === 'checkbox') { e.checked = false; e.id = 'auto' + i; } else if (e.type !== 'hidden') { e.value = e.type === 'number' ? 0 : ''; } });
        c.querySelector('.form-check-label').htmlFor = 'auto' + i;
        box.appendChild(c); refresh();
    });
    refresh();
})();
</script>
@endsection
