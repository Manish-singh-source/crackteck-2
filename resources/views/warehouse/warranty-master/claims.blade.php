@extends('warehouse/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Warranty Claims</h4>
            <p class="text-muted mb-0 fs-13">All claims across warranties: where each unit is, when it is due back, and how long repairs took. Open a claim to update it.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('warranty-master.index') }}" class="btn btn-sm btn-light">Warranty Master</a>
            <a href="{{ route('warranty-master.claims', request()->query() + ['export' => 'csv']) }}" class="btn btn-sm btn-outline-primary"><i class="mdi mdi-download"></i> CSV</a>
        </div>
    </div>

    <div class="row g-2 mb-3">
        @foreach ([['All claims', $stats['total'], 'primary', null], ['Open', $stats['open'], 'warning', 'open'], ['Overdue', $stats['overdue'], 'danger', 'overdue'], ['Repaired', $stats['repaired'], 'success', 'repaired'], ['Replaced', $stats['replaced'], 'info', 'replaced'], ['Rejected', $stats['rejected'], 'secondary', 'rejected']] as [$l, $v, $c, $k])
            <div class="col"><a href="{{ route('warranty-master.claims', array_filter(['status' => $k])) }}" class="text-decoration-none"><div class="card mb-0 {{ $status === $k ? 'border-'.$c : '' }}"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-4 fw-semibold text-{{ $c }}">{{ $v }}</div></div></div></a></div>
        @endforeach
        <div class="col"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">Avg. turnaround</div><div class="fs-4 fw-semibold">{{ $stats['avg_tat'] !== null ? $stats['avg_tat'].' d' : '—' }}</div></div></div></div>
    </div>

    <form class="card card-body mb-3" method="GET">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="d-flex gap-2"><input name="q" value="{{ $search }}" class="form-control" placeholder="Claim no., serial, warranty no., customer or service center"><button class="btn btn-primary">Search</button></div>
    </form>

    <div class="card"><div class="card-body table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Claim</th><th>Product / customer</th><th>Serial</th><th>Service center</th><th>Received</th><th>Expected back</th><th>Status</th><th class="text-end">Turnaround</th><th></th></tr></thead>
            <tbody>
            @forelse ($claims as $c)
                @php $days = $c->remaining_days; @endphp
                <tr class="{{ $days !== null && $days < 0 ? 'table-danger' : '' }}">
                    <td class="fw-semibold">{{ $c->claim_number }}<small class="d-block text-muted">{{ $c->within_warranty ? 'In warranty' : 'Out of warranty' }}</small></td>
                    <td>{{ $c->warranty?->product?->product_name ?? '—' }}<small class="d-block text-muted">{{ $c->warranty?->customer_name }} {{ $c->warranty?->customer_phone }}</small></td>
                    <td class="small">{{ $c->old_serial_number }}@if ($c->new_serial_number && $c->new_serial_number !== $c->old_serial_number)<div class="text-success">→ {{ $c->new_serial_number }}</div>@endif</td>
                    <td class="small">{{ $c->service_center_name ?: '—' }}<div class="text-muted">{{ $c->service_center_phone }}</div></td>
                    <td>{{ $c->received_date?->format('d M Y') ?? '—' }}@if ($c->sent_for_repair_date)<small class="d-block text-muted">sent {{ $c->sent_for_repair_date->format('d M') }}</small>@endif</td>
                    <td>{{ $c->effective_expected_return_date?->format('d M Y') ?? '—' }}
                        @if ($days !== null)<small class="d-block {{ $days < 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $days < 0 ? abs($days).' day(s) overdue' : $days.' day(s) left' }}</small>@endif</td>
                    <td><span class="badge {{ $c->status_badge }}">{{ $c->status_label }}</span>@if ($c->rejection_reason)<small class="d-block text-muted">{{ $c->rejection_reason }}</small>@endif</td>
                    <td class="text-end">{{ $c->successful_turnaround_days !== null ? $c->successful_turnaround_days.' d' : '—' }}</td>
                    <td><a href="{{ route('warranty-master.show', $c->warranty_id) }}" class="btn btn-sm btn-light">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted">No claims.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection
