@extends('warehouse/layouts/master')

@section('content')
@php
    $isOrder = $kind === 'order';
    $action = $isOrder ? ($record ? route('purchases.orders.update', $record->id) : route('purchases.orders.store')) : ($record ? route('purchases.direct.update', $record->id) : route('purchases.direct.store'));
    $fields = ['vendor_id' => ['label' => 'Vendor Name', 'type' => 'select', 'options' => $vendors, 'value' => $record?->vendor_id, 'required' => true, 'col' => 'col-md-4']]
        + ($isOrder ? [
            'po_date' => ['label' => 'PO Date', 'type' => 'date', 'value' => $record?->po_date ?? now(), 'required' => true, 'col' => 'col-md-2'],
            'expected_date' => ['label' => 'Expected Delivery Date', 'type' => 'date', 'value' => $record?->expected_date, 'col' => 'col-md-2'],
            'warehouse_id' => ['label' => 'Deliver to', 'type' => 'select', 'options' => $warehouses, 'value' => $record?->warehouse_id, 'col' => 'col-md-4'],
        ] : [
            'invoice_number' => ['label' => 'Invoice Number', 'value' => $record?->invoice_number, 'required' => true, 'maxlength' => 100, 'col' => 'col-md-4'],
            'purchase_date' => ['label' => 'Invoice Date', 'type' => 'date', 'value' => $record?->purchase_date ?? now()->toDateString(), 'required' => true, 'max' => now()->toDateString(), 'col' => 'col-md-2'],
            'due_date' => ['label' => 'Payment Due', 'type' => 'date', 'value' => $record?->po_amount_due_date, 'col' => 'col-md-2'],
            'attachment' => ['label' => 'Invoice Upload', 'type' => 'file', 'col' => 'col-md-4', 'hint' => $record?->invoice_pdf ? 'A file is saved. Choose another to replace it.' : 'PDF or image, up to 5 MB'],
        ]);
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">{{ ($record ? 'Edit ' : 'New ').($isOrder ? 'Purchase Order' : 'Direct Purchase') }} {{ $isOrder ? $record?->po_number : '' }}</h4>
            <p class="text-muted mb-0 fs-13">{{ $isOrder ? 'The PO number is created automatically.' : 'For goods bought without a purchase order. The bill is sent to Accounts for approval.' }} Stock changes only when the goods are received in a GRN.</p></div>
        <a href="{{ route('purchases.index', $isOrder ? [] : ['tab' => 'direct']) }}" class="btn btn-light">Back</a>
    </div>
    @include('crm.partials.flash')
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="card"><div class="card-body">
        @csrf @if ($record) @method('PUT') @endif
        @include('warehouse.module.fields')
        <div class="table-responsive mt-3" style="min-height:220px">
            <table class="table table-sm align-middle" id="lines">
                <thead><tr><th style="min-width:300px">Product *</th><th style="width:110px">Quantity *</th><th style="width:140px">Purchase Rate (₹) *</th><th style="width:100px">GST %</th><th class="text-end" style="width:130px">Total</th><th style="width:40px"></th></tr></thead>
                <tbody></tbody>
                <tfoot><tr><td><button type="button" id="add" class="btn btn-sm btn-outline-secondary"><i class="mdi mdi-plus"></i> Add product</button></td><td colspan="3" class="text-end">Taxable <span id="sub">0.00</span> + GST <span id="tax">0.00</span> = <strong>Total Amount</strong></td><td class="text-end fw-bold" id="total">0.00</td><td></td></tr></tfoot>
            </table>
        </div>
        @include('warehouse.module.fields', ['fields' => ['remarks' => ['label' => 'Remarks', 'type' => 'textarea', 'value' => $record?->remarks, 'col' => 'col-12']]])
        <div class="mt-3 d-flex gap-2">
            @if ($isOrder)
                @if (! $record || $record->status === 'draft')<button name="save_as" value="draft" class="btn btn-outline-primary">Save Draft</button>@endif
                <button name="save_as" value="submit" class="btn btn-primary">{{ $record?->status === 'submitted' ? 'Save' : 'Submit' }}</button>
            @else
                <button class="btn btn-primary">Save</button>
            @endif
        </div>
    </div></form>
</div></div>
@endsection

@section('scripts')
@include('warehouse.module._scripts')
<script>
(function () {
    const products = @json($products), body = document.querySelector('#lines tbody'); let n = 0;
    const money = v => v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function add(line) {
        const i = n++, tr = document.createElement('tr');
        tr.innerHTML = `<td><select name="items[${i}][product_id]" class="form-select form-select-sm p" required><option value="">Select…</option></select></td>
            <td><input type="number" min="1" step="1" name="items[${i}][quantity]" class="form-control form-control-sm q" required></td>
            <td><input type="number" min="0" step="0.01" name="items[${i}][rate]" class="form-control form-control-sm r" required></td>
            <td><input type="number" min="0" max="100" step="0.01" name="items[${i}][gst_rate]" class="form-control form-control-sm g"></td>
            <td class="text-end t">0.00</td><td><button type="button" class="btn btn-sm btn-light x" aria-label="Remove">&times;</button></td>`;
        const sel = tr.querySelector('.p');
        products.forEach(p => sel.add(new Option(p.label, p.id, false, String(p.id) === String(line.product_id ?? ''))));
        tr.querySelector('.q').value = line.quantity ?? 1; tr.querySelector('.r').value = line.rate ?? ''; tr.querySelector('.g').value = line.gst_rate ?? '';
        sel.addEventListener('change', () => { const p = products.find(x => String(x.id) === sel.value); if (p) { tr.querySelector('.r').value = p.rate; tr.querySelector('.g').value = p.gst; } sum(); });
        tr.querySelector('.x').addEventListener('click', () => { if (body.rows.length > 1) { tr.remove(); sum(); } });
        body.appendChild(tr);
        if (window.Choices) { new Choices(sel, { shouldSort: false, itemSelectText: '', searchResultLimit: 50 }); }
    }
    function sum() {
        let sub = 0, tax = 0;
        body.querySelectorAll('tr').forEach(tr => {
            const v = c => parseFloat(tr.querySelector(c).value) || 0, a = Math.round(v('.q') * v('.r') * 100) / 100, x = Math.round(a * v('.g')) / 100;
            sub += a; tax += x; tr.querySelector('.t').textContent = money(a + x);
        });
        document.getElementById('sub').textContent = money(sub); document.getElementById('tax').textContent = money(tax); document.getElementById('total').textContent = money(sub + tax);
    }
    document.getElementById('add').addEventListener('click', () => add({}));
    body.addEventListener('input', sum);
    @json($lines).forEach(add); if (!body.rows.length) { add({}); } sum();
})();
</script>
@endsection
