{{-- What the customer asked for while booking from the app. --}}
@if ($request->preferred_start_date || $request->preferred_time)
    <li class="list-group-item border-0 d-flex gap-3">
        <span class="fw-semibold">Customer prefers:</span>
        <span>{{ collect([$request->preferred_start_date ? \Carbon\Carbon::parse($request->preferred_start_date)->format('d M Y') : null, $request->preferred_time])->filter()->join(', ') }}</span>
    </li>
@endif
@if ($request->visit_mode)
    <li class="list-group-item border-0 d-flex gap-3">
        <span class="fw-semibold">Visit at:</span>
        <span>{{ ucfirst($request->visit_mode) }}</span>
    </li>
@endif
