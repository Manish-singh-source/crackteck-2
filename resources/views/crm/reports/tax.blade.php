@extends('crm.layouts.master')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $q = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3">
        <h4 class="fs-18 fw-semibold m-0">Tax Report (GST)</h4>
        <p class="text-muted mb-0 fs-13">Tax payable = GST charged on sales. Tax receivable = GST paid on vendor bills (input tax credit). Net = payable − receivable for the period.</p>
    </div>

    <form class="card card-body mb-3" method="GET">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
            <div class="col-md-3"><button class="btn btn-primary">Apply</button> <a href="{{ route('tax-report.index') }}" class="btn btn-light">Last 3 months</a></div>
        </div>
    </form>

    <div class="row g-2 mb-3">
        @foreach ([['Tax payable (output GST)', $totals['output'], 'danger', 'on sales of '.$money($totals['sales_taxable'])], ['Tax receivable (input GST)', $totals['input'], 'success', 'on purchases of '.$money($totals['purchase_taxable'])], [$totals['net'] >= 0 ? 'Net GST payable' : 'Net GST credit carried forward', abs($totals['net']), $totals['net'] >= 0 ? 'warning' : 'info', $from->format('d M Y').' – '.$to->format('d M Y')]] as [$l, $v, $c, $sub])
            <div class="col-md-4"><div class="card mb-0"><div class="card-body py-2"><div class="small text-muted">{{ $l }}</div><div class="fs-4 fw-semibold text-{{ $c }}">{{ $money($v) }}</div><div class="small text-muted">{{ $sub }}</div></div></div></div>
        @endforeach
    </div>

    <ul class="nav nav-tabs">
        @foreach (['summary' => 'Month-wise', 'output' => 'Payable (sales)', 'input' => 'Receivable (purchases)', 'missing' => 'Bills without GST ('.$missing->count().')'] as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('tax-report.index', $q + ['tab' => $k]) }}">{{ $v }}</a></li>
        @endforeach
    </ul>
    <div class="card border-top-0 rounded-top-0"><div class="card-body table-responsive">
        @if ($tab === 'summary')
            <div class="d-flex justify-content-between mb-2"><h5 class="card-title mb-0">Month-wise GST</h5><a class="btn btn-sm btn-outline-primary" href="{{ route('tax-report.index', $q + ['export' => 'summary']) }}"><i class="mdi mdi-download"></i> CSV</a></div>
            <table class="table table-sm">
                <thead><tr><th>Month</th><th class="text-end">Sales (taxable)</th><th class="text-end">Output GST</th><th class="text-end">Purchases (taxable)</th><th class="text-end">Input GST</th><th class="text-end">Net payable</th></tr></thead>
                <tbody>@foreach ($months as $m)<tr><td>{{ $m['month'] }}</td><td class="text-end">{{ $money($m['sales_taxable']) }}</td><td class="text-end">{{ $money($m['output']) }}</td><td class="text-end">{{ $money($m['purchase_taxable']) }}</td><td class="text-end">{{ $money($m['input']) }}</td><td class="text-end fw-semibold {{ $m['net'] < 0 ? 'text-info' : '' }}">{{ $money($m['net']) }}</td></tr>@endforeach</tbody>
                <tfoot class="fw-semibold table-light"><tr><td>Total</td><td class="text-end">{{ $money($totals['sales_taxable']) }}</td><td class="text-end">{{ $money($totals['output']) }}</td><td class="text-end">{{ $money($totals['purchase_taxable']) }}</td><td class="text-end">{{ $money($totals['input']) }}</td><td class="text-end">{{ $money($totals['net']) }}</td></tr></tfoot>
            </table>
            <h6 class="fw-semibold mt-3">Output GST by source</h6>
            <table class="table table-sm" style="max-width:640px">
                <thead><tr><th>Source</th><th class="text-end">Documents</th><th class="text-end">Taxable</th><th class="text-end">GST</th></tr></thead>
                <tbody>@forelse ($bySource as $s => $v)<tr><td>{{ $s }}</td><td class="text-end">{{ $v['count'] }}</td><td class="text-end">{{ $money($v['taxable']) }}</td><td class="text-end">{{ $money($v['tax']) }}</td></tr>@empty<tr><td colspan="4" class="text-muted">No taxed sales in the period.</td></tr>@endforelse</tbody>
            </table>
            <small class="text-muted">CGST/SGST columns in the CSV assume intra-state supply (GST split half and half). Spare parts quoted and paid on their own during a service case are kept off the service invoice, so they are listed as their own source and counted once. Enter GST on vendor bills (Warehouse → Vendor Invoices → Edit) to claim input credit.</small>
        @elseif ($tab === 'output')
            <div class="d-flex justify-content-between mb-2"><h5 class="card-title mb-0">GST charged on sales ({{ $output->count() }})</h5><a class="btn btn-sm btn-outline-primary" href="{{ route('tax-report.index', $q + ['export' => 'output']) }}"><i class="mdi mdi-download"></i> CSV</a></div>
            <table class="table table-sm align-middle">
                <thead><tr><th>Date</th><th>Source</th><th>Document</th><th>Customer</th><th class="text-end">Taxable</th><th class="text-end">GST</th><th class="text-end">Total</th></tr></thead>
                <tbody>@forelse ($output as $r)<tr><td>{{ $r['date']->format('d M Y') }}</td><td>{{ $r['source'] }}</td><td>{{ $r['number'] }}</td><td>{{ $r['party'] }}</td><td class="text-end">{{ $money($r['taxable']) }}</td><td class="text-end fw-semibold">{{ $money($r['tax']) }}</td><td class="text-end">{{ $money($r['total']) }}</td></tr>@empty<tr><td colspan="7" class="text-center text-muted">None.</td></tr>@endforelse</tbody>
            </table>
        @elseif ($tab === 'input')
            <div class="d-flex justify-content-between mb-2"><h5 class="card-title mb-0">GST paid on purchases ({{ $input->count() }})</h5><a class="btn btn-sm btn-outline-primary" href="{{ route('tax-report.index', $q + ['export' => 'input']) }}"><i class="mdi mdi-download"></i> CSV</a></div>
            <table class="table table-sm align-middle">
                <thead><tr><th>Date</th><th>Vendor</th><th>GSTIN</th><th>Bill</th><th class="text-end">Taxable</th><th class="text-end">GST credit</th><th class="text-end">Total</th></tr></thead>
                <tbody>@forelse ($input as $r)<tr><td>{{ $r['date']->format('d M Y') }}</td><td>{{ $r['party'] }}</td><td>{{ $r['gstin'] ?: '—' }}</td><td>{{ $r['number'] }}</td><td class="text-end">{{ $money($r['taxable']) }}</td><td class="text-end fw-semibold">{{ $money($r['tax']) }}</td><td class="text-end">{{ $money($r['total']) }}</td></tr>@empty<tr><td colspan="7" class="text-center text-muted">No vendor bill with GST in the period.</td></tr>@endforelse</tbody>
            </table>
        @else
            <h5 class="card-title">Vendor bills with no GST entered</h5>
            <p class="small text-muted">Input credit can only be claimed once the bill's GST is entered.</p>
            <table class="table table-sm align-middle">
                <thead><tr><th>Bill date</th><th>Vendor</th><th>Bill</th><th class="text-end">Amount</th><th></th></tr></thead>
                <tbody>@forelse ($missing as $b)<tr><td>{{ \Carbon\Carbon::parse($b->purchase_date)->format('d M Y') }}</td><td>{{ $b->company_name ?: $b->first_name }}</td><td>{{ $b->invoice_number ?: $b->po_number }}</td><td class="text-end">{{ $money($b->po_amount) }}</td><td>@canroute('vendor.edit')<a class="btn btn-sm btn-light" href="{{ route('vendor.edit', $b->id) }}">Enter GST</a>@endcanroute</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">All bills have GST entered.</td></tr>@endforelse</tbody>
            </table>
        @endif
    </div></div>
</div></div>
@endsection
