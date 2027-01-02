{{-- Automatic time log of the visit and the place the engineer started it --}}
@if ($sr->work_started_at || $sr->work_completed_at)
    @php
        $start = $sr->work_started_at ? \Carbon\Carbon::parse($sr->work_started_at) : null;
        $end = $sr->work_completed_at ? \Carbon\Carbon::parse($sr->work_completed_at) : null;
    @endphp
    <div class="card">
        <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Job Time Log</h5></div>
        <div class="card-body d-flex flex-wrap gap-4">
            <div><span class="text-muted d-block">Started</span>{{ $start?->format('d M Y, h:i A') ?? '—' }}</div>
            <div><span class="text-muted d-block">Completed</span>{{ $end?->format('d M Y, h:i A') ?? '—' }}</div>
            <div><span class="text-muted d-block">Time taken</span>{{ $start && $end ? $start->diffForHumans($end, \Carbon\CarbonInterface::DIFF_ABSOLUTE, false, 2) : '—' }}</div>
            <div>
                <span class="text-muted d-block">Start location</span>
                @if ($sr->start_latitude !== null)
                    <a href="https://maps.google.com/?q={{ $sr->start_latitude }},{{ $sr->start_longitude }}" target="_blank" rel="noopener">View on map</a>
                @else
                    Not shared
                @endif
            </div>
        </div>
    </div>
@endif
{{-- Customer sign-off taken on the engineer's phone --}}
@if ($sr->closure_signed_at)
    <div class="card">
        <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Customer Sign-off</h5></div>
        <div class="card-body d-flex flex-wrap gap-4 align-items-center">
            <div><span class="text-muted d-block">Signed by</span>{{ $sr->closure_signed_by }}</div>
            <div><span class="text-muted d-block">Signed on</span>{{ \Carbon\Carbon::parse($sr->closure_signed_at)->format('d M Y, h:i A') }}</div>
            <div><span class="text-muted d-block">Rating</span>{{ \App\Models\Feedback::where('service_id', $sr->id)->where('customer_id', $sr->customer_id)->value('rating') ?? '—' }} / 5</div>
            <div><span class="text-muted d-block">Final testing</span>{{ $sr->final_testing_done ? 'Done' : 'Not done' }}</div>
            <div><span class="text-muted d-block">Demonstration</span>{{ $sr->demo_done ? 'Done' : 'Not done' }}</div>
            <a href="{{ \App\Support\ApiMediaUrl::make($sr->closure_signature) }}" target="_blank" rel="noopener">
                <img src="{{ \App\Support\ApiMediaUrl::make($sr->closure_signature) }}" alt="Customer signature" style="height:60px;border:1px solid #ddd;background:#fff">
            </a>
        </div>
    </div>
@endif
