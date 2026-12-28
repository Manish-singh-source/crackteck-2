{{-- Earlier repairs of this same device (same customer; matched on MAC / SKU / model no.). Expects $product. --}}
@php $deviceHistory = $product->repairHistory(); @endphp
<details class="mt-2 mb-2 device-history" @if ($deviceHistory->isNotEmpty()) open @endif>
    <summary class="small fw-semibold">
        <i class="mdi mdi-history"></i> Device repair history
        <span class="badge {{ $deviceHistory->isNotEmpty() ? 'bg-warning text-dark' : 'bg-light text-muted border' }}">{{ $deviceHistory->count() }} earlier {{ \Illuminate\Support\Str::plural('visit', $deviceHistory->count()) }}</span>
    </summary>
    @if ($deviceHistory->isEmpty())
        <div class="small text-muted mt-1">No earlier service or repair recorded for this device.</div>
    @else
        <div class="table-responsive mt-1">
            <table class="table table-sm table-bordered small mb-0 bg-white">
                <thead class="table-light"><tr><th>Date</th><th>Case</th><th>Status</th><th>Work performed</th><th>Parts used</th><th>Repair estimate</th></tr></thead>
                <tbody>
                    @foreach ($deviceHistory as $h)
                        @php $sr = $h->serviceRequest; @endphp
                        <tr>
                            <td class="text-nowrap">{{ $h->created_at?->format('d M Y') }}</td>
                            <td class="text-nowrap">
                                @if ($sr)
                                    <a href="{{ $sr->service_type === 'amc' ? route('service-request.view-amc-service-request', $sr->id) : route('service-request.view-quick-service-request', $sr->id) }}">#{{ $sr->request_id }}</a>
                                    <div class="text-muted">{{ ucwords(str_replace('_', ' ', $sr->service_type)) }}</div>
                                @endif
                            </td>
                            <td>{{ ucwords(str_replace('_', ' ', $h->status)) }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($h->work_performed ?: '—', 160) }}</td>
                            <td>
                                @forelse ($h->history_parts as $part)
                                    <div>{{ $part->product->product_name ?? 'Part #'.$part->part_id }} × {{ $part->used_quantity ?: $part->requested_quantity }}</div>
                                @empty
                                    —
                                @endforelse
                                @foreach ($h->history_estimates as $est)
                                    @foreach ($est->partLines() as $line)<div>{{ $line['description'] }} × {{ $line['quantity'] }}</div>@endforeach
                                @endforeach
                            </td>
                            <td>
                                @forelse ($h->history_estimates as $est)
                                    <div>{{ $est->estimate_number }} · ₹{{ number_format($est->grand_total, 2) }}@if ($est->qc_status) · QC {{ $est->qc_status }}@if ($est->qc_failed_count) (failed {{ $est->qc_failed_count }}×)@endif @endif</div>
                                @empty
                                    —
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</details>
