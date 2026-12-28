{{-- Round 5 rows 75 / 76: device intake (photos, condition, accessories) and pickup slip, per pickup --}}
@php $intakePickups = $pickups->whereIn('status', \App\Models\ServiceRequestProductPickup::COLLECTED); @endphp
@if ($intakePickups->isNotEmpty())
    <div class="mt-3">
        <h6 class="fw-semibold"><i class="mdi mdi-camera"></i> Device intake</h6>
        @if (($showErrors ?? true) && $errors->hasAny(['photos', 'photos.*', 'condition_notes', 'accessories']))
            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
        @endif
        @foreach ($intakePickups as $ip)
            <div class="border rounded p-2 mb-2">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                    <div>
                        <strong>{{ $ip->serviceRequestProduct->name ?? 'Device' }}</strong>
                        @if ($ip->walk_in)<span class="badge bg-info-subtle text-info ms-1">Walk-in</span>@endif
                        @if ($ip->slip_number)<span class="badge bg-light text-dark ms-1">Slip {{ $ip->slip_number }}</span>@endif
                        <div class="small text-muted">
                            Picked {{ $ip->picked_at?->format('d M Y, h:i A') ?? '—' }} · Received {{ $ip->received_at?->format('d M Y, h:i A') ?? '—' }}
                        </div>
                    </div>
                    @canroute('service-request.pickup-slip')
                        <a href="{{ route('service-request.pickup-slip', $ip->id) }}" target="_blank" class="btn btn-sm btn-outline-dark"><i class="mdi mdi-printer"></i> Pickup slip</a>
                    @endcanroute
                </div>
                <div class="row g-2 mt-1 small">
                    <div class="col-md-6"><span class="text-muted">Condition:</span> {{ $ip->condition_notes ?: 'Not recorded' }}</div>
                    <div class="col-md-6"><span class="text-muted">Accessories:</span> {{ $ip->accessories ?: 'None recorded' }}</div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    @forelse ($ip->pickup_photos ?? [] as $photo)
                        <a href="{{ \App\Support\ApiMediaUrl::make($photo) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($photo) }}" alt="Pickup photo" style="width:72px;height:72px;object-fit:cover" class="rounded border"></a>
                    @empty
                        <span class="small text-muted">No pickup photos yet.</span>
                    @endforelse
                </div>
                @canroute('service-request.pickup-photos')
                    <details class="mt-2">
                        <summary class="small text-primary" style="cursor:pointer">Add photos / update condition</summary>
                        <form method="POST" action="{{ route('service-request.pickup-photos', $ip->id) }}" enctype="multipart/form-data" class="row g-2 mt-1">
                            @csrf
                            <div class="col-md-4"><input type="file" name="photos[]" accept="image/*" multiple class="form-control form-control-sm"></div>
                            <div class="col-md-4"><input name="condition_notes" class="form-control form-control-sm" maxlength="2000" value="{{ $ip->condition_notes }}" placeholder="Condition (scratches, dents, display…)"></div>
                            <div class="col-md-3"><input name="accessories" class="form-control form-control-sm" maxlength="1000" value="{{ $ip->accessories }}" placeholder="Charger, bag, cable…"></div>
                            <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                        </form>
                    </details>
                @endcanroute
            </div>
        @endforeach
    </div>
@endif
