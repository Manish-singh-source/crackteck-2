@extends('crm.layouts.master')

@php($d = $row['data'] ?? [])
@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">{{ $bill ? 'Edit Draft Bill '.$bill->invoice_number : 'Add Vendor Bill' }}</h4></div>
    @include('crm.accounts.module._top')
    <form method="POST" action="{{ $bill ? route('accounts.purchases.update', $bill->id) : route('accounts.purchases.store') }}" enctype="multipart/form-data">
        @csrf @if ($bill) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}">
        <div class="row">
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Vendor Details</h5><div class="row g-2">
                <div class="col-md-6"><label class="form-label" for="vendor_id">Vendor <span class="text-danger">*</span></label>
                    <select name="vendor_id" id="vendor_id" class="form-select" required><option value="">Select</option>@foreach ($vendors as $v)<option value="{{ $v->id }}" data-gst="{{ $v->gst_no }}" data-address="{{ implode(', ', array_filter([$v->address1, $v->address2, $v->city, $v->state, $v->pincode])) }}" @selected((string) old('vendor_id', $bill?->vendor_id) === (string) $v->id)>{{ $v->company_name ?: trim($v->first_name.' '.$v->last_name) }}</option>@endforeach</select></div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'gstin', 'x' => ['label' => 'Vendor GSTIN', 'type' => 'text', 'value' => $bill?->vendor_gstin]])</div>
                <div class="col-12"><label class="form-label" for="vendor-address">Vendor Address</label><textarea id="vendor-address" class="form-control" rows="2" readonly></textarea></div>
                @if ($branches)<div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'branch_id', 'x' => ['label' => 'Branch', 'type' => 'select', 'options' => $branches, 'value' => $row['branch_id'] ?? $defaultBranch]])</div>@endif
            </div></div></div></div>
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Bill Details</h5><div class="row g-2">
                <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'invoice_number', 'x' => ['label' => 'Vendor Invoice No.', 'type' => 'text', 'value' => $bill?->invoice_number, 'required' => true]])</div>
                @if ($requests->isNotEmpty())<div class="col-12">@include('crm.accounts.module._field', ['name' => 'purchase_request_id', 'x' => ['label' => 'Warehouse Purchase Request', 'type' => 'select', 'options' => $requests->mapWithKeys(fn ($q) => [$q->id => $q->pr_number.' · '.($q->product?->product_name ?? 'Item').' × '.$q->quantity.' · '.$q->statusLabel()])->all(), 'value' => $bill ? $requests->firstWhere('vendor_purchase_order_id', $bill->id)?->id : '', 'hint' => 'Links this bill to the order raised in the Warehouse panel.']])</div>@endif
                <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'po_number', 'x' => ['label' => 'PO No.', 'type' => 'text', 'value' => $bill?->po_number]])</div>
                <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'grn', 'x' => ['label' => 'GRN No.', 'type' => 'text', 'value' => $d['grn'] ?? '']])</div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'purchase_date', 'x' => ['label' => 'Purchase Date', 'type' => 'date', 'value' => $bill?->purchase_date ?? today()->toDateString(), 'max' => today()->toDateString(), 'required' => true]])</div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'due_date', 'x' => ['label' => 'Due Date', 'type' => 'date', 'value' => $bill?->po_amount_due_date ?? today()->toDateString(), 'required' => true]])</div>
                <div class="col-12">@include('crm.accounts.module._field', ['name' => 'attachment', 'x' => ['label' => 'Bill Attachment', 'type' => 'file', 'hint' => $bill?->invoice_pdf ? 'A file is already attached; a new one replaces it.' : 'PDF or image, up to 5 MB.']])</div>
            </div></div></div></div>
        </div>
        <div class="card"><div class="card-body"><h5 class="card-title">Products</h5>
            @include('crm.accounts.module._items', ['qtyStep' => 0.01, 'withUnit' => false, 'paidLabel' => 'Already Paid (₹)', 'rows' => $items->map(fn ($i) => ['product_id' => $i->product_id, 'description' => $i->description, 'quantity' => (float) $i->quantity, 'unit_price' => $i->unit_price, 'discount' => $i->discount_amount, 'tax_rate' => $i->tax_rate])->all()])
            <div class="form-text">The bill does not change stock. Stock is added when the goods are received (GRN) in the Warehouse panel.</div>
        </div></div>
        <div class="card"><div class="card-body"><h5 class="card-title">Payment Details</h5><div class="row g-2">
            <div class="col-md-3"><label class="form-label" for="advance">Already Paid (₹)</label><input type="number" step="0.01" min="0" name="advance" id="advance" data-paid class="form-control" value="{{ old('advance', $d['advance'] ?? '') }}">@error('advance')<div class="text-danger small">{{ $message }}</div>@enderror</div>
            <div class="col-md-3">@include('crm.accounts.module._field', ['name' => 'mode', 'x' => ['label' => 'Payment Mode', 'type' => 'select', 'options' => $modes, 'value' => $d['advance_mode'] ?? 'bank_transfer']])</div>
            <div class="col-md-3">@include('crm.accounts.module._field', ['name' => 'reference', 'x' => ['label' => 'UTR / Reference No.', 'type' => 'text', 'value' => $d['advance_reference'] ?? '']])</div>
            <div class="col-12 form-text">This payment is posted when the bill is approved. Later payments are added with Make Payment.</div>
        </div></div></div>
        <div class="d-flex gap-2 mb-4"><button name="save_as" value="submit" class="btn btn-primary">Submit for Approval</button><button name="save_as" value="draft" class="btn btn-outline-primary">Save Draft</button><a href="{{ $back }}" class="btn btn-light">Cancel</a></div>
    </form>
</div></div>
@endsection

@section('scripts')
<script>
    (function () {
        const v = document.getElementById('vendor_id'), gst = document.querySelector('[name=gstin]');
        const fill = overwrite => { const o = v.selectedOptions[0]; document.getElementById('vendor-address').value = o.dataset.address || ''; if (overwrite) gst.value = o.dataset.gst || ''; };
        v.addEventListener('change', () => fill(true)); fill(false);
    })();
</script>
@endsection
