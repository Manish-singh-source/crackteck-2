@extends('crm.layouts.master')

@section('content')
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center">
        <h4 class="fs-18 fw-semibold m-0">Operations Reports</h4>
    </div>

    <form class="card card-body mb-3" method="GET">
        <input type="hidden" name="tab" id="ops-tab-input" value="{{ $tab }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
            <div class="col-md-6">
                <button class="btn btn-primary">Apply</button>
                <a href="{{ route('operations-reports.index', ['tab' => $tab]) }}" class="btn btn-light">This month</a>
                <small class="text-muted ms-2">Pending, delayed and stock ageing always show the current position.</small>
            </div>
        </div>
    </form>

    <ul class="nav nav-tabs mb-0" role="tablist">
        @foreach ($reports as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $tab === $key ? 'active' : '' }}" data-bs-toggle="tab" href="#ops-{{ $key }}" data-tab="{{ $key }}" role="tab">
                    {{ $label }} <span class="badge bg-light text-dark">{{ $data[$key]['rows']->count() }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        @foreach ($reports as $key => $label)
            @php $report = $data[$key]; @endphp
            <div class="tab-pane fade {{ $tab === $key ? 'show active' : '' }}" id="ops-{{ $key }}" role="tabpanel">
                <div class="card border-top-0 rounded-top-0">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="card-title mb-0">{{ $label }}</h5>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('operations-reports.index', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'export' => $key]) }}">
                                <i class="mdi mdi-download"></i> Download CSV
                            </a>
                        </div>

                        <div class="row g-2 mb-3">
                            @foreach ($report['summary'] as $name => $value)
                                <div class="col-6 col-md-3 col-xl-2">
                                    <div class="border rounded p-2 h-100">
                                        <div class="text-muted small">{{ $name }}</div>
                                        <div class="fw-semibold fs-16">{{ $value }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-striped align-middle">
                                <thead><tr>@foreach ($report['columns'] as $col => $head)<th>{{ $head }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @forelse ($report['rows'] as $row)
                                        <tr>
                                            @foreach ($report['columns'] as $col => $head)
                                                <td>
                                                    @if ($col === 'case' && !empty($row['url']))
                                                        <a href="{{ $row['url'] }}">{{ $row[$col] }}</a>
                                                    @elseif (in_array($col, ['overdue', 'within_sla']))
                                                        <span class="badge {{ ($row[$col] === 'Yes') === ($col === 'within_sla') ? 'bg-success' : 'bg-danger' }}">{{ $row[$col] }}</span>
                                                    @elseif (is_float($row[$col]) && in_array($col, ['value', 'loss']))
                                                        {{ number_format($row[$col], 2) }}
                                                    @else
                                                        {{ $row[$col] }}
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @empty
                                        <tr><td colspan="{{ count($report['columns']) }}" class="text-center text-muted">No data for this report.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div></div>

<script>
    // Keep the selected tab when the date filter is applied.
    document.querySelectorAll('[data-tab]').forEach(function (a) {
        a.addEventListener('shown.bs.tab', function () { document.getElementById('ops-tab-input').value = a.dataset.tab; });
    });
</script>
@endsection
