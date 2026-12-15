@extends('crm/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center"><h4 class="fs-18 fw-semibold m-0">Create Manual Invoice</h4><a href="{{ route('sales.index') }}" class="btn btn-outline-secondary">Invoice List</a></div>
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('sales.store') }}" id="invoiceForm">@csrf
        <div class="card mb-3"><div class="card-header"><h5 class="mb-0">Invoice Details</h5></div><div class="card-body"><div class="row g-3">
            <div class="col-md-4"><label class="form-label">Customer *</label><select name="customer_id" class="form-select" required><option value="">Select customer</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->first_name }} {{ $customer->last_name }} — {{ $customer->email }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Invoice Number</label><input name="invoice_number" class="form-control" placeholder="Auto-generated if blank"></div>
            <div class="col-md-4"><label class="form-label">Invoice Date *</label><input type="date" name="invoice_date" value="{{ now()->toDateString() }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Due Date *</label><input type="date" name="due_date" value="{{ now()->addDays(7)->toDateString() }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Discount</label><input type="number" step="0.01" min="0" name="discount_amount" value="0" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Tax Amount</label><input type="number" step="0.01" min="0" name="tax_amount" value="0" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Paid Amount</label><input type="number" step="0.01" min="0" name="paid_amount" value="0" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Save As *</label><select name="status" class="form-select" required><option value="draft">Draft</option><option value="issued">Issue Invoice & Deduct Stock</option></select></div>
            <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div></div></div>
        <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Invoice Items</h5><button type="button" class="btn btn-sm btn-primary" id="addItem">Add Item</button></div><div class="card-body"><div id="items">
            <div class="item-row row g-2 align-items-end mb-2">
                <div class="col-md-3"><label class="form-label">Product</label><select name="product_id[]" class="form-select"><option value="">Service / Other</option>@foreach($products as $product)<option value="{{ $product->id }}" data-price="{{ $product->selling_price ?? $product->final_price ?? 0 }}">{{ $product->product_name }} (Stock: {{ $product->stock_quantity }})</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label">Description *</label><input name="item_description[]" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Qty *</label><input type="number" name="quantity[]" min="1" value="1" class="form-control" required></div>
                <div class="col-md-2"><label class="form-label">Unit Price *</label><input type="number" step="0.01" name="unit_price[]" min="0" value="0" class="form-control" required></div>
                <div class="col-md-1"><label class="form-label">Tax %</label><input type="number" step="0.01" name="tax_rate[]" min="0" value="0" class="form-control"></div>
                <div class="col-md-1"><button type="button" class="btn btn-outline-danger remove-item">×</button></div>
            </div>
        </div></div></div>
        <div class="text-end"><button class="btn btn-success btn-lg">Save Invoice</button></div>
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
