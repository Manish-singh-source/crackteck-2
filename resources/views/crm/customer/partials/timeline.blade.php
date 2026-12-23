@php $tlTypes = \App\Services\CustomerTimelineService::TYPES; @endphp
{{-- Communication & interaction history: every touch-point with this customer in one list --}}
<div class="card" id="customer-timeline">
    <div class="card-header border-bottom-dashed d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h5 class="card-title mb-0">Communication &amp; Interaction History ({{ $timeline->count() }})</h5>
        <div class="d-flex flex-wrap gap-1">
            <button type="button" class="btn btn-sm btn-dark tl-filter" data-type="all">All</button>
            @foreach ($tlTypes as $key => [$label, $icon, $color])
                @php $n = $timeline->where('type', $key)->count(); @endphp
                <button type="button" class="btn btn-sm btn-outline-{{ $color }} tl-filter" data-type="{{ $key }}" @disabled($n === 0)>
                    <i class="mdi {{ $icon }}"></i> {{ $label }} ({{ $n }})
                </button>
            @endforeach
            @if (Route::has('call-logs.index'))
                <a href="{{ route('call-logs.index', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-primary ms-2"><i class="mdi mdi-phone-plus"></i> Log a Call</a>
            @endif
            @if (Route::has('complaints.create'))
                <a href="{{ route('complaints.create', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-outline-danger"><i class="mdi mdi-alert-plus-outline"></i> Register Complaint</a>
            @endif
        </div>
    </div>
    <div class="card-body" style="max-height: 520px; overflow-y: auto;">
        @forelse ($timeline as $e)
            @php [$label, $icon, $color] = $tlTypes[$e['type']]; @endphp
            <div class="d-flex gap-3 tl-item {{ ! $loop->last ? 'pb-3 mb-3 border-bottom' : '' }}" data-type="{{ $e['type'] }}">
                <span class="avatar-sm flex-shrink-0 rounded-circle bg-{{ $color }}-subtle text-{{ $color }} d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                    <i class="mdi {{ $icon }} fs-18"></i>
                </span>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between gap-2">
                        <div class="fw-semibold">
                            @if ($e['url'])<a href="{{ $e['url'] }}" class="text-reset">{{ $e['title'] }}</a>@else{{ $e['title'] }}@endif
                        </div>
                        <div class="small text-muted text-nowrap" title="{{ $e['at']->format('d M Y, h:i A') }}">{{ $e['at']->format('d M Y, h:i A') }}</div>
                    </div>
                    @if ($e['detail'])<div class="small text-muted" style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($e['detail'], 300) }}</div>@endif
                    <div class="small"><span class="badge bg-{{ $color }}-subtle text-{{ $color }}">{{ $label }}</span>@if ($e['by']) <span class="text-muted">· by {{ $e['by'] }}</span>@endif</div>
                </div>
            </div>
        @empty
            <div class="text-muted">No interactions recorded with this customer yet.</div>
        @endforelse
    </div>
</div>
<script>
    document.querySelectorAll('#customer-timeline .tl-filter').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var type = btn.dataset.type;
            document.querySelectorAll('#customer-timeline .tl-item').forEach(function (el) {
                el.classList.toggle('d-none', type !== 'all' && el.dataset.type !== type);
            });
            document.querySelectorAll('#customer-timeline .tl-filter').forEach(function (b) { b.classList.toggle('active', b === btn); });
        });
    });
</script>
