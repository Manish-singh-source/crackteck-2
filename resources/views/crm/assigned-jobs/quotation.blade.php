@extends('crm.layouts.master')

@section('content')
@php $case = $job->serviceRequest; $c = $case->customer; @endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <div><h4 class="fs-18 fw-semibold m-0">Product Quotation from Remote Support</h4>
            <p class="text-muted mb-0 fs-13">Case {{ $case->request_id }} · {{ trim(($c->first_name ?? '').' '.($c->last_name ?? '')) }} {{ $c->phone ? '('.$c->phone.')' : '' }}. The quotation is saved as a draft for sales to review and send.</p></div>
        <a href="{{ route('assigned-jobs.view', $job->id) }}" class="btn btn-light btn-sm">Back to job</a>
    </div>
    @include('crm.partials.flash')
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if ($existing->isNotEmpty())
        <div class="card"><div class="card-body py-2">
            <h6 class="fw-semibold mb-2">Quotations already raised for this case</h6>
            @foreach ($existing as $q)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>@canroute('quotation.view')<a href="{{ route('quotation.view', $q->id) }}">{{ $q->quote_number }}</a>@else{{ $q->quote_number }}@endcanroute · {{ \Carbon\Carbon::parse($q->quote_date)->format('d M Y') }}</span>
                    <span>₹{{ number_format($q->total_amount, 2) }} <span class="badge bg-light text-dark">{{ ucfirst($q->status) }}</span></span>
                </div>
            @endforeach
        </div></div>
    @endif

    <form method="POST" action="{{ route('assigned-jobs.quotation-store', $job->id) }}" class="card">
        @csrf
        <div class="card-body">
            <div class="small text-muted mb-2">Devices on the case: {{ $case->products->pluck('name')->implode(', ') ?: '—' }}</div>
            <table class="table table-sm align-middle" id="rqItems">
                <thead><tr><th style="width:36%">Product</th><th style="width:10%">Qty</th><th style="width:14%">Unit price excl. GST (₹)</th><th style="width:10%">GST %</th><th>Why the customer needs it</th><th></th></tr></thead>
                <tbody></tbody>
            </table>
            <button type="button" class="btn btn-sm btn-light" id="rqAdd"><i class="mdi mdi-plus"></i> Add product</button>
            <div class="row g-2 mt-3">
                <div class="col-md-3"><label class="form-label">Valid for (days)</label><input type="number" name="expiry_days" min="1" max="90" value="{{ old('expiry_days', 15) }}" class="form-control"></div>
                <div class="col-md-9"><label class="form-label">Notes for sales / customer</label><input name="notes" maxlength="2000" class="form-control" value="{{ old('notes') }}" placeholder="e.g. Router firmware cannot be upgraded; replacement advised"></div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-3">
                <div class="fs-5">Total: <strong id="rqTotal">₹0.00</strong></div>
                <button class="btn btn-primary"><i class="mdi mdi-content-save"></i> Create draft quotation</button>
            </div>
        </div>
    </form>
</div></div>

<template id="rqRow">
    <tr>
        <td><select class="form-select form-select-sm rq-p" required><option value="">Choose…</option>
            @foreach ($products as $p)<option value="{{ $p->id }}" data-price="{{ $p->final_price ? round($p->final_price / (1 + (float) $p->tax / 100), 2) : (float) $p->selling_price }}" data-tax="{{ (float) $p->tax }}">{{ $p->product_name }}{{ $p->model_no ? ' ('.$p->model_no.')' : '' }} · stock {{ $p->stock_quantity }}</option>@endforeach
        </select></td>
        <td><input type="number" min="1" value="1" class="form-control form-control-sm rq-q" required></td>
        <td><input type="number" min="0" step="0.01" class="form-control form-control-sm rq-u" required></td>
        <td><input type="number" min="0" max="28" step="0.01" value="18" class="form-control form-control-sm rq-t"></td>
        <td><input maxlength="255" class="form-control form-control-sm rq-r"></td>
        <td><button type="button" class="btn btn-sm btn-link text-danger rq-x">✕</button></td>
    </tr>
</template>
@endsection

@section('scripts')
<script>
(function () {
    const body = document.querySelector('#rqItems tbody'), tpl = document.getElementById('rqRow');
    const renumber = () => [...body.rows].forEach((tr, i) => {
        tr.querySelector('.rq-p').name = `items[${i}][product_id]`; tr.querySelector('.rq-q').name = `items[${i}][quantity]`;
        tr.querySelector('.rq-u').name = `items[${i}][unit_price]`; tr.querySelector('.rq-t').name = `items[${i}][tax_rate]`; tr.querySelector('.rq-r').name = `items[${i}][reason]`;
    });
    const total = () => {
        let t = 0;
        [...body.rows].forEach(tr => { const l = (+tr.querySelector('.rq-q').value || 0) * (+tr.querySelector('.rq-u').value || 0); t += l * (1 + (+tr.querySelector('.rq-t').value || 0) / 100); });
        document.getElementById('rqTotal').textContent = '₹' + t.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    };
    const add = (old) => {
        const tr = tpl.content.firstElementChild.cloneNode(true);
        tr.querySelector('.rq-p').addEventListener('change', e => { const o = e.target.selectedOptions[0]; if (o && o.value) { tr.querySelector('.rq-u').value = o.dataset.price; if (+o.dataset.tax) tr.querySelector('.rq-t').value = o.dataset.tax; } total(); });
        tr.querySelectorAll('input').forEach(i => i.addEventListener('input', total));
        tr.querySelector('.rq-x').addEventListener('click', () => { if (body.rows.length > 1) { tr.remove(); renumber(); total(); } });
        if (old) {
            tr.querySelector('.rq-p').value = old.product_id ?? ''; tr.querySelector('.rq-q').value = old.quantity ?? 1; tr.querySelector('.rq-u').value = old.unit_price ?? '';
            tr.querySelector('.rq-t').value = old.tax_rate ?? ''; tr.querySelector('.rq-r').value = old.reason ?? '';
        }
        body.appendChild(tr); renumber();
    };
    document.getElementById('rqAdd').addEventListener('click', () => add());
    // Keep the lines that were typed when the form comes back with an error.
    const typed = @json(array_values((array) old('items', [])));
    typed.length ? typed.forEach(add) : add();
    total();
})();
</script>
@endsection
