<div class="card" id="case-history">
    <div class="card-header border-bottom-dashed">
        <h5 class="card-title mb-0"><i class="mdi mdi-history"></i> Case History ({{ $caseHistory->count() }})</h5>
    </div>
    <div class="card-body" style="max-height: 520px; overflow-y: auto;">
        <ul class="list-unstyled mb-0">
            @forelse ($caseHistory as $event)
                <li class="border-start border-2 ps-3 pb-3">
                    <div class="d-flex justify-content-between flex-wrap gap-1">
                        <span class="fw-semibold">{{ $event['title'] }}</span>
                        <small class="text-muted">{{ $event['at']->format('d M Y, h:i A') }}</small>
                    </div>
                    @if ($event['detail'] !== '')
                        <div class="small">{{ $event['detail'] }}</div>
                    @endif
                    @if ($event['by'])
                        <small class="text-muted">By {{ $event['by'] }}</small>
                    @endif
                </li>
            @empty
                <li class="text-muted">No history recorded for this case.</li>
            @endforelse
        </ul>
    </div>
</div>
