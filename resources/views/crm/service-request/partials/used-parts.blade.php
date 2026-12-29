{{-- Parts used on this service, device by device, and what its engineers are still holding. Expects $request. --}}
@php
    $usedRows = $request->products->flatMap(fn ($device) => \App\Services\Warehouse\PartUsage::forDevice($device));
    $engineerIds = \App\Models\AssignedEngineer::where('service_request_id', $request->id)->pluck('engineer_id')
        ->merge(\App\Models\ServiceRequestProductRequestPart::where('request_id', $request->id)->pluck('engineer_id'))->filter()->unique()->values();
    $held = \App\Models\EngineerStock::with(['engineer', 'product', 'serials', 'requestPart.serviceRequest'])->whereIn('engineer_id', $engineerIds)->holding()->orderBy('engineer_id')->latest('id')->get();
    $staffName = fn ($staff) => trim($staff?->first_name.' '.$staff?->last_name) ?: '—';
@endphp
<div class="card mt-3">
    <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0"><i class="mdi mdi-wrench-check"></i> Parts Used in This Service</h5></div>
    <div class="card-body table-responsive">
        <table class="table table-sm table-bordered small mb-0 bg-white">
            <thead class="table-light"><tr><th>Used on</th><th>Device</th><th>Product used</th><th>Serial number</th><th>Qty</th><th>Engineer</th><th>Record</th></tr></thead>
            <tbody>
                @forelse ($usedRows as $row)
                    <tr>
                        <td class="text-nowrap">{{ $row['at']?->format('d M Y') ?? '—' }}</td>
                        <td>{{ $row['device']?->name ?? '—' }}</td>
                        <td>{{ $row['part']?->product_name ?? '—' }}</td>
                        <td>
                            {{ $row['serial']?->final_serial ?? '—' }}
                            @if ($row['serial']?->manual_serial && $row['serial']->manual_serial !== $row['serial']->final_serial)<div class="text-muted">Mfr: {{ $row['serial']->manual_serial }}</div>@endif
                        </td>
                        <td>{{ $row['quantity'] }}</td>
                        <td>{{ $staffName($row['engineer']) }}</td>
                        <td><span class="badge {{ $row['ok'] ? 'bg-success' : 'bg-warning text-dark' }}">{{ $row['record'] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted text-center">No product has been used in this service yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card mt-3">
    <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0"><i class="mdi mdi-briefcase-outline"></i> Parts Held by the Engineer</h5></div>
    <div class="card-body table-responsive">
        <p class="small text-muted mb-2">Everything the engineer(s) of this service still have with them, including parts issued for other services.</p>
        <table class="table table-sm table-bordered small mb-0 bg-white">
            <thead class="table-light"><tr><th>Engineer</th><th>Product</th><th>Holding</th><th>Serial numbers</th><th>Issued on</th><th>Issued for</th></tr></thead>
            <tbody>
                @forelse ($held as $stock)
                    <tr>
                        <td>{{ $staffName($stock->engineer) }}</td>
                        <td>{{ $stock->product?->product_name ?? '—' }}</td>
                        <td>{{ $stock->held() }}</td>
                        <td>{{ $stock->serials->map->final_serial->implode(', ') ?: '—' }}</td>
                        <td class="text-nowrap">{{ $stock->issue_date ? \Illuminate\Support\Carbon::parse($stock->issue_date)->format('d M Y') : '—' }}</td>
                        <td>
                            @if ((int) $stock->requestPart?->request_id === (int) $request->id)
                                <span class="badge bg-primary">This service</span>
                            @else
                                {{ $stock->requestPart?->serviceRequest?->request_id ?? 'Stock to carry' }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted text-center">The engineer is not holding any parts.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
