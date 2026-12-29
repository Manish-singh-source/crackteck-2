{{-- Product and serial numbers of one diagnosis line. Expects $item and $product (the device). --}}
@php
    $partId = (int) ($item['part_id'] ?? 0);
    $partProduct = $partId ? \App\Models\Product::find($partId) : null;
@endphp
@if (! $partProduct)
    <span class="text-muted">—</span>
@else
    @php
        $partRequest = \App\Models\ServiceRequestProductRequestPart::where('request_id', $product->service_requests_id)->where('product_id', $product->id)->where('part_id', $partId)->latest('id')->first();
        $used = \App\Services\Warehouse\PartUsage::forDevice($product)->filter(fn ($row) => (int) $row['part']?->id === $partId);
        $usedSerials = $used->map(fn ($row) => $row['serial']?->final_serial)->filter()->implode(', ');
        $issuedSerials = collect($partRequest?->issued_serials)->pluck('serial')->filter()->implode(', ');
    @endphp
    <div class="fw-semibold">{{ $partProduct->product_name }} × {{ $item['quantity'] ?? 1 }}</div>
    @if ($used->isNotEmpty())
        <div>Used: {{ $used->sum('quantity') }}</div>
        <div>Serial no: {{ $usedSerials ?: 'not recorded' }}</div>
    @else
        <div class="text-muted">{{ $partRequest ? 'Not used yet ('.ucwords(str_replace('_', ' ', $partRequest->status)).')' : 'No part request' }}</div>
        @if ($issuedSerials)<div>Issued serial no: {{ $issuedSerials }}</div>@endif
    @endif
@endif
