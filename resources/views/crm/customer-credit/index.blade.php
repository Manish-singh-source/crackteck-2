@extends('crm.layouts.master')

@section('content')
@php $money = fn ($v) => '₹'.number_format((float) $v, 2); @endphp
<div class="content"><div class="container-fluid">
    <div class="py-3">
        <h4 class="fs-18 fw-semibold m-0">Credit Control</h4>
        <p class="text-muted mb-0 fs-13">Customers allowed to pay later: approve credit periods, and track how much of each limit is used and what is overdue beyond the credit days.</p>
    </div>

    @include('crm.partials.flash')

    <div class="row">
        <div class="col-lg-8">
            <div class="card"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="card-title mb-0">Credit customers</h5>
                    <div class="btn-group btn-group-sm">
                        @foreach (['' => 'All', 'overdue' => 'Overdue', 'over_limit' => 'Over limit', 'ok' => 'Within terms'] as $k => $v)<a href="{{ route('customer-credit.index', array_filter(['filter' => $k])) }}" class="btn {{ request('filter', '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $v }}</a>@endforeach
                    </div>
                </div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>Customer</th><th class="text-end">Days</th><th class="text-end">Limit</th><th class="text-end">Outstanding</th><th style="width:140px">Limit used</th><th class="text-end">Overdue</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><a href="{{ route('customer.view', $r['customer']->id) }}#customerAccount">{{ $r['customer']->first_name }} {{ $r['customer']->last_name }}</a><small class="d-block text-muted">{{ $r['customer']->phone }}</small></td>
                            <td class="text-end">{{ $r['days'] }}</td>
                            <td class="text-end">{{ $r['limit'] !== null ? $money($r['limit']) : '—' }}</td>
                            <td class="text-end">{{ $money($r['outstanding']) }}</td>
                            <td>@if ($r['used_pct'] !== null)<div class="progress" style="height:8px"><div class="progress-bar bg-{{ $r['used_pct'] > 100 ? 'danger' : ($r['used_pct'] > 80 ? 'warning' : 'success') }}" style="width: {{ min(100, $r['used_pct']) }}%"></div></div><small>{{ $r['used_pct'] }}%{{ $r['available'] !== null ? ' · '.$money($r['available']).' left' : '' }}</small>@endif</td>
                            <td class="text-end {{ $r['overdue'] > 0 ? 'text-danger fw-semibold' : '' }}">{{ $r['overdue'] > 0 ? $money($r['overdue']) : '—' }}@if ($r['overdue_bills'])<small class="d-block">{{ $r['overdue_bills'] }} bill(s), oldest {{ $r['oldest'] }}d</small>@endif</td>
                            <td><span class="badge bg-{{ ['overdue' => 'danger', 'over_limit' => 'warning', 'ok' => 'success'][$r['state']] }}">{{ ['overdue' => 'Overdue', 'over_limit' => 'Over limit', 'ok' => 'Within terms'][$r['state']] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">No customer has a credit period yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div></div>

            <div class="card"><div class="card-body">
                <h5 class="card-title">Decided requests</h5>
                <table class="table table-sm small">
                    <thead><tr><th>Customer</th><th>Terms</th><th>Requested</th><th>Decision</th></tr></thead>
                    <tbody>@forelse ($history as $h)<tr><td>{{ $h->customer?->first_name }} {{ $h->customer?->last_name }}</td><td>{{ $h->credit_days }} d · {{ $money($h->credit_limit) }}</td><td>{{ $h->requester?->first_name }} · {{ $h->created_at->format('d M Y') }}</td><td><span class="badge bg-{{ $h->status === 'approved' ? 'success' : 'danger' }}">{{ ucfirst($h->status) }}</span> {{ $h->decider?->first_name }} · {{ $h->decided_at?->format('d M Y') }}{{ $h->decision_note ? ' – '.$h->decision_note : '' }}</td></tr>@empty<tr><td colspan="4" class="text-muted">None yet.</td></tr>@endforelse</tbody>
                </table>
            </div></div>
        </div>

        <div class="col-lg-4">
            <div class="card border-warning"><div class="card-body">
                <h5 class="card-title">Waiting for approval ({{ $pending->count() }})</h5>
                @forelse ($pending as $p)
                    <div class="border rounded p-2 mb-2 small">
                        <div class="fw-semibold">{{ $p->customer?->first_name }} {{ $p->customer?->last_name }}</div>
                        <div>{{ $p->credit_days }} days · limit {{ $money($p->credit_limit) }}</div>
                        <div class="text-muted">by {{ $p->requester?->first_name ?? '—' }}, {{ $p->created_at->format('d M Y') }}{{ $p->reason ? ' – '.$p->reason : '' }}</div>
                        @if ($p->customer?->credit_days !== null)<div class="text-muted">Current: {{ $p->customer->credit_days }} days · {{ $money($p->customer->credit_limit) }}</div>@endif
                        @canroute('customer-credit.decide')
                        <form method="POST" action="{{ route('customer-credit.decide', $p->id) }}" class="mt-2">@csrf
                            <input name="decision_note" class="form-control form-control-sm mb-1" maxlength="500" placeholder="Note (required to reject)">
                            <div class="d-flex gap-1"><button name="decision" value="approved" class="btn btn-sm btn-success flex-fill">Approve</button><button name="decision" value="rejected" class="btn btn-sm btn-outline-danger flex-fill">Reject</button></div>
                        </form>
                        @endcanroute
                    </div>
                @empty
                    <p class="text-muted small mb-0">Nothing to approve.</p>
                @endforelse
            </div></div>
            @canroute('customer-credit.store')
            <div class="card"><div class="card-body">
                <h6 class="fw-semibold">Propose credit period</h6>
                <form method="POST" action="{{ route('customer-credit.store') }}" class="row g-2 small">@csrf
                    <div class="col-12"><select name="customer_id" class="form-select form-select-sm" required><option value="">Customer…</option>@foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->first_name }} {{ $c->last_name }} ({{ $c->phone }})</option>@endforeach</select></div>
                    <div class="col-6"><input type="number" name="credit_days" min="0" max="365" class="form-control form-control-sm" placeholder="Days" required></div>
                    <div class="col-6"><input type="number" step="0.01" min="0" name="credit_limit" class="form-control form-control-sm" placeholder="Limit ₹" required></div>
                    <div class="col-12"><input name="reason" maxlength="1000" class="form-control form-control-sm" placeholder="Reason"></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary w-100">Send for approval</button></div>
                </form>
            </div></div>
            @endcanroute
        </div>
    </div>
</div></div>
@endsection
