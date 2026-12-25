@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">Record Receipt</h4></div>
    @include('crm.accounts.module._top')
    <form method="POST" action="{{ route('accounts.receipts.store') }}" class="card"><div class="card-body">
        @csrf
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}">
        <div class="row g-3">
            <div class="col-md-8"><label class="form-label" for="invoice">Customer and Invoice / Order / Service <span class="text-danger">*</span></label>
                <select name="invoice" id="invoice" class="form-select" required><option value="">Select</option>
                    @foreach ($invoices->sortBy('customer')->groupBy('customer') as $customer => $rows)<optgroup label="{{ $customer }}">@foreach ($rows as $r)<option value="{{ $r['key'] }}" data-due="{{ number_format($r['balance'], 2, '.', '') }}" @selected(old('invoice', $chosen) === $r['key'])>{{ $customer }} · {{ $r['type_label'] }} {{ $r['number'] }} · due ₹{{ number_format($r['balance'], 2) }}</option>@endforeach</optgroup>@endforeach
                </select><div class="form-text">Only invoices with a balance are listed.</div></div>
            <div class="col-md-4"><label class="form-label" for="due">Amount Due (₹)</label><input id="due" class="form-control" readonly></div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'amount', 'x' => ['label' => 'Amount Received (₹)', 'type' => 'number', 'required' => true]])</div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'paid_on', 'x' => ['label' => 'Payment Date', 'type' => 'date', 'value' => today()->toDateString(), 'max' => today()->toDateString(), 'required' => true]])</div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'mode', 'x' => ['label' => 'Payment Mode', 'type' => 'select', 'options' => $modes, 'value' => 'cash', 'required' => true]])</div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'employee_id', 'x' => ['label' => 'Collected By', 'type' => 'select', 'options' => $staff, 'hint' => 'Cash collected by a delivery person, engineer or salesperson on an order, service bill or quotation invoice waits for cash handover.']])</div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'reference', 'x' => ['label' => 'UTR / Cheque / Reference No.', 'type' => 'text']])</div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'remarks', 'x' => ['label' => 'Remarks', 'type' => 'textarea']])</div>
        </div>
        <div class="mt-3 d-flex gap-2"><button class="btn btn-primary">Save Receipt</button><a href="{{ $back }}" class="btn btn-light">Cancel</a></div>
    </div></form>
</div></div>
@endsection

@section('scripts')
<script>
    (function () {
        const s = document.getElementById('invoice'), a = document.querySelector('[name=amount]');
        const fill = change => { const due = s.selectedOptions[0]?.dataset.due || ''; document.getElementById('due').value = due; a.max = due; if (change || ! a.value) a.value = due; };
        s.addEventListener('change', () => fill(true)); fill(false);
    })();
</script>
@endsection
