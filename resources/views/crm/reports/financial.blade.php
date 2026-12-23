@extends('crm.layouts.master')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $q = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">Financial Reports</h4>
    </div>

    <form class="card card-body mb-3" method="GET">
        <input type="hidden" name="tab" id="fin-tab-input" value="{{ $tab }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
            <div class="col-md-6">
                <button class="btn btn-primary">Apply</button>
                <a href="{{ route('financial-reports.index', ['tab' => $tab]) }}" class="btn btn-light">This month</a>
                <small class="text-muted ms-2">Outstanding and AMC billing always show the current position.</small>
            </div>
        </div>
    </form>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <ul class="nav nav-tabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <li class="nav-item"><a class="nav-link {{ $tab === $key ? 'active' : '' }}" data-bs-toggle="tab" href="#fin-{{ $key }}" data-tab="{{ $key }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <div class="tab-content">
        {{-- ============ P&L ============ --}}
        <div class="tab-pane fade {{ $tab === 'pnl' ? 'show active' : '' }}" id="fin-pnl">
            <div class="card border-top-0 rounded-top-0"><div class="card-body">
                <div class="d-flex justify-content-between mb-3">
                    <h5 class="card-title mb-0">Profit &amp; Loss · {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</h5>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('financial-reports.index', $q + ['export' => 'pnl']) }}"><i class="mdi mdi-download"></i> CSV</a>
                </div>
                <div class="row g-2 mb-3">
                    @foreach ([['Income', $pnl['totalIncome'], 'success'], ['Cost of goods', $pnl['totalCogs'], 'warning'], ['Gross profit', $pnl['gross'], 'info'], ['Expenses', $pnl['totalExpenses'], 'danger'], ['Net profit', $pnl['net'], $pnl['net'] >= 0 ? 'success' : 'danger']] as [$l, $v, $c])
                        <div class="col"><div class="border rounded p-2"><div class="small text-muted">{{ $l }}</div><div class="fs-5 fw-semibold text-{{ $c }}">{{ $money($v) }}</div></div></div>
                    @endforeach
                </div>
                <table class="table table-sm" style="max-width: 720px">
                    <tr class="table-light"><th colspan="2">Income (receipts in the period)</th></tr>
                    @forelse ($pnl['income'] as $k => $v)<tr><td class="ps-3">{{ $k }}</td><td class="text-end">{{ $money($v) }}</td></tr>@empty<tr><td class="ps-3 text-muted" colspan="2">No receipts.</td></tr>@endforelse
                    <tr class="fw-semibold"><td>Total income</td><td class="text-end">{{ $money($pnl['totalIncome']) }}</td></tr>
                    <tr class="table-light"><th colspan="2">Cost of goods (at cost price)</th></tr>
                    @foreach ($pnl['cogs'] as $k => $v)<tr><td class="ps-3">{{ $k }}</td><td class="text-end">{{ $money($v) }}</td></tr>@endforeach
                    <tr class="fw-semibold"><td>Gross profit</td><td class="text-end">{{ $money($pnl['gross']) }}</td></tr>
                    <tr class="table-light"><th colspan="2">Expenses</th></tr>
                    @foreach ($pnl['expenses'] as $k => $v)<tr><td class="ps-3">{{ $k }}</td><td class="text-end">{{ $money($v) }}</td></tr>@endforeach
                    <tr class="fw-bold fs-6 {{ $pnl['net'] >= 0 ? 'text-success' : 'text-danger' }}"><td>Net profit{{ $pnl['margin'] !== null ? ' ('.$pnl['margin'].'% margin)' : '' }}</td><td class="text-end">{{ $money($pnl['net']) }}</td></tr>
                </table>
                <div class="small text-muted">Income, payouts and commission are counted when the money moves (received / paid in the period). Staff expense claims are reimbursed through the staff wallet, separately from payout requests.</div>
            </div></div>
        </div>

        {{-- ============ Outstanding & debtors ============ --}}
        <div class="tab-pane fade {{ $tab === 'debtors' ? 'show active' : '' }}" id="fin-debtors">
            <div class="card border-top-0 rounded-top-0"><div class="card-body">
                <div class="d-flex justify-content-between mb-3">
                    <h5 class="card-title mb-0">Outstanding: {{ $money($debtors['total']) }} from {{ $debtors['customers']->count() }} customer(s)</h5>
                    <div><a class="btn btn-sm btn-outline-primary" href="{{ route('financial-reports.index', $q + ['export' => 'debtors']) }}"><i class="mdi mdi-download"></i> CSV</a>
                        @canroute('payments.create')<a class="btn btn-sm btn-primary" href="{{ route('payments.create') }}">Record payment</a>@endcanroute</div>
                </div>
                <h6 class="fw-semibold">Debtors (by customer, aged)</h6>
                <div class="table-responsive"><table class="table table-sm table-striped">
                    <thead><tr><th>Customer</th><th class="text-end">Bills</th>@foreach ($debtors['buckets'] as $b)<th class="text-end">{{ $b }} days</th>@endforeach<th class="text-end">Total due</th></tr></thead>
                    <tbody>
                        @forelse ($debtors['customers'] as $r)
                            <tr><td>@if ($r['customer_id'])<a href="{{ route('customer.view', $r['customer_id']) }}">{{ $r['customer'] }}</a>@else{{ $r['customer'] }}@endif</td><td class="text-end">{{ $r['bills'] }}</td>
                                @foreach ($debtors['buckets'] as $b)<td class="text-end {{ $b === '90+' && $r[$b] > 0 ? 'text-danger fw-semibold' : '' }}">{{ $r[$b] > 0 ? $money($r[$b]) : '—' }}</td>@endforeach
                                <td class="text-end fw-semibold">{{ $money($r['due']) }}</td></tr>
                        @empty<tr><td colspan="7" class="text-center text-muted">Nothing outstanding.</td></tr>@endforelse
                    </tbody>
                </table></div>
                <h6 class="fw-semibold mt-3">Outstanding bills</h6>
                <div class="table-responsive"><table class="table table-sm">
                    <thead><tr><th>Bill</th><th>Type</th><th>Customer</th><th>Date</th><th class="text-end">Age</th><th class="text-end">Due</th></tr></thead>
                    <tbody>@foreach ($debtors['bills'] as $b)<tr><td>{{ $b['number'] }}</td><td>{{ $b['type_label'] }}</td><td>{{ $b['customer'] }}</td><td>{{ $b['date']?->format('d M Y') ?? '—' }}</td><td class="text-end">{{ $b['age'] }} d</td><td class="text-end">{{ $money($b['due']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </div></div>
        </div>

        {{-- ============ AMC billing ============ --}}
        <div class="tab-pane fade {{ $tab === 'amc' ? 'show active' : '' }}" id="fin-amc">
            <div class="card border-top-0 rounded-top-0"><div class="card-body">
                <div class="d-flex justify-content-between mb-3">
                    <h5 class="card-title mb-0">AMC Billing · billed {{ $money($amc->sum('billed')) }} · collected {{ $money($amc->sum('paid')) }} · outstanding <span class="text-danger">{{ $money($amc->sum('outstanding')) }}</span></h5>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('financial-reports.index', $q + ['export' => 'amc']) }}"><i class="mdi mdi-download"></i> CSV</a>
                </div>
                <div class="table-responsive"><table class="table table-sm table-striped align-middle">
                    <thead><tr><th>AMC</th><th>Customer</th><th>Plan</th><th>Period</th><th>Status</th><th class="text-end">Billed</th><th class="text-end">Paid</th><th class="text-end">Outstanding</th><th>Payment</th></tr></thead>
                    <tbody>
                        @forelse ($amc as $a)
                            <tr>
                                <td>{{ $a->number }}</td><td>{{ $a->customer }}</td><td>{{ $a->plan }}</td>
                                <td class="small">{{ $a->start->format('d M Y') }} → {{ $a->end->format('d M Y') }}
                                    @if ($a->expired)<span class="badge bg-danger">Expired – renew</span>@elseif ($a->renewal_due)<span class="badge bg-warning text-dark">Renewal due</span>@endif</td>
                                <td>{{ ucfirst($a->status) }}</td>
                                <td class="text-end">{{ $money($a->billed) }}</td><td class="text-end">{{ $money($a->paid) }}</td>
                                <td class="text-end {{ $a->outstanding > 0 ? 'text-danger fw-semibold' : '' }}">{{ $money($a->outstanding) }}</td>
                                <td><span class="badge {{ $a->outstanding > 0 ? 'bg-warning text-dark' : 'bg-success' }}">{{ $a->outstanding > 0 ? 'Unpaid' : 'Paid' }}</span></td>
                            </tr>
                        @empty<tr><td colspan="9" class="text-center text-muted">No AMC contracts.</td></tr>@endforelse
                    </tbody>
                </table></div>
            </div></div>
        </div>

        {{-- ============ Stock value ============ --}}
        <div class="tab-pane fade {{ $tab === 'stock' ? 'show active' : '' }}" id="fin-stock">
            <div class="card border-top-0 rounded-top-0"><div class="card-body">
                <div class="d-flex justify-content-between mb-3">
                    <h5 class="card-title mb-0">Opening {{ $money($stock['opening']) }} → Closing {{ $money($stock['closing']) }}
                        <span class="badge {{ $stock['closing'] >= $stock['opening'] ? 'bg-success' : 'bg-danger' }}">{{ $stock['closing'] >= $stock['opening'] ? '+' : '' }}{{ $money($stock['closing'] - $stock['opening']) }}</span></h5>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('financial-reports.index', $q + ['export' => 'stock']) }}"><i class="mdi mdi-download"></i> CSV</a>
                </div>
                <p class="small text-muted">At cost price. Opening = stock snapshot of {{ $stock['opening_date'] ?? 'n/a' }}{{ $stock['opening_approx'] ? ' (first snapshot recorded; none exists before the period)' : ' (end of the day before the period)' }}; closing = {{ $stock['closing_label'] }}. A snapshot is taken automatically every night (<code>stock:snapshot</code>).</p>
                <div class="table-responsive"><table class="table table-sm table-striped">
                    <thead><tr><th>Product</th><th class="text-end">Opening qty</th><th class="text-end">Opening value</th><th class="text-end">Closing qty</th><th class="text-end">Closing value</th></tr></thead>
                    <tbody>@foreach ($stock['rows'] as $r)<tr><td>{{ $r['product'] }}</td><td class="text-end">{{ $r['opening_qty'] }}</td><td class="text-end">{{ $money($r['opening_value']) }}</td><td class="text-end">{{ $r['closing_qty'] }}</td><td class="text-end">{{ $money($r['closing_value']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </div></div>
        </div>

        {{-- ============ Expenses ============ --}}
        <div class="tab-pane fade {{ $tab === 'expenses' ? 'show active' : '' }}" id="fin-expenses">
            <div class="card border-top-0 rounded-top-0"><div class="card-body">
                <div class="d-flex justify-content-between mb-3">
                    <h5 class="card-title mb-0">Company expenses: {{ $money($expenses->sum('amount')) }} in the period</h5>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('financial-reports.index', $q + ['export' => 'expenses']) }}"><i class="mdi mdi-download"></i> CSV</a>
                </div>
                @canroute('financial-reports.expense-store')
                    <form method="POST" action="{{ route('financial-reports.expense-store') }}" class="row g-2 align-items-end border rounded p-2 mb-3 bg-light" id="expenseForm">
                        @csrf
                        <input type="hidden" name="from" value="{{ $from->toDateString() }}"><input type="hidden" name="to" value="{{ $to->toDateString() }}">
                        <div class="col-md-2"><label class="form-label small mb-0">Date</label><input type="date" name="expense_date" class="form-control form-control-sm" value="{{ old('expense_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
                        <div class="col-md-2"><label class="form-label small mb-0">Category</label><select name="category" class="form-select form-select-sm">@foreach (\App\Models\CompanyExpense::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="col-md-2"><label class="form-label small mb-0">Amount (₹)</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" value="{{ old('amount') }}" required></div>
                        <div class="col-md-2"><label class="form-label small mb-0">Paid to</label><input name="payee" class="form-control form-control-sm" maxlength="255" value="{{ old('payee') }}"></div>
                        <div class="col-md-1"><label class="form-label small mb-0">Mode</label><select name="payment_mode" class="form-select form-select-sm">@foreach (\App\Models\CompanyExpense::MODES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                        <div class="col-md-1"><label class="form-label small mb-0">Ref.</label><input name="reference" class="form-control form-control-sm" maxlength="100"></div>
                        <div class="col-md-2"><button class="btn btn-sm btn-primary w-100"><i class="mdi mdi-plus"></i> Add expense</button></div>
                        <div class="col-12"><input name="notes" class="form-control form-control-sm" maxlength="1000" placeholder="Notes (optional)"></div>
                    </form>
                @endcanroute
                <div class="table-responsive"><table class="table table-sm table-striped align-middle">
                    <thead><tr><th>Date</th><th>Category</th><th>Paid to</th><th>Mode / ref.</th><th>Notes</th><th>By</th><th class="text-end">Amount</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($expenses as $e)
                            <tr><td>{{ $e->expense_date->format('d M Y') }}</td><td>{{ \App\Models\CompanyExpense::CATEGORIES[$e->category] ?? $e->category }}</td><td>{{ $e->payee ?: '—' }}</td>
                                <td>{{ \App\Models\CompanyExpense::MODES[$e->payment_mode] ?? '—' }} {{ $e->reference }}</td><td class="small">{{ $e->notes }}</td><td>{{ $e->creator?->first_name }}</td>
                                <td class="text-end">{{ $money($e->amount) }}</td>
                                <td>@canroute('financial-reports.expense-delete')<form method="POST" action="{{ route('financial-reports.expense-delete', $e) }}" onsubmit="return confirm('Delete this expense?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0"><i class="mdi mdi-delete"></i></button></form>@endcanroute</td></tr>
                        @empty<tr><td colspan="8" class="text-center text-muted">No company expenses in this period. Field staff expense claims are under Accounts → Expenses.</td></tr>@endforelse
                    </tbody>
                </table></div>
            </div></div>
        </div>
    </div>
</div></div>
<script>
    document.querySelectorAll('[data-tab]').forEach(function (a) {
        a.addEventListener('shown.bs.tab', function () { document.getElementById('fin-tab-input').value = a.dataset.tab; });
    });
</script>
@endsection
