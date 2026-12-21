@extends('crm/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">Edit Manual Invoice ({{ $invoice->invoice_number }})</h4>
        <div>
            <a href="{{ route('sales.show', $invoice->id) }}" class="btn btn-outline-primary">Back to Invoice</a>
            <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary">Invoice List</a>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('sales.update', $invoice->id) }}" id="invoiceForm">
        @csrf
        @method('PUT')
        <div class="card mb-3"><div class="card-header"><h5 class="mb-0">Invoice Details</h5></div><div class="card-body"><div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Customer *</label>
                <select name="customer_id" class="form-select" required>
                    <option value="">Select customer</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id', $invoice->customer_id) === (string) $customer->id)>{{ $customer->first_name }} {{ $customer->last_name }} — {{ $customer->email }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Invoice Date *</label><input type="date" name="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date) }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Due Date *</label><input type="date" name="due_date" value="{{ old('due_date', $invoice->due_date) }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Discount</label><input type="number" step="0.01" min="0" name="discount_amount" value="{{ old('discount_amount', $invoice->discount_amount ?? 0) }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Tax Amount</label><input type="number" step="0.01" min="0" name="tax_amount" value="{{ old('tax_amount', $invoice->tax_amount ?? 0) }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Paid Amount</label><input type="number" step="0.01" min="0" name="paid_amount" value="{{ old('paid_amount', $invoice->paid_amount ?? 0) }}" class="form-control"></div>
            <div class="col-md-4">
                <label class="form-label">Save As *</label>
                @php
                    $selectedStatus = old('status', $invoice->status === 'draft' ? 'draft' : 'issued');
                @endphp
                <select name="status" class="form-select" required>
                    <option value="draft" @selected($selectedStatus === 'draft')>Draft</option>
                    <option value="issued" @selected($selectedStatus === 'issued')>Issue Invoice & Deduct Stock</option>
                </select>
            </div>
            <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2">{{ old('notes', $invoice->notes) }}</textarea></div>
        </div></div></div>
        <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Invoice Items</h5><button type="button" class="btn btn-sm btn-primary" id="addItem">Add Item</button></div><div class="card-body"><div id="items">
            @php
                $oldDescriptions = old('item_description');
                $rows = is_array($oldDescriptions)
                    ? collect($oldDescriptions)->map(fn ($desc, $i) => [
                        'product_id' => old("product_id.$i"),
                        'item_description' => $desc,
                        'quantity' => old("quantity.$i", 1),
                        'unit_price' => old("unit_price.$i", 0),
                        'tax_rate' => old("tax_rate.$i", 0),
                    ])
                    : ($invoice->items->isNotEmpty()
                        ? $invoice->items->map(fn ($item) => [
                            'product_id' => $item->product_id,
                            'item_description' => $item->item_description,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unit_price,
                            'tax_rate' => $item->tax_rate ?? 0,
                        ])
                        : collect([['product_id' => null, 'item_description' => '', 'quantity' => 1, 'unit_price' => 0, 'tax_rate' => 0]]));
            @endphp
            @foreach($rows as $row)
                <div class="item-row row g-2 align-items-end mb-2">
                    <div class="col-md-3">
                        <label class="form-label">Product</label>
                        <select name="product_id[]" class="form-select">
                            <option value="">Service / Other</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" data-price="{{ $product->selling_price ?? $product->final_price ?? 0 }}" @selected((string) $row['product_id'] === (string) $product->id)>{{ $product->product_name }} (Stock: {{ $product->stock_quantity }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3"><label class="form-label">Description *</label><input name="item_description[]" value="{{ $row['item_description'] }}" class="form-control" required></div>
                    <div class="col-md-2"><label class="form-label">Qty *</label><input type="number" name="quantity[]" min="1" value="{{ $row['quantity'] }}" class="form-control" required></div>
                    <div class="col-md-2"><label class="form-label">Unit Price *</label><input type="number" step="0.01" name="unit_price[]" min="0" value="{{ $row['unit_price'] }}" class="form-control" required></div>
                    <div class="col-md-1"><label class="form-label">Tax %</label><input type="number" step="0.01" name="tax_rate[]" min="0" value="{{ $row['tax_rate'] }}" class="form-control"></div>
                    <div class="col-md-1"><button type="button" class="btn btn-outline-danger remove-item">×</button></div>
                </div>
            @endforeach
        </div></div></div>
        <div class="text-end"><button class="btn btn-success btn-lg">Update Invoice</button></div>
    </form>
</div></div>
<script>
const itemContainer = document.getElementById('items');
document.getElementById('addItem').addEventListener('click', () => {
    const row = itemContainer.querySelector('.item-row').cloneNode(true);
    row.querySelectorAll('input').forEach(input => input.value = input.name.includes('quantity') ? 1 : 0);
    row.querySelector('input[name="item_description[]"]').value = '';
    row.querySelector('select').value = '';
    itemContainer.appendChild(row);
});
itemContainer.addEventListener('click', event => {
    if (event.target.classList.contains('remove-item') && itemContainer.querySelectorAll('.item-row').length > 1) event.target.closest('.item-row').remove();
});
itemContainer.addEventListener('change', event => {
    if (event.target.matches('select[name="product_id[]"]')) {
        const price = event.target.selectedOptions[0]?.dataset.price;
        if (price) event.target.closest('.item-row').querySelector('input[name="unit_price[]"]').value = price;
        if (event.target.value) event.target.closest('.item-row').querySelector('input[name="item_description[]"]').value = event.target.selectedOptions[0].text.split(' (Stock:')[0];
    }
});
</script>
@endsection
