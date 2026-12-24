{{-- Rows 90, 91: why the engineer needs the part, photos of the fault, and stock per warehouse. --}}
<li class="list-group-item border-0">
    <span class="fw-semibold d-block">Justification:</span>
    @if ($part->justification)
        <span class="small">{{ $part->justification }}</span>
    @else
        <span class="small text-muted">None given.</span>
    @endif
</li>
<li class="list-group-item border-0">
    <span class="fw-semibold d-block">Request photos:</span>
    @forelse ((array) $part->request_photos as $photo)
        <a href="{{ \App\Support\ApiMediaUrl::make($photo) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($photo) }}" alt="Request photo" class="rounded border me-1 mb-1" style="height:70px;width:70px;object-fit:cover"></a>
    @empty
        <span class="small text-muted">No photos attached.</span>
    @endforelse
</li>
@if ($part->product)
    @php $perWh = \App\Models\WarehouseStock::with('warehouse.branch')->where('product_id', $part->part_id ?: $part->product->id)->get(); @endphp
    <li class="list-group-item border-0">
        <span class="fw-semibold d-block">Stock by warehouse:</span>
        @forelse ($perWh as $ws)
            <span class="badge bg-light text-dark border">{{ $ws->warehouse?->name }}{{ $ws->warehouse?->branch ? ' · '.$ws->warehouse->branch->name : '' }}: {{ $ws->quantity }}</span>
        @empty
            <span class="small text-muted">No warehouse stock.</span>
        @endforelse
    </li>
@endif
