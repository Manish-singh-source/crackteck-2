{{-- One warranty per product. The text shown on the website and used by Warranty Master is made from it. --}}
@php $p = $product ?? null; @endphp
<div class="col-xl-4 col-lg-4"><div class="mb-3">@include('components.form.select', ['label' => 'Warranty Type', 'name' => 'warranty_type', 'options' => ['' => '-- Select --'] + \App\Models\Product::WARRANTY_TYPES, 'model' => $p])</div></div>
<div class="col-xl-4 col-lg-4"><div class="mb-3">@include('components.form.input', ['label' => 'Warranty Duration', 'name' => 'warranty_duration', 'type' => 'number', 'attributes' => 'min="1" max="240"', 'placeholder' => 'e.g. 12', 'model' => $p])</div></div>
<div class="col-xl-4 col-lg-4"><div class="mb-3">@include('components.form.select', ['label' => 'Unit of Duration', 'name' => 'warranty_unit', 'options' => \App\Models\Product::WARRANTY_UNITS, 'model' => $p, 'value' => 'months'])</div></div>
@if ($p && ! $p->warranty_type && ($p->company_warranty || $p->brand_warranty))
    <div class="col-12"><div class="form-text mt-0">Entered earlier: company warranty {{ $p->company_warranty ?: 'none' }}, brand warranty {{ $p->brand_warranty ?: 'none' }}. It stays in use until a warranty type is chosen.</div></div>
@endif
