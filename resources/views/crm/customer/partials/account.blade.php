{{-- Row 35: payment history and outstanding balance. Rows 196/197: credit period on the same card. --}}
@php
    $account = app(\App\Services\CustomerAccountService::class)->statement($customer);
    $sum = $account['summary'];
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $creditRequests = \App\Models\CustomerCreditRequest::with(['requester', 'decider'])->where('customer_id', $customer->id)->latest('id')->limit(5)->get();
@endphp
<div class="card" id="customerAccount">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0"><i class="mdi mdi-cash-multiple"></i> Account: payments &amp; outstanding</h5>
        <div class="d-flex gap-2">
            @canroute('payments.create')<a href="{{ route('payments.create') }}" class="btn btn-sm btn-primary">Record payment</a>@endcanroute
        </div>
    </div>
    <div class="card-body">
        <div class="row g-2 mb-3">
            @foreach ([['Billed', $sum['billed'], 'dark'], ['Paid', $sum['paid'], 'success'], ['Outstanding', $sum['outstanding'], $sum['outstanding'] > 0 ? 'warning' : 'success'], ['Overdue', $sum['overdue'], $sum['overdue'] > 0 ? 'danger' : 'success']] as [$l, $v, $c])
                <div class="col-6 col-md"><div class="border rounded p-2"><div class="small text-muted">{{ $l }}</div><div class="fs-5 fw-semibold text-{{ $c }}">{{ $money($v) }}</div></div></div>
            @endforeach
            <div class="col-12 col-md"><div class="border rounded p-2">
                <div class="small text-muted">Credit terms</div>
                @if ($sum['credit_days'] !== null)
                    <div class="fw-semibold">{{ $sum['credit_days'] }} days · limit {{ $sum['credit_limit'] !== null ? $money($sum['credit_limit']) : '—' }}</div>
                    @if ($sum['credit_available'] !== null)<div class="small {{ $sum['credit_available'] < 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $sum['credit_available'] < 0 ? 'Over limit by '.$money(abs($sum['credit_available'])) : $money($sum['credit_available']).' available' }}</div>@endif
                @else
                    <div class="fw-semibold">Pay on billing</div>
                @endif
            </div></div>
        </div>
        @if ($sum['overdue_bills'])
            <div class="alert alert-danger py-2 small mb-3">{{ $sum['overdue_bills'] }} bill(s) overdue; the oldest is {{ $sum['oldest_overdue_days'] }} day(s) past its due date.</div>
        @endif
        @if ($sum['last_payment'])
            <p class="small text-muted mb-2">Last payment: {{ $money($sum['last_payment']['amount']) }} on {{ $sum['last_payment']['date']->format('d M Y') }} ({{ $sum['last_payment']['against'] }}).</p>
        @endif

        <ul class="nav nav-tabs nav-tabs-custom small" role="tablist">
            <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#acc-bills">Bills ({{ $account['bills']->count() }})</a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#acc-payments">Payments ({{ $account['payments']->count() }})</a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#acc-credit">Credit period</a></li>
        </ul>
        <div class="tab-content pt-2">
            <div class="tab-pane fade show active" id="acc-bills">
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Date</th><th>Type</th><th>Bill</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end">Due</th><th>Due date</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($account['bills'] as $b)
                        @php $late = $b['due'] > 0 && $b['due_date'] && $b['due_date']->lt(today()); @endphp
                        <tr>
                            <td class="text-nowrap">{{ $b['date']?->format('d M Y') }}</td><td>{{ $b['type'] }}</td>
                            <td><a href="{{ $b['url'] }}">{{ $b['number'] }}</a></td>
                            <td class="text-end">{{ $money($b['total']) }}</td><td class="text-end">{{ $money($b['paid']) }}</td>
                            <td class="text-end fw-semibold {{ $b['due'] > 0 ? 'text-warning' : '' }}">{{ $b['due'] > 0 ? $money($b['due']) : '—' }}</td>
                            <td class="text-nowrap {{ $late ? 'text-danger' : '' }}">{{ $b['due'] > 0 ? ($b['due_date']?->format('d M Y') ?? '—') : '—' }}</td>
                            <td><span class="badge bg-{{ $b['due'] <= 0 ? 'success' : ($late ? 'danger' : ($b['paid'] > 0 ? 'info' : 'warning')) }}">{{ $b['due'] <= 0 ? 'Paid' : ($late ? 'Overdue '.(int) $b['due_date']->diffInDays(today()).'d' : ($b['paid'] > 0 ? 'Part paid' : 'Unpaid')) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">No bills.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            <div class="tab-pane fade" id="acc-payments">
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Date</th><th>Against</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @forelse ($account['payments'] as $p)
                        <tr><td class="text-nowrap">{{ $p['date']->format('d M Y') }}</td><td>{{ $p['against'] }}</td><td>{{ $p['method'] }}</td><td class="small">{{ $p['reference'] ?: '—' }}</td><td class="text-end fw-semibold">{{ $money($p['amount']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">No payments recorded.</td></tr>
                    @endforelse
                    </tbody>
                    @if ($account['payments']->isNotEmpty())<tfoot><tr class="fw-semibold"><td colspan="4">Total received</td><td class="text-end">{{ $money($sum['paid']) }}</td></tr></tfoot>@endif
                </table></div>
            </div>
            <div class="tab-pane fade" id="acc-credit">
                <p class="small text-muted mb-2">A credit period lets the customer pay bills after the bill date (bills without their own due date fall due after the credit days). Requests are approved by someone with “Customer Credit Approve”, on the <a href="{{ route('customer-credit.index') }}">Credit Control</a> page.</p>
                @foreach ($creditRequests as $cr)
                    <div class="border rounded p-2 mb-2 small d-flex justify-content-between">
                        <div><strong>{{ $cr->credit_days }} days · {{ $money($cr->credit_limit) }}</strong> requested {{ $cr->created_at->format('d M Y') }} by {{ $cr->requester?->first_name ?? '—' }}@if ($cr->reason)<div class="text-muted">{{ $cr->reason }}</div>@endif
                            @if ($cr->decided_at)<div>{{ ucfirst($cr->status) }} {{ $cr->decided_at->format('d M Y') }} by {{ $cr->decider?->first_name ?? '—' }}{{ $cr->decision_note ? ': '.$cr->decision_note : '' }}</div>@endif</div>
                        <span class="badge bg-{{ ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$cr->status] }} align-self-start">{{ ucfirst($cr->status) }}</span>
                    </div>
                @endforeach
                @canroute('customer-credit.store')
                    @if (! $creditRequests->where('status', 'pending')->count())
                    <form method="POST" action="{{ route('customer-credit.store') }}" class="row g-2 small">
                        @csrf
                        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                        <div class="col-md-3"><label class="form-label mb-0">Credit days</label><input type="number" name="credit_days" min="0" max="365" value="{{ $customer->credit_days ?? 30 }}" class="form-control form-control-sm" required></div>
                        <div class="col-md-3"><label class="form-label mb-0">Credit limit (₹)</label><input type="number" step="0.01" min="0" name="credit_limit" value="{{ $customer->credit_limit ?? '' }}" class="form-control form-control-sm" required></div>
                        <div class="col-md-6"><label class="form-label mb-0">Reason</label><input name="reason" maxlength="1000" class="form-control form-control-sm" placeholder="e.g. corporate client, monthly billing"></div>
                        <div class="col-12"><button class="btn btn-sm btn-outline-primary">Request credit period approval</button></div>
                    </form>
                    @else
                    <div class="small text-warning">A request is waiting for approval.</div>
                    @endif
                @endcanroute
            </div>
        </div>
    </div>
</div>
