@extends('crm.layouts.master')

@section('content')
@php
    $statusBadge = ['pending' => ['bg-warning text-dark', 'Awaiting payment'], 'earned' => ['bg-info', 'Earned'], 'paid' => ['bg-success', 'Paid'], 'cancelled' => ['bg-secondary', 'Cancelled']];
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Sales Commissions</h4>
            <small class="text-muted">Commission on accepted quotations (value before tax). It is earned as the customer pays the invoice, then paid out here. Default rate {{ rtrim(rtrim(number_format($defaultRate, 2), '0'), '.') }}%.</small>
        </div>
        @canroute('sales-reports.index')<a href="{{ route('sales-reports.index') }}" class="btn btn-sm btn-outline-secondary">Sales report</a>@endcanroute
    </div>

    @if (session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

    <form class="card card-body py-2 mb-3" method="GET">
        <div class="row g-2 align-items-end">
            <div class="col-md-2"><label class="form-label mb-0 small">Closed from</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label mb-0 small">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label mb-0 small">Salesperson</label><select name="staff_id" class="form-select form-select-sm"><option value="">All</option>@foreach ($salespeople as $p)<option value="{{ $p->id }}" @selected(request('staff_id') == $p->id)>{{ $p->first_name }} {{ $p->last_name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label mb-0 small">Status</label><select name="status" class="form-select form-select-sm"><option value="">All</option>@foreach ($statusBadge as $k => [$c, $l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary">Apply</button> <a href="{{ route('sales-commissions.index') }}" class="btn btn-sm btn-light">This year</a></div>
        </div>
    </form>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">By salesperson</h5><small class="text-muted">Deals and commission for the period; earned, paid and due are all-time balances.</small></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Salesperson</th><th>Rate</th><th class="text-end">Deals</th><th class="text-end">Deal value</th><th class="text-end">Commission</th><th class="text-end">Not yet earned</th><th class="text-end">Earned</th><th class="text-end">Paid</th><th class="text-end">Due</th><th style="min-width:300px">Pay out</th></tr></thead>
                <tbody>
                @forelse ($summary as $row)
                    <tr>
                        <td>{{ $row['staff']->first_name }} {{ $row['staff']->last_name }}</td>
                        <td>
                            @canroute('sales-commissions.rate')
                            <form method="POST" action="{{ route('sales-commissions.rate') }}" class="d-flex gap-1" style="width:130px">@csrf
                                <input type="hidden" name="staff_id" value="{{ $row['staff']->id }}">
                                <input type="number" step="0.01" min="0" max="50" name="commission_percent" value="{{ $row['staff']->commission_percent }}" placeholder="{{ $defaultRate }}" class="form-control form-control-sm" title="Empty = default rate">
                                <button class="btn btn-sm btn-light" title="Save rate">%</button>
                            </form>
                            @else {{ $row['rate'] }}% @endcanroute
                        </td>
                        <td class="text-end">{{ $row['deals'] }}</td>
                        <td class="text-end">₹{{ number_format($row['deal_value'], 2) }}</td>
                        <td class="text-end">₹{{ number_format($row['commission'], 2) }}</td>
                        <td class="text-end text-muted">₹{{ number_format($row['not_yet_earned'], 2) }}</td>
                        <td class="text-end">₹{{ number_format($row['earned_total'], 2) }}</td>
                        <td class="text-end">₹{{ number_format($row['paid_total'], 2) }}</td>
                        <td class="text-end fw-semibold {{ $row['due'] > 0 ? 'text-success' : '' }}">₹{{ number_format($row['due'], 2) }}</td>
                        <td>
                            @if ($row['due'] > 0)
                                @canroute('sales-commissions.payout')
                                <form method="POST" action="{{ route('sales-commissions.payout') }}" class="small" onsubmit="return confirm('Record this commission payout?')">@csrf
                                    <input type="hidden" name="staff_id" value="{{ $row['staff']->id }}">
                                    <div class="d-flex gap-1 mb-1">
                                        <input type="number" step="0.01" min="0.01" max="{{ $row['due'] }}" name="amount" value="{{ $row['due'] }}" class="form-control form-control-sm" style="width:110px">
                                        <select name="payment_mode" class="form-select form-select-sm">@foreach ($modes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                    </div>
                                    <div class="d-flex gap-1"><input name="payment_reference" class="form-control form-control-sm" placeholder="UTR / reference" maxlength="255"><button class="btn btn-sm btn-success">Pay</button></div>
                                </form>
                                @endcanroute
                            @else
                                <span class="small text-muted">Nothing due</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-3">No salespeople yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Deals</h5></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Quotation</th><th>Lead</th><th>Salesperson</th><th>Closed</th><th class="text-end">Deal value</th><th class="text-end">Rate</th><th class="text-end">Commission</th><th class="text-end">Invoice paid</th><th class="text-end">Earned</th><th class="text-end">Paid</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($deals as $deal)
                    <tr>
                        <td><a href="{{ route('quotation.view', $deal->quotation_id) }}">{{ $deal->quotation?->quote_number }}</a></td>
                        <td>{{ $deal->lead?->lead_number }}</td>
                        <td>{{ $deal->staff?->first_name }} {{ $deal->staff?->last_name }}</td>
                        <td>{{ $deal->closed_at?->format('d M Y') }}</td>
                        <td class="text-end">₹{{ number_format($deal->deal_value, 2) }}</td>
                        <td class="text-end">{{ (float) $deal->rate }}%</td>
                        <td class="text-end">₹{{ number_format($deal->commission_amount, 2) }}</td>
                        <td class="text-end">{{ round((float) $deal->collected_ratio * 100, 1) }}%</td>
                        <td class="text-end">₹{{ number_format($deal->earned_amount, 2) }}</td>
                        <td class="text-end">₹{{ number_format($deal->paid_amount, 2) }}</td>
                        <td><span class="badge {{ $statusBadge[$deal->status][0] }}">{{ $statusBadge[$deal->status][1] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center text-muted py-3">No closed deals in this period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Payout history</h5></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Payout</th><th>Salesperson</th><th class="text-end">Amount</th><th>Mode</th><th>Reference</th><th>Paid</th><th>By</th></tr></thead>
                <tbody>
                @forelse ($payouts as $p)
                    <tr><td>{{ $p->payout_number }}</td><td>{{ $p->staff?->first_name }} {{ $p->staff?->last_name }}</td><td class="text-end">₹{{ number_format($p->amount, 2) }}</td><td>{{ $modes[$p->payment_mode] ?? $p->payment_mode }}</td><td>{{ $p->payment_reference ?: '—' }}</td><td>{{ $p->paid_at->format('d M Y, h:i A') }}</td><td>{{ $p->paidBy?->first_name }}</td></tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">No payouts yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div></div>
@endsection
