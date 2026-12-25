@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3"><h4 class="fs-18 fw-semibold m-0">{{ $draft ? 'Edit Draft '.$draft['number'] : $title }}</h4></div>
    @include('crm.accounts.module._top')
    <form method="POST" action="{{ route('accounts.expenses.store') }}" enctype="multipart/form-data" class="card"><div class="card-body">
        @csrf
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}"><input type="hidden" name="type" value="{{ $type }}">
        @if ($draft)<input type="hidden" name="draft_id" value="{{ $draft['id'] }}">@endif
        <div class="row g-3">
            @if ($type !== 'expense')<div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'employee_id', 'x' => ['label' => 'Employee (ID)', 'type' => 'select', 'options' => $staff, 'required' => true]])</div>@endif
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'category', 'x' => ['label' => $type === 'payout' ? 'Payout Type' : 'Category', 'type' => 'select', 'options' => $categories, 'value' => $draft['category'] ?? '', 'required' => true]])</div>
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'date', 'x' => ['label' => $type === 'payout' ? 'Payment Date' : 'Expense Date', 'type' => 'date', 'value' => $draft ? $draft['date']->toDateString() : today()->toDateString(), 'max' => today()->toDateString(), 'required' => true]])</div>
            @if ($branches)<div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'branch_id', 'x' => ['label' => 'Branch', 'type' => 'select', 'options' => $branches, 'value' => $draft['branch_id'] ?? ($type === 'expense' ? $defaultBranch : ''), 'hint' => $type === 'expense' ? null : "Leave empty to use the employee's branch."]])</div>@endif
            @if ($type === 'expense')<div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'payee', 'x' => ['label' => 'Paid To', 'type' => 'text', 'value' => $draft['payee'] ?? '', 'required' => true]])</div>@endif
            <div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'amount', 'x' => ['label' => 'Amount (₹)', 'type' => 'number', 'value' => $draft['amount'] ?? '', 'required' => true]])</div>
            @if ($type !== 'reimbursement')<div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'mode', 'x' => ['label' => 'Payment Mode', 'type' => 'select', 'options' => $modes, 'value' => $draft && $draft['mode'] !== 'unknown' ? $draft['mode'] : 'cash', 'required' => $type === 'payout']])</div>@endif
            @if ($type === 'expense')<div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'account', 'x' => ['label' => 'Cash / Bank Account', 'type' => 'text']])</div>@endif
            @if ($type === 'payout')<div class="col-md-4">@include('crm.accounts.module._field', ['name' => 'payout_details', 'x' => ['label' => 'Bank / UPI Details', 'type' => 'text', 'hint' => 'Needed for UPI and bank transfer.']])</div>@endif
            <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'reason', 'x' => ['label' => 'Reason', 'type' => 'textarea', 'value' => $draft['reason'] ?? '', 'required' => true]])</div>
            <div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'remarks', 'x' => ['label' => 'Remarks', 'type' => 'textarea', 'value' => $draft['remarks'] ?? '']])</div>
            @if ($type !== 'payout')<div class="col-md-6">@include('crm.accounts.module._field', ['name' => 'receipt', 'x' => ['label' => 'Receipt', 'type' => 'file', 'hint' => 'PDF or image, up to 5 MB.']])</div>@endif
        </div>
        <div class="mt-3 d-flex gap-2"><button name="save_as" value="submit" class="btn btn-primary">{{ $type === 'reimbursement' ? 'Submit' : 'Submit for Approval' }}</button>@if ($type === 'expense')<button name="save_as" value="draft" class="btn btn-outline-primary">Save Draft</button>@endif<a href="{{ $back }}" class="btn btn-light">Cancel</a></div>
    </div></form>
</div></div>
@endsection
