@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3"><h4 class="fs-18 fw-semibold m-0">AMC Change Requests</h4></div>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="card"><div class="card-body table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Request</th><th>Customer / AMC</th><th>What is asked</th><th>Status</th><th style="min-width:280px">Action</th></tr></thead>
                <tbody>
                @forelse ($changes as $c)
                    <tr>
                        <td>{{ $c->request_number }}<div class="text-muted small">{{ $c->created_at->format('d M Y') }}</div></td>
                        <td>{{ $c->customer?->first_name }} {{ $c->customer?->last_name }}<div><a href="{{ route('amcs-request.view', $c->amc_id) }}">{{ $c->amc?->request_id }}</a></div><div class="small text-muted">{{ $c->amc?->amcPlan?->plan_name }}</div></td>
                        <td><strong>{{ \App\Models\AmcChangeRequest::TYPES[$c->type] ?? $c->type }}</strong>
                            @if ($c->device)<div class="small">{{ collect([$c->device['name'] ?? null, $c->device['brand'] ?? null, $c->device['model_no'] ?? null, $c->device['sku'] ?? null])->filter()->join(' / ') }}</div>@endif
                            @if ($c->plan)<div class="small">{{ $c->plan->plan_name }} (₹{{ number_format((float) $c->plan->total_cost, 2) }})</div>@endif
                            @if ($c->customer_note)<div class="small text-muted">{{ $c->customer_note }}</div>@endif</td>
                        <td>{{ \App\Models\AmcChangeRequest::STATUSES[$c->status] ?? $c->status }}@if ($c->quoted_amount !== null)<div>₹{{ number_format((float) $c->quoted_amount, 2) }}</div>@endif</td>
                        <td>
                            @if (in_array($c->status, ['requested', 'quoted'], true))
                                <form method="POST" action="{{ route('app-desk.changes.update', $c) }}">
                                    @csrf
                                    @if ($c->type === 'add_device')
                                        <input type="number" step="0.01" min="0" name="charge" class="form-control form-control-sm mb-1" placeholder="Charge for this device (incl. GST)" value="{{ $c->quoted_amount }}">
                                    @else
                                        <select name="amc_plan_id" class="form-select form-select-sm mb-1">
                                            @foreach ($plans as $plan)<option value="{{ $plan->id }}" @selected($c->amc_plan_id === $plan->id)>{{ $plan->plan_name }} · ₹{{ number_format((float) $plan->total_cost, 2) }}</option>@endforeach
                                        </select>
                                        <div class="small text-muted mb-1">{{ $c->type === 'upgrade' ? 'The customer is charged the price difference.' : 'The customer is charged the plan price for the new term.' }}</div>
                                    @endif
                                    <input type="text" name="staff_note" class="form-control form-control-sm mb-1" placeholder="Note to the customer (required to reject)">
                                    <button name="action" value="quote" class="btn btn-sm btn-primary">Send quotation</button>
                                    <button name="action" value="reject" class="btn btn-sm btn-light text-danger">Reject</button>
                                </form>
                            @else
                                <span class="text-muted small">{{ $c->staff_note }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No requests yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $changes->links() }}
        </div></div>
    </div>
</div>
@endsection
