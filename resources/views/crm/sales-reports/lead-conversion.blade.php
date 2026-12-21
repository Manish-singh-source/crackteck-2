@extends('crm.layouts.master')

@section('content')
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex justify-content-between align-items-center">
            <div>
                <h4 class="fs-18 fw-semibold mb-1">Lead Conversion Report</h4>
                <p class="text-muted mb-0">Track lead movement from first contact to won business.</p>
            </div>
            <a href="{{ route('sales-reports.index', request()->query()) }}" class="btn btn-light">Sales Report</a>
        </div>

        <form class="card card-body mb-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">From</label>
                    <input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">To</label>
                    <input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}">
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary">Apply report</button>
                    <a href="{{ route('lead-conversion-report.index') }}" class="btn btn-light">This month</a>
                </div>
            </div>
        </form>

        <div class="row g-3 mb-3">
            @foreach ([
                ['Total leads', $totalLeads, 'primary'],
                ['Qualified leads', $qualifiedLeads, 'info'],
                ['Won leads', $wonLeads, 'success'],
                ['Conversion rate', $conversionRate.'%', 'warning'],
            ] as [$label, $value, $tone])
                <div class="col-sm-6 col-xl-3">
                    <div class="card h-100">
                        <div class="card-body">
                            <p class="text-muted mb-1">{{ $label }}</p>
                            <h3 class="mb-0 text-{{ $tone }}">{{ $value }}</h3>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="card-title mb-0">Conversion funnel</h5>
                            <span class="text-muted small">Pipeline value: ₹{{ number_format($pipelineValue, 2) }}</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th>Stage</th><th>Leads</th><th>Estimated value</th><th>Share</th></tr></thead>
                                <tbody>
                                    @foreach ($stages as $stage)
                                        <tr>
                                            <td class="fw-semibold">{{ ucfirst($stage['status']) }}</td>
                                            <td>{{ $stage['total'] }}</td>
                                            <td>₹{{ number_format($stage['value'], 2) }}</td>
                                            <td>{{ $totalLeads ? number_format(($stage['total'] / $totalLeads) * 100, 1) : 0 }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Salesperson conversion</h5>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th>Salesperson</th><th>Leads</th><th>Won</th><th>Rate</th></tr></thead>
                                <tbody>
                                    @forelse ($salesPerformance as $person)
                                        <tr>
                                            <td>{{ $person['name'] ?: 'Unassigned' }}</td>
                                            <td>{{ $person['total'] }}</td>
                                            <td>{{ $person['won'] }}</td>
                                            <td><span class="badge bg-success-subtle text-success">{{ $person['conversion'] }}%</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-4">No salesperson data for this period.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
