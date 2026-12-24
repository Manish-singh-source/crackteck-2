@extends('crm.layouts.master')

@section('content')
@php $money = fn ($v) => '₹'.number_format((float) $v, 2); @endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">AMC Invoices</h4>
            <p class="text-muted mb-0 fs-13">Invoices for AMC contracts and their renewals. A renewal is invoiced automatically when the AMC is renewed; older AMCs can be invoiced below.</p></div>
        @canroute('amc-reports.index')<a href="{{ route('amc-reports.index') }}" class="btn btn-light btn-sm">AMC reports</a>@endcanroute
    </div>
    @include('crm.partials.flash')
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="row g-2 mb-3">
        @foreach ([['Invoices', $stats['count']], ['Billed', $money($stats['billed'])], ['Collected', $money($stats['collected'])], ['Overdue', $money($stats['overdue'])]] as [$l, $v])
            <div class="col-md-3"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-4 fw-semibold">{{ $v }}</div></div></div></div>
        @endforeach
    </div>

    @if ($toBill->isNotEmpty())
        <div class="card border-warning"><div class="card-header bg-warning-subtle"><h5 class="card-title mb-0">AMCs not invoiced yet ({{ $toBill->count() }})</h5></div>
            <div class="card-body table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>AMC</th><th>Customer</th><th>Plan</th><th>Period</th><th class="text-end">Charge</th><th></th></tr></thead>
                <tbody>@foreach ($toBill as $a)
                    <tr><td><a href="{{ route('amcs-request.view', $a->id) }}">{{ $a->request_id }}</a>@if ($a->renewed_from_id) <span class="badge bg-info-subtle text-info">Renewal</span>@endif</td>
                        <td>{{ trim(($a->customer->first_name ?? '').' '.($a->customer->last_name ?? '')) }}</td>
                        <td>{{ $a->amcPlan?->plan_name ?? '—' }}</td>
                        <td>{{ $a->contractStart()?->format('d M Y') }} – {{ $a->contractEnd()?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ $money(app(\App\Services\AmcLifecycleService::class)->billed($a)) }}</td>
                        <td class="text-end">@canroute('amc-invoices.generate')<form method="POST" action="{{ route('amc-invoices.generate', $a->id) }}">@csrf<button class="btn btn-sm btn-primary">Raise invoice</button></form>@endcanroute</td></tr>
                @endforeach</tbody></table></div></div>
    @endif

    <div class="card"><div class="card-body">
        <div class="d-flex gap-2 mb-2">
            @foreach (['' => 'All', 'amc' => 'New AMC', 'amc_renewal' => 'Renewals'] as $k => $v)
                <a href="{{ route('amc-invoices.index', array_filter(['type' => $k, 'state' => request('state')])) }}" class="btn btn-sm {{ (string) $type === $k ? 'btn-primary' : 'btn-light' }}">{{ $v }}</a>
            @endforeach
            <a href="{{ route('amc-invoices.index', array_filter(['type' => $type, 'state' => request('state') === 'unpaid' ? null : 'unpaid'])) }}" class="btn btn-sm {{ request('state') === 'unpaid' ? 'btn-warning' : 'btn-outline-warning' }} ms-auto">Unpaid only</a>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Invoice</th><th>Date</th><th>Type</th><th>AMC</th><th>Customer</th><th class="text-end">Total</th><th class="text-end">Paid</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>@forelse ($invoices as $i)
                @php $over = $i->status !== 'cancelled' && $i->paid_amount < $i->total_amount && $i->due_date && \Carbon\Carbon::parse($i->due_date)->lt(today()); @endphp
                <tr><td>@canroute('amc-invoices.show')<a href="{{ route('amc-invoices.show', $i->id) }}" class="fw-semibold">{{ $i->invoice_number }}</a>@else{{ $i->invoice_number }}@endcanroute</td>
                    <td>{{ \Carbon\Carbon::parse($i->invoice_date)->format('d M Y') }}</td>
                    <td>{!! $i->invoice_type === 'amc_renewal' ? '<span class="badge bg-info-subtle text-info">Renewal</span>' : '<span class="badge bg-light text-dark">AMC</span>' !!}</td>
                    <td><a href="{{ route('amcs-request.view', $i->amc_id) }}">{{ $i->amc_ref }}</a></td>
                    <td>{{ trim($i->first_name.' '.$i->last_name) }}</td>
                    <td class="text-end">{{ $money($i->total_amount) }}</td><td class="text-end">{{ $money($i->paid_amount) }}</td>
                    <td class="{{ $over ? 'text-danger fw-semibold' : '' }}">{{ $i->due_date ? \Carbon\Carbon::parse($i->due_date)->format('d M Y') : '—' }}</td>
                    <td><span class="badge {{ $i->status === 'paid' ? 'bg-success' : ($over ? 'bg-danger' : 'bg-warning text-dark') }}">{{ $over ? 'Overdue' : ucwords(str_replace('_', ' ', $i->status)) }}</span></td></tr>
            @empty<tr><td colspan="9" class="text-center text-muted">No AMC invoice yet.</td></tr>@endforelse</tbody>
        </table></div>
    </div></div>
</div></div>
@endsection
