@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Transfer {{ $transfer->transfer_number }} <span class="badge bg-{{ $transfer->statusColor() }} align-middle">{{ $transfer->statusLabel() }}</span></h4>
            <p class="text-muted mb-0 fs-13">{{ $transfer->transfer_type === 'branch' ? 'Between branches' : 'Between warehouses of the same branch' }}</p>
        </div>
        <a href="{{ route('stock-transfers.index') }}" class="btn btn-light btn-sm">All transfers</a>
    </div>

    @include('crm.partials.flash')

    <div class="row">
        <div class="col-lg-8">
            <div class="card"><div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-6"><div class="small text-muted">From</div><div class="fw-semibold">{{ $transfer->fromWarehouse?->name }}</div><div class="small">{{ $transfer->fromWarehouse?->branch?->name ?? 'No branch' }}</div></div>
                    <div class="col-md-6"><div class="small text-muted">To</div><div class="fw-semibold">{{ $transfer->toWarehouse?->name }}</div><div class="small">{{ $transfer->toWarehouse?->branch?->name ?? 'No branch' }}</div></div>
                </div>
                @if ($transfer->notes)<p class="small"><strong>Notes:</strong> {{ $transfer->notes }}</p>@endif

                @php $canDispatch = $transfer->status === 'approved'; @endphp
                @if ($canDispatch)<form method="POST" action="{{ route('stock-transfers.dispatch', $transfer->id) }}">@csrf @endif
                <table class="table table-sm align-middle">
                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Now at source</th><th>Serials</th></tr></thead>
                    <tbody>
                    @foreach ($transfer->items as $item)
                        <tr>
                            <td>{{ $item->product?->product_name }} <small class="text-muted">{{ $item->product?->sku }}</small></td>
                            <td class="text-end fw-semibold">{{ $item->quantity }}</td>
                            <td class="text-end">{{ \App\Services\BranchStockService::quantity($item->product_id, $transfer->from_warehouse_id) }}</td>
                            <td style="min-width:280px">
                                @if ($item->serial_ids)
                                    @foreach ($item->serial_ids as $sid)<span class="badge bg-light text-dark border">{{ $serials[$sid]->manual_serial ?? $serials[$sid]->auto_generated_serial ?? '#'.$sid }}</span> @endforeach
                                @elseif (isset($tracked[$item->product_id]))
                                    @if ($canDispatch)
                                        <textarea name="serials[{{ $item->id }}]" class="form-control form-control-sm" rows="2" placeholder="Scan {{ $item->quantity }} serial(s), one per line">{{ old('serials.'.$item->id) }}</textarea>
                                        @php $av = $available[$item->product_id] ?? collect(); @endphp
                                        <small class="text-muted">{{ $av->count() }} in stock here{{ $av->isNotEmpty() ? ', e.g. '.$av->take(4)->map(fn ($s) => $s->manual_serial ?: $s->auto_generated_serial)->implode(', ') : '' }}</small>
                                    @else
                                        <small class="text-muted">Scanned at dispatch</small>
                                    @endif
                                @else
                                    <small class="text-muted">Not serial-tracked</small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($canDispatch)
                    @canroute('stock-transfers.dispatch')<button class="btn btn-primary"><i class="mdi mdi-truck-fast"></i> Dispatch (stock leaves {{ $transfer->fromWarehouse?->name }})</button>@endcanroute
                </form>
                @endif

                @if ($transfer->status === 'dispatched')
                    @canroute('stock-transfers.receive')
                    <form method="POST" action="{{ route('stock-transfers.receive', $transfer->id) }}" class="mt-2">@csrf
                        <button class="btn btn-success"><i class="mdi mdi-package-down"></i> Confirm received at {{ $transfer->toWarehouse?->name }}</button>
                    </form>
                    @endcanroute
                @endif
            </div></div>
        </div>

        <div class="col-lg-4">
            @if ($transfer->status === 'requested')
                @canroute('stock-transfers.approve')
                <div class="card border-warning"><div class="card-body">
                    <h6 class="fw-semibold">Approval</h6>
                    <form method="POST" action="{{ route('stock-transfers.approve', $transfer->id) }}">@csrf
                        <textarea name="note" class="form-control form-control-sm mb-2" rows="2" maxlength="500" placeholder="Note (required to reject)"></textarea>
                        <div class="d-flex gap-2">
                            <button name="decision" value="approve" class="btn btn-success btn-sm flex-fill">Approve</button>
                            <button name="decision" value="reject" class="btn btn-outline-danger btn-sm flex-fill">Reject</button>
                        </div>
                    </form>
                </div></div>
                @endcanroute
            @endif
            @if (in_array($transfer->status, ['requested', 'approved']))
                @canroute('stock-transfers.cancel')
                <div class="card"><div class="card-body">
                    <form method="POST" action="{{ route('stock-transfers.cancel', $transfer->id) }}" class="d-flex gap-2">@csrf
                        <input name="note" class="form-control form-control-sm" required maxlength="500" placeholder="Reason to cancel">
                        <button class="btn btn-sm btn-outline-secondary">Cancel</button>
                    </form>
                </div></div>
                @endcanroute
            @endif

            <div class="card"><div class="card-body">
                <h6 class="fw-semibold">Timeline</h6>
                <ul class="list-unstyled small mb-0">
                    <li class="mb-2"><strong>Requested</strong> {{ $transfer->created_at->format('d M Y, h:i A') }} by {{ $transfer->requester?->first_name ?? '—' }}</li>
                    @if ($transfer->approved_at)<li class="mb-2"><strong>{{ $transfer->status === 'rejected' ? 'Rejected' : 'Approved' }}</strong> {{ $transfer->approved_at->format('d M Y, h:i A') }} by {{ $transfer->approver?->first_name ?? '—' }}@if ($transfer->decision_note)<div class="text-muted">“{{ $transfer->decision_note }}”</div>@endif</li>@endif
                    @if ($transfer->dispatched_at)<li class="mb-2"><strong>Dispatched</strong> {{ $transfer->dispatched_at->format('d M Y, h:i A') }} by {{ $transfer->dispatcher?->first_name ?? '—' }}</li>@endif
                    @if ($transfer->received_at)<li class="mb-2"><strong>Received</strong> {{ $transfer->received_at->format('d M Y, h:i A') }} by {{ $transfer->receiver?->first_name ?? '—' }}</li>@endif
                    @if ($transfer->status === 'cancelled')<li class="mb-2"><strong>Cancelled</strong> “{{ $transfer->decision_note }}”</li>@endif
                </ul>
            </div></div>
        </div>
    </div>
</div></div>
@endsection
