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
            <p class="text-muted mb-0 fs-13">Leave a product at 0 when it has not come yet.</p></div>
        <a href="{{ route('grn.index') }}" class="btn btn-light">Back</a>
    </div>
    @include('crm.partials.flash')
    <form method="POST" action="{{ $receipt ? route('grn.update', $receipt->id) : route('grn.store') }}" enctype="multipart/form-data">
        @csrf @if ($receipt) @method('PUT') @endif
        <input type="hidden" name="{{ $isPo ? 'po' : 'bill' }}" value="{{ $source->id }}">
        <div class="card"><div class="card-body">
            <div class="row g-3 mb-3">@foreach (['Vendor Name' => $source->vendor?->displayName(), 'Vendor Invoice Number' => $isPo ? 'Not entered yet' : $source->invoice_number, 'PO Number' => $poNumber ?: '—', 'Received By' => $me] as $k => $x)<div class="col-6 col-md-3"><div class="text-muted small">{{ $k }}</div><strong>{{ $x }}</strong></div>@endforeach</div>
            @include('warehouse.module.fields', ['fields' => [
                'warehouse_id' => ['label' => 'Receiving Warehouse', 'type' => 'select', 'options' => $warehouses, 'value' => $defaultWarehouse, 'required' => true, 'col' => 'col-md-4'],
                'challan_number' => ['label' => 'Delivery Challan Number', 'value' => $receipt?->challan_number, 'maxlength' => 100, 'col' => 'col-md-3'],
                'received_date' => ['label' => 'GRN Date', 'type' => 'date', 'value' => $receipt?->received_at ?? now(), 'max' => now()->toDateString(), 'required' => true, 'col' => 'col-md-2'],
                'attachment' => ['label' => 'Challan / Invoice File', 'type' => 'file', 'col' => 'col-md-3', 'hint' => $receipt?->attachment ? 'A file is saved. Choose another to replace it.' : 'PDF or image, up to 5 MB'],
            ]])
        </div></div>

        <div id="lines">
        @foreach ($rows as $n => $pid)
            @php $p = $pid ? $products->get($pid) : null; $l = $pid ? $lines->get($pid) : null; $s = $pid ? $saved->get($pid) : null; $o = fn ($k, $d = null) => old("items.{$n}.{$k}", $d); @endphp
            <div class="card line"><div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    @if ($free)
                        <select name="items[{{ $n }}][product_id]" class="form-select product" style="max-width:520px"><option value="">Select product…</option>@foreach ($products as $x)<option value="{{ $x->id }}" data-serial="{{ (int) $x->isSerialized() }}" data-required="{{ (int) $x->manufacturer_serial_required }}" @selected($o('product_id', $pid) == $x->id)>{{ $x->product_name }} ({{ $x->sku }})</option>@endforeach</select>
                    @else
                        <input type="hidden" name="items[{{ $n }}][product_id]" value="{{ $pid }}">
                        <div><strong>{{ $p->product_name }}</strong> <span class="text-muted">{{ implode(' / ', array_filter([$p->sku, $p->model_no])) }}</span> <span class="badge bg-light text-dark border">{{ \App\Models\Product::TYPES[$p->product_type] }}</span></div>
                        <div class="text-muted">{{ $isPo ? 'Ordered' : 'Billed' }} {{ $l['ordered'] }} · accepted {{ $l['accepted'] }} · <strong>to receive {{ $l['pending'] }}</strong></div>
                    @endif
                </div>
                <div class="row g-2">
                    <div class="col-4 col-md-2"><label class="form-label small mb-1">Received Quantity</label><input type="number" min="0" @if ($l) max="{{ $l['pending'] }}" @endif name="items[{{ $n }}][received_quantity]" value="{{ $o('received_quantity', $s->received_quantity ?? 0) }}" class="form-control rec"></div>
                    <div class="col-4 col-md-2"><label class="form-label small mb-1">Damaged / Rejected</label><input type="number" min="0" name="items[{{ $n }}][damaged_quantity]" value="{{ $o('damaged_quantity', $s->damaged_quantity ?? 0) }}" class="form-control dam"></div>
                    <div class="col-4 col-md-2"><label class="form-label small mb-1">Accepted Quantity</label><input type="number" name="items[{{ $n }}][quantity]" value="{{ $o('quantity', $s->quantity ?? 0) }}" class="form-control acc" readonly></div>
                    @if ($l)<div class="col-4 col-md-1"><label class="form-label small mb-1">Short</label><input class="form-control short" data-pending="{{ $l['pending'] }}" value="0" readonly tabindex="-1"></div>@endif
                    <div class="col-md-3"><label class="form-label small mb-1">Rack / Bin Location</label><select name="items[{{ $n }}][warehouse_rack_id]" class="form-select rack"><option value="">No rack</option>@foreach ($racks as $r)<option value="{{ $r->id }}" data-wh="{{ $r->warehouse_id }}" @selected($o('warehouse_rack_id', $s?->warehouse_rack_id) == $r->id)>{{ $names[$r->warehouse_id] ?? '' }} · {{ $r->label() }}{{ $r->quantity ? ' · free '.$r->freeSpace() : '' }}</option>@endforeach</select></div>
                    <div class="col-md-2 damage"><label class="form-label small mb-1">Damage reason</label><input name="items[{{ $n }}][damage_reason]" maxlength="500" value="{{ $o('damage_reason', $s?->damage_reason) }}" class="form-control"></div>
                    <div class="col-12 serial" data-on="{{ $p ? (int) $p->isSerialized() : 0 }}" data-required="{{ $p ? (int) $p->manufacturer_serial_required : 0 }}">
                        <label class="form-label small mb-1">Manufacturer serial number of every accepted unit <span class="count text-muted"></span> <span class="text-muted">The SRB serial number and barcode are created on submit.</span></label>
                        <div class="row g-2 units"></div>
                        <textarea name="items[{{ $n }}][serials]" class="d-none sn" aria-hidden="true" tabindex="-1">{{ $o('serials', implode("\n", $s->serials ?? [])) }}</textarea>
                        <div class="form-check mt-1"><input type="hidden" name="items[{{ $n }}][auto_serials]" value="0"><input type="checkbox" class="form-check-input auto" id="auto{{ $n }}" name="items[{{ $n }}][auto_serials]" value="1" @checked($o('auto_serials', $s?->auto_serials))><label class="form-check-label small" for="auto{{ $n }}">Units left empty have no manufacturer serial number</label></div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-1 check">Validate Serials</button><div class="small mt-1 result"></div>
                    </div>
                    <div class="col-md-6 serial damage" data-on="{{ $p ? (int) $p->isSerialized() : 0 }}"><label class="form-label small mb-1">Serial numbers of damaged units (if readable)</label><textarea name="items[{{ $n }}][damaged_serials]" rows="3" class="form-control">{{ $o('damaged_serials', implode("\n", $s->damaged_serials ?? [])) }}</textarea></div>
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
    const codes = l => l.querySelector('.sn').value.split(/[\s,]+/).filter(Boolean);
    // One box per accepted unit. The boxes write into one hidden field, so a long receipt is not cut off by the server's field limit.
    function units(l, acc) {
        const holder = l.querySelector('.units'), list = codes(l);
        if (holder.children.length !== acc) {
            const old = [...holder.querySelectorAll('input')].map(i => i.value);
            const values = old.length ? old : list;
            holder.replaceChildren(...Array.from({ length: Math.min(acc, 2000) }, (_, i) => {
                const c = document.createElement('div'); c.className = 'col-6 col-md-3';
                const x = document.createElement('input'); x.className = 'form-control form-control-sm unit'; x.maxLength = 100; x.placeholder = 'Unit ' + (i + 1); x.setAttribute('aria-label', 'Serial number of unit ' + (i + 1)); x.value = values[i] || '';
                c.appendChild(x); return c;
            }));
        }
        l.querySelector('.sn').value = [...holder.querySelectorAll('input')].map(i => i.value.trim()).filter(Boolean).join('\n');
    }
    const box = document.getElementById('lines'), wh = document.querySelector('[name=warehouse_id]');
    function refresh() {
        box.querySelectorAll('.line').forEach(l => {
            const v = c => Math.max(0, parseInt(l.querySelector(c).value) || 0), acc = Math.max(0, v('.rec') - v('.dam')), sel = l.querySelector('.product');
            l.querySelector('.acc').value = acc;
            const on = sel ? sel.selectedOptions[0]?.dataset.serial === '1' : l.querySelector('.serial').dataset.on === '1', auto = l.querySelector('.auto').checked;
            l.querySelectorAll('.damage').forEach(d => d.classList.toggle('d-none', v('.dam') === 0 || (d.classList.contains('serial') && !on)));
            l.querySelectorAll('.serial:not(.damage)').forEach(d => d.classList.toggle('d-none', !on || acc === 0));
            units(l, on ? acc : 0);
            const must = (sel ? sel.selectedOptions[0]?.dataset.required : l.querySelector('.serial').dataset.required) === '1';
            l.querySelector('.auto').closest('.form-check').classList.toggle('d-none', must);
            const short = l.querySelector('.short'); if (short) { short.value = Math.max(0, short.dataset.pending - v('.rec')); }
            l.querySelector('.count').textContent = '(' + new Set(codes(l)).size + ' of ' + acc + (auto && !must ? ', the rest have none' : must ? ', all required' : '') + ')';
            l.querySelectorAll('.rack option[data-wh]').forEach(o => { o.hidden = o.dataset.wh !== wh.value; if (o.hidden && o.selected) { l.querySelector('.rack').value = ''; } });
        });
    }
    // A scanner sends Enter after each code: go to the next box. A pasted list fills the following boxes.
    box.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('.unit')) { e.preventDefault(); const all = [...e.target.closest('.units').querySelectorAll('input')]; (all[all.indexOf(e.target) + 1] || e.target).focus(); } });
    box.addEventListener('paste', e => {
        const list = (e.clipboardData.getData('text') || '').split(/[\s,]+/).filter(Boolean); if (!e.target.matches('.unit') || list.length < 2) { return; }
        e.preventDefault(); const all = [...e.target.closest('.units').querySelectorAll('input')], at = all.indexOf(e.target); list.forEach((c, i) => { if (all[at + i]) { all[at + i].value = c; } }); refresh();
    });
    box.addEventListener('click', e => { if (e.target.matches('.check')) { const l = e.target.closest('.line'); window.serialCheck(l.querySelector('.sn').value, 'new', l.querySelector('[name$="[product_id]"]').value, wh.value, l.querySelector('.result')); } });
    box.addEventListener('input', refresh); box.addEventListener('change', refresh); wh.addEventListener('change', refresh);
    document.getElementById('add')?.addEventListener('click', () => {
        const i = box.children.length, c = box.children[0].cloneNode(true);
        c.querySelectorAll('[name]').forEach(e => { e.name = e.name.replace(/items\[\d+\]/, 'items[' + i + ']'); if (e.type === 'checkbox') { e.checked = false; e.id = 'auto' + i; } else if (e.type !== 'hidden') { e.value = e.type === 'number' ? 0 : ''; } });
        c.querySelector('.form-check-label').htmlFor = 'auto' + i; c.querySelector('.units').replaceChildren(); c.querySelector('.result').textContent = '';
        box.appendChild(c); refresh();
    });
    refresh();
})();
</script>
@endsection
