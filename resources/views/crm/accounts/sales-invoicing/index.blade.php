@extends('crm/layouts/master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">Sales Invoicing</h4>
        <a href="{{ route('sales.create') }}" class="btn btn-primary">Create Manual Invoice</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="card"><div class="card-body"><div class="table-responsive">
        <table class="table table-striped table-hover align-middle mb-0">
            <thead><tr><th>Invoice No.</th><th>Customer</th><th>Invoice Date</th><th>Due Date</th><th>Total</th><th>Status</th><th>Return Status</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($manualInvoices as $invoice)
                <tr>
                    <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                    <td>{{ trim(($invoice->customer->first_name ?? '') . ' ' . ($invoice->customer->last_name ?? '')) ?: 'N/A' }}<div class="small text-muted">{{ $invoice->customer->email ?? '' }}</div></td>
                    <td>{{ $invoice->invoice_date }}</td>
                    <td>{{ $invoice->due_date }}</td>
                    <td>₹{{ number_format($invoice->total_amount, 2) }}</td>
                    <td><span class="badge bg-secondary-subtle text-secondary">{{ ucwords(str_replace('_', ' ', $invoice->status)) }}</span></td>
                    <td><span class="badge bg-info-subtle text-info">{{ ucwords($invoice->return_status ?? 'none') }}</span></td>
                    <td><a href="{{ route('sales.show', $invoice->id) }}" class="btn btn-sm btn-outline-primary">View</a>@if($invoice->status === 'draft') <form method="POST" action="{{ route('sales.destroy', $invoice->id) }}" class="d-inline" onsubmit="return confirm('Delete this draft invoice?');">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">No manual invoices found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div></div>
</div></div>
@endsection
