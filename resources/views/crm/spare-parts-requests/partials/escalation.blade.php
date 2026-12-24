{{-- Row 95: the part is not in stock -> escalate to purchase. --}}
@php
    $catalogId = $part->part_id;
    $shortBy = $catalogId ? max(0, (int) $part->requested_quantity - (int) \App\Models\Product::whereKey($catalogId)->value('stock_quantity')) : 0;
    $purchaseRequests = \App\Models\PurchaseRequest::with('requester')->where('request_part_id', $part->id)->latest('id')->get();
@endphp
@if ($catalogId && ($shortBy > 0 || $purchaseRequests->isNotEmpty()) && ! $part->issued_at)
<div class="card mt-3 border-warning" id="purchaseEscalation">
    <div class="card-header bg-warning-subtle border-bottom-dashed">
        <h5 class="card-title mb-0"><i class="mdi mdi-cart-arrow-up"></i> Purchase escalation</h5>
    </div>
    <div class="card-body">
        @if ($shortBy > 0)
            <p class="small mb-2 text-danger">Not enough stock: short by <strong>{{ $shortBy }}</strong> unit(s). Escalate to purchase so procurement orders it.</p>
        @endif
        @foreach ($purchaseRequests as $pr)
            <div class="border rounded p-2 mb-2 small">
                <div class="d-flex justify-content-between"><strong>{{ $pr->pr_number }}</strong><span class="badge bg-{{ $pr->statusColor() }}">{{ $pr->statusLabel() }}</span></div>
                {{ $pr->quantity }} unit(s) · {{ ucfirst($pr->priority) }} · raised {{ $pr->created_at->format('d M Y') }} by {{ $pr->requester?->first_name ?? '—' }}
                @if ($pr->expected_date)<div>Expected: {{ $pr->expected_date->format('d M Y') }}</div>@endif
                @canroute('purchase-requests.index')<a href="{{ route('purchase-requests.index', ['q' => $pr->pr_number]) }}">Track</a>@endcanroute
            </div>
        @endforeach
        @if ($shortBy > 0 && ! $purchaseRequests->whereIn('status', ['open', 'ordered'])->count())
            @canroute('purchase-requests.store')
            <form method="POST" action="{{ route('purchase-requests.store') }}" class="row g-2 small">
                @csrf
                <input type="hidden" name="request_part_id" value="{{ $part->id }}">
                <input type="hidden" name="product_id" value="{{ $catalogId }}">
                <div class="col-4"><label class="form-label mb-0">Quantity</label><input type="number" name="quantity" min="1" value="{{ $shortBy }}" class="form-control form-control-sm" required></div>
                <div class="col-4"><label class="form-label mb-0">Priority</label><select name="priority" class="form-select form-select-sm"><option value="urgent">Urgent</option><option value="normal">Normal</option></select></div>
                <div class="col-4"><label class="form-label mb-0">Needed by</label><input type="date" name="expected_date" class="form-control form-control-sm"></div>
                <div class="col-12"><input name="reason" class="form-control form-control-sm" maxlength="1000" value="Needed for spare part request #{{ $part->id }} (case {{ $part->serviceRequest?->request_id ?? $part->request_id }})"></div>
                <div class="col-12"><button class="btn btn-sm btn-warning w-100"><i class="mdi mdi-arrow-up-bold"></i> Escalate to purchase</button></div>
            </form>
            @endcanroute
        @endif
    </div>
</div>
@endif
