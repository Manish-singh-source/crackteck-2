@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center"><h4 class="fs-18 fw-semibold m-0">Accounts Branch Setup</h4><a href="{{ route('accounts.dashboard') }}" class="btn btn-sm btn-light">Back to dashboard</a></div>
    @include('crm.accounts.module._top')
    <form method="POST" action="{{ route('accounts.settings.save') }}">
        @csrf
        <div class="row">
            <div class="col-lg-6"><div class="card"><div class="card-body">
                <h5 class="card-title">Opening Balance</h5>
                <p class="text-muted small">Cash and bank money each branch had before the first entry in this system. Everything after that is added and subtracted automatically.</p>
                <table class="table table-sm align-middle"><thead><tr><th>Branch</th><th>Cash (₹)</th><th>Bank (₹)</th></tr></thead><tbody>
                    @foreach ($branches as $b)
                        <tr><td>{{ $b->name }}@if ($b->id == $default)<div class="text-muted small">Main branch</div>@endif</td>
                            <td><input type="number" step="0.01" class="form-control" aria-label="Opening cash of {{ $b->name }}" name="opening[{{ $b->id }}][cash]" value="{{ old("opening.{$b->id}.cash", $b->cash ?? 0) }}"></td>
                            <td><input type="number" step="0.01" class="form-control" aria-label="Opening bank of {{ $b->name }}" name="opening[{{ $b->id }}][bank]" value="{{ old("opening.{$b->id}.bank", $b->bank ?? 0) }}"></td></tr>
                    @endforeach
                </tbody></table>
            </div></div></div>
            <div class="col-lg-6"><div class="card"><div class="card-body">
                <h5 class="card-title">Branch of Each Employee</h5>
                <p class="text-muted small">An employee's sales, collections and claims go to this branch, and accounts staff see only this branch. Records with no employee branch go to the main branch. When you transfer someone, their earlier records stay with the old branch.</p>
                <table class="table table-sm align-middle"><thead><tr><th>Employee</th><th>Role</th><th>Branch</th></tr></thead><tbody>
                    @foreach ($staff as $s)
                        <tr><td>{{ $s->first_name }} {{ $s->last_name }}<div class="text-muted small">{{ $s->staff_code }}</div></td><td>{{ ucwords(str_replace('_', ' ', $s->staff_role)) }}</td>
                            <td><select class="form-select" aria-label="Branch of {{ $s->first_name }} {{ $s->last_name }}" name="staff_branch[{{ $s->id }}]"><option value="">Not set</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected((string) old("staff_branch.{$s->id}", $s->branch_id) === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></td></tr>
                    @endforeach
                </tbody></table>
            </div></div></div>
        </div>
        <button class="btn btn-primary mb-4">Save</button>
    </form>
</div></div>
@endsection
