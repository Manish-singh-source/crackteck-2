{{-- Catalogue settings of the product. Stock itself only changes through GRN, transfers, issues and adjustments. --}}
@php $p = $product ?? null; @endphp
<div class="mb-3">@include('components.form.select', ['label' => 'Unit', 'name' => 'unit', 'required' => true, 'options' => array_combine(\App\Models\Product::UNITS, \App\Models\Product::UNITS), 'model' => $p, 'value' => 'Piece'])</div>
<div class="mb-3">@include('components.form.select', ['label' => 'Product Type', 'name' => 'product_type', 'required' => true, 'options' => ['' => '--Select--'] + \App\Models\Product::TYPES, 'model' => $p])
    <div class="form-text">Serialized: every unit has its own serial number. The type cannot be changed once there is stock.</div></div>
<div class="mb-3">@include('components.form.select', ['label' => 'Manufacturer Serial Required', 'name' => 'manufacturer_serial_required', 'options' => ['0' => 'No', '1' => 'Yes'], 'model' => $p ? (object) ['manufacturer_serial_required' => (int) $p->manufacturer_serial_required] : null, 'value' => '0'])
    <div class="form-text">Yes: a GRN needs the manufacturer serial of every unit. The SRB serial is always created.</div></div>
<div class="mb-3">@include('components.form.input', ['label' => 'Minimum Stock Alert', 'name' => 'min_stock_alert', 'type' => 'number', 'attributes' => 'min="0"', 'placeholder' => 'Empty = '.\App\Models\Product::LOW_STOCK_THRESHOLD, 'model' => $p])</div>
<div class="mb-3">@include('components.form.input', ['label' => 'Reorder Quantity', 'name' => 'reorder_quantity', 'type' => 'number', 'attributes' => 'min="1"', 'placeholder' => 'Units to buy when stock is low', 'model' => $p])</div>
@if ($p)<div class="form-text">Current stock: <strong>{{ (int) $p->stock_quantity }}</strong>. It changes through a GRN, transfer, issue or stock adjustment, not here.</div>
@else<div class="form-text">A new product starts with no stock. Receive stock with a GRN after the purchase.</div>@endif
