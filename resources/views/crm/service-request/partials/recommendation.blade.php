{{-- Engineer recommendation per device. Expects: $request (ServiceRequest with products) --}}
@if ($request->products->isNotEmpty())
<div class="card mt-3" id="engineer-recommendation">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0">Engineer Recommendation</h5>
    </div>
    <div class="card-body">
        @foreach ($request->products as $product)
            @php
                $bag = $errors->getBag("recommendation{$product->id}");
                $old = fn ($key) => $bag->any() ? old($key) : $product->$key; // old() belongs to the submitted device only
            @endphp
            <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <span class="fw-semibold">{{ $product->name }}</span>
                    <span class="badge bg-{{ $product->recommendation_type ? 'primary' : 'secondary' }}-subtle text-{{ $product->recommendation_type ? 'primary' : 'secondary' }} fw-semibold">{{ $product->recommendationLabel() ?? 'Not Recorded' }}</span>
                </div>
                @if ($product->recommendation_type)
                    @if ($product->recommendation)
                        <p class="mt-2 mb-1 text-break" style="white-space: pre-line">{{ $product->recommendation }}</p>
                    @endif
                    <div class="small text-muted">Recorded by {{ trim(($product->recommendedBy?->first_name ?? '').' '.($product->recommendedBy?->last_name ?? '')) ?: 'N/A' }} on {{ $product->recommendation_at?->format('d M Y, h:i A') ?? 'N/A' }}</div>
                @endif

                @canroute('service-request.recommendation')
                    <details class="mt-2" @if ($bag->any() || ! $product->recommendation_type) open @endif>
                        <summary class="small text-primary">{{ $product->recommendation_type ? 'Edit recommendation' : 'Add recommendation' }}</summary>
                        @if ($bag->any())
                            <div class="alert alert-danger py-2 mt-2 mb-0">{{ $bag->first() }}</div>
                        @endif
                        <form method="POST" action="{{ route('service-request.recommendation', [$request->id, $product->id]) }}" class="row g-2 mt-1">
                            @csrf
                            <div class="col-md-4">
                                <select name="recommendation_type" class="form-select" aria-label="Recommendation" required>
                                    <option value="">Select recommendation</option>
                                    @foreach (\App\Models\ServiceRequestProduct::RECOMMENDATIONS as $value => $text)
                                        <option value="{{ $value }}" @selected($old('recommendation_type') === $value)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <textarea name="recommendation" rows="2" maxlength="2000" class="form-control" aria-label="Details" placeholder="Details, e.g. replace the battery within 3 months">{{ $old('recommendation') }}</textarea>
                            </div>
                            <div class="col-12"><button class="btn btn-sm btn-primary">Save Recommendation</button></div>
                        </form>
                    </details>
                @endcanroute
            </div>
        @endforeach
    </div>
</div>
@endif