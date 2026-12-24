@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Stock Transfers</h4>
            <p class="text-muted mb-0 fs-13">Move stock between warehouses of a branch, or between branches. Every transfer is approved before it is dispatched.</p>
        </div>
        @canroute('stock-transfers.create')<a href="{{ route('stock-transfers.create') }}" class="btn btn-primary"><i class="mdi mdi-plus"></i> New transfer</a>@endcanroute
    </div>

    @include('crm.partials.flash')

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('stock-transfers.index', ['type' => $type]) }}" class="btn btn-sm {{ ! $status ? 'btn-dark' : 'btn-outline-dark' }}">All ({{ $counts->sum() }})</a>
        @foreach (\App\Models\StockTransfer::STATUSES as $k => [$label, $color])
            <a href="{{ route('stock-transfers.index', ['status' => $k, 'type' => $type]) }}" class="btn btn-sm {{ $status === $k ? 'btn-'.$color : 'btn-outline-'.$color }}">{{ $label }} ({{ $counts[$k] ?? 0 }})</a>
        @endforeach
        <span class="ms-auto"></span>
        <a href="{{ route('stock-transfers.index', ['status' => $status]) }}" class="btn btn-sm {{ ! $type ? 'btn-secondary' : 'btn-light' }}">Any type</a>
        <a href="{{ route('stock-transfers.index', ['status' => $status, 'type' => 'warehouse']) }}" class="btn btn-sm {{ $type === 'warehouse' ? 'btn-secondary' : 'btn-light' }}">Between warehouses</a>
        <a href="{{ route('stock-transfers.index', ['status' => $status, 'type' => 'branch']) }}" class="btn btn-sm {{ $type === 'branch' ? 'btn-secondary' : 'btn-light' }}">Between branches</a>
    </div>

    <div class="card"><div class="card-body table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Transfer</th><th>Type</th><th>From</th><th>To</th><th class="text-end">Lines / units</th><th>Requested</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($transfers as $t)
                <tr>
                    <td class="fw-semibold">{{ $t->transfer_number }}</td>
                    <td>{{ $t->transfer_type === 'branch' ? 'Branch → branch' : 'Warehouse → warehouse' }}</td>
                    <td>{{ $t->fromWarehouse?->name }} <small class="text-muted d-block">{{ $t->fromWarehouse?->branch?->name }}</small></td>
                    <td>{{ $t->toWarehouse?->name }} <small class="text-muted d-block">{{ $t->toWarehouse?->branch?->name }}</small></td>
                    <td class="text-end">{{ $t->items->count() }} / {{ $t->items->sum('quantity') }}</td>
                    <td>{{ $t->created_at->format('d M Y') }} <small class="text-muted d-block">{{ $t->requester?->first_name }}</small></td>
                    <td><span class="badge bg-{{ $t->statusColor() }}">{{ $t->statusLabel() }}</span></td>
                    <td><a href="{{ route('stock-transfers.show', $t->id) }}" class="btn btn-sm btn-light">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">No transfers.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $transfers->links() }}
    </div></div>
</div></div>
@endsection
