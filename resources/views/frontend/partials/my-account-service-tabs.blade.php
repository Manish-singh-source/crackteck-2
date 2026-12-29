{{-- Service type tabs. Expects $type, $typeCounts and $tabRoute (the page the tabs stay on). --}}
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route($tabRoute) }}" class="btn btn-sm {{ $type === null ? 'btn-danger text-white' : 'btn-outline-secondary' }}">All</a>
    @foreach (\App\Http\Controllers\MyAccountServiceRequestController::TYPES as $key => $label)
        <a href="{{ route($tabRoute, ['type' => $key]) }}" class="btn btn-sm {{ $type === $key ? 'btn-danger text-white' : 'btn-outline-secondary' }}">
            {{ $label }}@if ($typeCounts->get($key)) ({{ $typeCounts->get($key) }})@endif
        </a>
    @endforeach
</div>
