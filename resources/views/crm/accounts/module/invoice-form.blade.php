@extends('crm.layouts.master')

@php($d = $record?->data ?? [])
@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center"><h4 class="fs-18 fw-semibold m-0">{{ $invoice ? 'Edit Draft '.$invoice->invoice_number : 'Create Invoice' }}</h4></div>
    @include('crm.accounts.module._top')
    <form method="POST" action="{{ $invoice ? route('accounts.invoices.update', $invoice->id) : route('accounts.invoices.store') }}" enctype="multipart/form-data">
        @csrf @if ($invoice) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}">
        <div class="row">
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Customer Details</h5><div class="row g-2">
                <div class="col-md-8"><label class="form-label" for="customer_id">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" id="customer_id" class="form-select" required><option value="">Select</option>@foreach ($customers as $c)<option value="{{ $c->id }}" data-phone="{{ $c->phone }}" data-gst="{{ $c->gst_no }}" data-address="{{ implode(', ', array_filter([$c->address1, $c->address2, $c->city, $c->state, $c->pincode])) }}" @selected((string) old('customer_id', $invoice?->customer_id) === (string) $c->id)>{{ trim($c->first_name.' '.$c->last_name) }}{{ $c->phone ? ' · '.$c->phone : '' }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label" for="phone">Phone</label><input id="phone" class="form-control" readonly></div>
                <div class="col-12">@include('crm.accounts.module._field', ['name' => 'billing_address', 'x' => ['label' => 'Billing Address', 'type' => 'textarea', 'value' => $d['billing_address'] ?? '']])</div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'gstin', 'x' => ['label' => 'GSTIN', 'type' => 'text', 'value' => $d['gstin'] ?? '']])</div>
                @if ($branches)<div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'branch_id', 'x' => ['label' => 'Branch', 'type' => 'select', 'options' => $branches, 'value' => $record?->branch_id ?? $defaultBranch]])</div>@endif
            </div></div></div></div>
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Invoice Details</h5><div class="row g-2">
                <div class="col-md-6"><label class="form-label" for="number">Invoice Number</label><input id="number" class="form-control" readonly value="{{ $invoice?->invoice_number ?? 'Given automatically' }}"></div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'kind', 'x' => ['label' => 'Invoice Type', 'type' => 'select', 'options' => $kinds, 'value' => $record?->category ?? 'Product', 'required' => true]])</div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'invoice_date', 'x' => ['label' => 'Invoice Date', 'type' => 'date', 'value' => $invoice?->invoice_date ?? today()->toDateString(), 'max' => today()->toDateString(), 'required' => true]])</div>
                <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'due_date', 'x' => ['label' => 'Due Date', 'type' => 'date', 'value' => $invoice?->due_date ?? today()->toDateString(), 'required' => true]])</div>
            </div></div></div></div>
        </div>
        <div class="card"><div class="card-body"><h5 class="card-title">Items</h5>
            @include('crm.accounts.module._items', ['qtyStep' => 1, 'withUnit' => true, 'paidLabel' => 'Received (₹)', 'rows' => $invoice?->items->map(fn ($i) => ['product_id' => $i->product_id, 'description' => $i->item_description, 'quantity' => $i->quantity, 'unit' => $i->unit, 'warehouse_id' => $i->warehouse_id, 'serials' => \App\Models\ProductSerial::whereIn('id', \App\Services\Warehouse\InvoiceStock::serialIds($i))->pluck('auto_generated_serial')->implode("\n"), 'unit_price' => $i->unit_price, 'discount' => $i->discount_amount, 'tax_rate' => $i->tax_rate])->all()])
            <div class="form-text">Generating the invoice reserves the chosen units. Stock goes down when they are dispatched. A draft reserves nothing.</div>
        </div></div>
        <div class="row">
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Payment Details</h5><div class="row g-2">
                <div class="col-md-4"><label class="form-label" for="received">Amount Received (₹)</label><input type="number" step="0.01" min="0" name="received" id="received" data-paid class="form-control" value="{{ old('received') }}">@error('received')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'mode', 'x' => ['label' => 'Payment Mode', 'type' => 'select', 'options' => $modes, 'value' => 'cash']])</div>
                <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'reference', 'x' => ['label' => 'Reference No.', 'type' => 'text']])</div>
                <div class="col-12 form-text">The payment is recorded when the invoice is generated. A draft keeps no payment.</div>
            </div></div></div></div>
            <div class="col-lg-6"><div class="card"><div class="card-body"><h5 class="card-title">Notes and Attachments</h5>
                <div class="mb-2">@include('crm.accounts.module._field', ['name' => 'notes', 'x' => ['label' => 'Notes', 'type' => 'textarea', 'maxlength' => 2000, 'value' => $invoice?->notes]])</div>
                <div class="mb-2">@include('crm.accounts.module._field', ['name' => 'terms', 'x' => ['label' => 'Terms', 'type' => 'textarea', 'maxlength' => 2000, 'value' => $d['terms'] ?? '']])</div>
                <label class="form-label" for="attachments">Attachments</label><input type="file" id="attachments" name="attachments[]" multiple class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"><div class="form-text">Up to 5 files, 5 MB each.</div>
            </div></div></div>
        </div>
        <div class="d-flex gap-2 mb-4"><button name="save_as" value="issue" class="btn btn-primary">Generate Invoice</button><button name="save_as" value="draft" class="btn btn-outline-primary">Save Draft</button><a href="{{ $back }}" class="btn btn-light">Cancel</a></div>
    </form>
</div></div>
@endsection

@section('scripts')
<script>
    (function () {
        const c = document.getElementById('customer_id'), address = document.querySelector('[name=billing_address]'), gst = document.querySelector('[name=gstin]');
        const fill = overwrite => { const o = c.selectedOptions[0]; document.getElementById('phone').value = o.dataset.phone || ''; if (overwrite) { address.value = o.dataset.address || ''; gst.value = o.dataset.gst || ''; } };
        c.addEventListener('change', () => fill(true)); fill(false);
    })();
</script>
@endsection
