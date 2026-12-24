@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3">
        <h4 class="fs-18 fw-semibold m-0">Purchase Requests</h4>
        <p class="text-muted mb-0 fs-13">Stock that is not available and must be bought. Raised from a spare-part request ("Escalate to purchase") or here. Track it from ordering to receipt.</p>
    </div>

    @include('crm.partials.flash')

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('purchase-requests.index') }}" class="btn btn-sm {{ ! $status ? 'btn-dark' : 'btn-outline-dark' }}">All</a>
        @foreach (\App\Models\PurchaseRequest::STATUSES as $k => [$l, $c])
            <a href="{{ route('purchase-requests.index', ['status' => $k]) }}" class="btn btn-sm {{ $status === $k ? 'btn-'.$c : 'btn-outline-'.$c }}">{{ $l }} ({{ $counts[$k] ?? 0 }})</a>
        @endforeach
        <a href="{{ route('purchase-requests.index', ['status' => 'overdue']) }}" class="btn btn-sm {{ $status === 'overdue' ? 'btn-danger' : 'btn-outline-danger' }}">Overdue ({{ $counts['overdue'] }})</a>
        <form class="ms-auto d-flex gap-1" method="GET"><input name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="PR no. or product"><button class="btn btn-sm btn-light">Search</button></form>
    </div>

    <div class="row">
        <div class="col-xl-9">
            <div class="card"><div class="card-body table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>PR</th><th>Product</th><th class="text-end">Qty</th><th>Source</th><th>Priority</th><th>Needed by</th><th>Status</th><th style="min-width:330px">Update</th></tr></thead>
                    <tbody>
                    @forelse ($requests as $pr)
                        <tr class="{{ $pr->isOverdue() ? 'table-danger' : '' }}">
                            <td class="fw-semibold">{{ $pr->pr_number }}<small class="d-block text-muted">{{ $pr->created_at->format('d M Y') }} · {{ $pr->requester?->first_name ?? '—' }}</small></td>
                            <td>{{ $pr->product?->product_name }}<small class="d-block text-muted">In stock now: {{ (int) $pr->product?->stock_quantity }}</small></td>
                            <td class="text-end">{{ $pr->quantity }}</td>
                            <td class="small">@if ($pr->requestPart)<a href="{{ route('spare-parts-requests.view', $pr->request_part_id) }}">Part request #{{ $pr->request_part_id }}</a><div class="text-muted">{{ $pr->requestPart->serviceRequest?->request_id }}</div>@else Warehouse @endif
                                @if ($pr->reason)<div class="text-muted">{{ \Illuminate\Support\Str::limit($pr->reason, 80) }}</div>@endif</td>
                            <td><span class="badge bg-{{ $pr->priority === 'urgent' ? 'danger' : 'light text-dark border' }}">{{ ucfirst($pr->priority) }}</span></td>
                            <td>{{ $pr->expected_date?->format('d M Y') ?? '—' }}</td>
                            <td><span class="badge bg-{{ $pr->statusColor() }}">{{ $pr->statusLabel() }}</span>
                                @if ($pr->vendor)<small class="d-block">{{ $pr->vendor->company_name ?: $pr->vendor->first_name }}</small>@endif
                                @if ($pr->vendorBill)<small class="d-block text-muted">Bill {{ $pr->vendorBill->invoice_number ?: $pr->vendorBill->po_number }}</small>@endif</td>
                            <td>
                                @if (in_array($pr->status, ['open', 'ordered']))
                                    @canroute('purchase-requests.update')
                                    <form method="POST" action="{{ route('purchase-requests.update', $pr->id) }}" class="row g-1 small">
                                        @csrf @method('PUT')
                                        <div class="col-6"><select name="status" class="form-select form-select-sm">@foreach (['open' => 'Open', 'ordered' => 'Ordered', 'received' => 'Received', 'cancelled' => 'Cancel'] as $k => $v)<option value="{{ $k }}" @selected($pr->status === $k)>{{ $v }}</option>@endforeach</select></div>
                                        <div class="col-6"><input type="date" name="expected_date" value="{{ $pr->expected_date?->toDateString() }}" class="form-control form-control-sm" title="Expected / needed by"></div>
                                        <div class="col-6"><select name="vendor_id" class="form-select form-select-sm"><option value="">Vendor…</option>@foreach ($vendors as $v)<option value="{{ $v->id }}" @selected($pr->vendor_id == $v->id)>{{ $v->company_name ?: $v->first_name.' '.$v->last_name }}</option>@endforeach</select></div>
                                        <div class="col-6"><select name="vendor_purchase_order_id" class="form-select form-select-sm"><option value="">Vendor bill / PO…</option>@foreach ($bills as $b)<option value="{{ $b->id }}" @selected($pr->vendor_purchase_order_id == $b->id)>{{ $b->invoice_number ?: $b->po_number }}</option>@endforeach</select></div>
                                        <div class="col-9"><input name="notes" value="{{ $pr->notes }}" maxlength="1000" class="form-control form-control-sm" placeholder="Notes"></div>
                                        <div class="col-3"><button class="btn btn-sm btn-primary w-100">Save</button></div>
                                    </form>
                                    @endcanroute
                                @else
                                    <small class="text-muted">{{ $pr->status === 'received' ? 'Received '.$pr->received_at?->format('d M Y') : 'Closed' }}{{ $pr->handler ? ' · '.$pr->handler->first_name : '' }}</small>
                                    @if ($pr->notes)<small class="d-block">{{ $pr->notes }}</small>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">No purchase requests.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                {{ $requests->links() }}
                <small class="text-muted">Receiving the stock itself is done with “Receive stock (GRN)” on the vendor bill; mark the request received once the GRN is posted.</small>
            </div></div>
        </div>
        @canroute('purchase-requests.store')
        <div class="col-xl-3">
            <div class="card"><div class="card-body">
                <h6 class="fw-semibold">Raise purchase request</h6>
                <form method="POST" action="{{ route('purchase-requests.store') }}" class="row g-2 small">
                    @csrf
                    <div class="col-12"><select name="product_id" class="form-select form-select-sm" required><option value="">Product…</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->product_name }} ({{ (int) $p->stock_quantity }} in stock)</option>@endforeach</select></div>
                    <div class="col-6"><input type="number" name="quantity" min="1" class="form-control form-control-sm" placeholder="Qty" required></div>
                    <div class="col-6"><select name="priority" class="form-select form-select-sm"><option value="normal">Normal</option><option value="urgent">Urgent</option></select></div>
                    <div class="col-12"><select name="warehouse_id" class="form-select form-select-sm"><option value="">For warehouse…</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label mb-0">Needed by</label><input type="date" name="expected_date" class="form-control form-control-sm"></div>
                    <div class="col-12"><textarea name="reason" rows="2" maxlength="1000" class="form-control form-control-sm" placeholder="Reason"></textarea></div>
                    <div class="col-12"><button class="btn btn-sm btn-warning w-100">Raise</button></div>
                </form>
            </div></div>
        </div>
        @endcanroute
    </div>
</div></div>
@endsection
