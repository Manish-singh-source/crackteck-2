@extends('crm/layouts/master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex justify-content-between">
            <h4 class="fs-18 fw-semibold m-0">Record Customer Payment</h4>
            <a href="{{ route('payments') }}" class="btn btn-light">Back to payments</a>
        </div>
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <div class="card">
            <div class="card-body">
                <form method="POST" action="{{ route('payments.store') }}" class="row g-3"
                    onsubmit="this.querySelector('[type=submit]').disabled = true">
                    @csrf
                    <div class="col-md-8">
                        <label class="form-label">Payment For *</label>
                        <select name="target" class="form-select" required>
                            <option value="">Select service request, order, AMC or sales invoice</option>
                            @foreach ($targets as $target)
                                <option value="{{ $target['value'] }}" @selected(old('target') === $target['value'])>
                                    {{ $target['label'] }} ({{ $target['due'] === null ? 'not billed yet' : 'due ' . number_format($target['due'], 2) }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Amount (INR) *</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Payment Mode *</label>
                        <select name="method" class="form-select">
                            @foreach (\App\Services\CustomerPaymentService::METHODS as $value => $name)
                                <option value="{{ $value }}" @selected(old('method') === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Reference No.</label>
                        <input type="text" name="reference" maxlength="100" class="form-control" value="{{ old('reference') }}" placeholder="Required for cheque / bank transfer">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Received On *</label>
                        <input type="date" name="paid_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('paid_on', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-primary">Record Payment</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
