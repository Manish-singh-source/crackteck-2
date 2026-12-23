@extends('crm/layouts/master')

@section('content')
    @php
        $money = fn ($value) => '₹' . number_format((float) $value, 2);
        $vendorName = fn ($vendor) => $vendor ? (trim(($vendor->first_name ?? '') . ' ' . ($vendor->last_name ?? '')) ?: ($vendor->company_name ?? 'Vendor')) : 'Deleted vendor';
        $agingColor = ['current' => 'success', '1_30' => 'warning', '31_60' => 'warning', '61_90' => 'danger', '90_plus' => 'danger'];
    @endphp

    <div class="content">
        <div class="container-fluid">
            <div class="pb-3 pt-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Creditors Report</h4>
                    <p class="text-muted small mb-0">Unpaid vendor purchase bills (Accounts &gt; Payments to Vendors), by vendor and by age.</p>
                </div>
                @canroute('pay-to-vendors.create')
                    <a href="{{ route('pay-to-vendors.create') }}" class="btn btn-primary btn-sm">Add Vendor Bill</a>
                @endcanroute
            </div>

            {{-- Totals --}}
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <div class="card mb-0 h-100"><div class="card-body">
                        <div class="text-muted small">Total Payable</div>
                        <div class="fs-22 fw-semibold">{{ $money($summary['payable']) }}</div>
                    </div></div>
                </div>
                <div class="col-md-3">
                    <a href="{{ route('creditors-report.index', array_merge(request()->query(), ['aging' => 'overdue'])) }}" class="card mb-0 h-100 text-decoration-none"><div class="card-body">
                        <div class="text-muted small">Overdue</div>
                        <div class="fs-22 fw-semibold text-danger">{{ $money($summary['overdue']) }}</div>
                    </div></a>
                </div>
                <div class="col-md-3">
                    <div class="card mb-0 h-100"><div class="card-body">
                        <div class="text-muted small">Unpaid Bills</div>
                        <div class="fs-22 fw-semibold">{{ $summary['bills'] }}</div>
                    </div></div>
                </div>
                <div class="col-md-3">
                    <div class="card mb-0 h-100"><div class="card-body">
                        <div class="text-muted small">Creditors (Vendors Owed)</div>
                        <div class="fs-22 fw-semibold">{{ $summary['vendors'] }}</div>
                    </div></div>
                </div>
            </div>

            {{-- Filters --}}
            <div class="card">
                <div class="card-body">
                    <form method="GET" action="{{ route('creditors-report.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Vendor</label>
                            <select name="vendor_id" class="form-select">
                                <option value="">All vendors</option>
                                @foreach ($vendors as $vendor)
                                    <option value="{{ $vendor->id }}" @selected(request('vendor_id') == $vendor->id)>{{ $vendorName($vendor) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Age</label>
                            <select name="aging" class="form-select">
                                <option value="">All</option>
                                <option value="overdue" @selected(request('aging') === 'overdue')>Any overdue</option>
                                @foreach ($agingLabels as $key => $label)
                                    <option value="{{ $key }}" @selected(request('aging') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">Bill date from</label>
                            <input type="date" name="from" value="{{ request('from') }}" class="form-control">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1">to</label>
                            <input type="date" name="to" value="{{ request('to') }}" class="form-control">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary w-100">Filter</button>
                            <a href="{{ route('creditors-report.index') }}" class="btn btn-light">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row">
                {{-- Aging --}}
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Payables Aging</h5></div>
                        <div class="card-body">
                            <table class="table table-sm mb-0">
                                <tbody>
                                    @foreach ($agingTotals as $key => $row)
                                        <tr>
                                            <td><span class="badge bg-{{ $agingColor[$key] }}-subtle text-{{ $agingColor[$key] }}">{{ $row['label'] }}</span></td>
                                            <td class="text-end text-muted small">{{ $row['count'] }} bill(s)</td>
                                            <td class="text-end fw-semibold">{{ $money($row['amount']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- Vendor-wise --}}
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Vendor-wise Outstanding</h5></div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Vendor</th>
                                            <th class="text-end">Bills</th>
                                            <th class="text-end">Billed</th>
                                            <th class="text-end">Paid</th>
                                            <th class="text-end">Outstanding</th>
                                            <th class="text-end">Overdue</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($byVendor as $row)
                                            <tr>
                                                <td>
                                                    <a href="{{ route('creditors-report.index', ['vendor_id' => $row['vendor']?->id]) }}" class="fw-semibold">{{ $vendorName($row['vendor']) }}</a>
                                                    @if ($row['vendor']?->phone)
                                                        <div class="text-muted small">{{ $row['vendor']->phone }}</div>
                                                    @endif
                                                </td>
                                                <td class="text-end">{{ $row['bills'] }}</td>
                                                <td class="text-end">{{ $money($row['billed']) }}</td>
                                                <td class="text-end">{{ $money($row['paid']) }}</td>
                                                <td class="text-end fw-semibold">{{ $money($row['pending']) }}</td>
                                                <td class="text-end {{ $row['overdue'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $money($row['overdue']) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center text-muted py-3">Nothing is owed to any vendor.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bill-wise --}}
            <div class="card">
                <div class="card-header border-bottom-dashed"><h5 class="card-title mb-0">Unpaid Bills</h5></div>
                <div class="card-body">
                    <table id="responsive-datatable" class="table table-striped table-borderless dt-responsive nowrap">
                        <thead>
                            <tr>
                                <th>Invoice / PO</th>
                                <th>Vendor Name</th>
                                <th>Total Amount</th>
                                <th>Paid Amount</th>
                                <th>Balance</th>
                                <th>Bill Date</th>
                                <th>Due Date</th>
                                <th>Age</th>
                                <th>Bill Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($bills as $bill)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $bill->invoice_number ?? 'N/A' }}</div>
                                        <div class="text-muted small">PO: {{ $bill->po_number ?: '—' }}</div>
                                    </td>
                                    <td>{{ $vendorName($bill->vendor) }}</td>
                                    <td>{{ $money($bill->po_amount) }}</td>
                                    <td>{{ $money($bill->po_amount_paid) }}</td>
                                    <td class="fw-semibold">{{ $money($bill->po_amount_pending) }}</td>
                                    <td>{{ $bill->purchase_date ? \Carbon\Carbon::parse($bill->purchase_date)->format('d M Y') : 'N/A' }}</td>
                                    <td>{{ $bill->po_amount_due_date ? \Carbon\Carbon::parse($bill->po_amount_due_date)->format('d M Y') : 'N/A' }}</td>
                                    <td>
                                        <span class="badge bg-{{ $agingColor[$bill->aging] }}-subtle text-{{ $agingColor[$bill->aging] }}">
                                            {{ $bill->overdue_days > 0 ? $bill->overdue_days . ' days overdue' : 'Not yet due' }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge {{ (float) $bill->po_amount_paid > 0 ? 'bg-info-subtle text-info' : 'bg-danger-subtle text-danger' }}">
                                            {{ (float) $bill->po_amount_paid > 0 ? 'Partially Paid' : 'Unpaid' }}
                                        </span>
                                        <div class="text-muted small">{{ ucfirst((string) $bill->po_status) }}</div>
                                    </td>
                                    <td>
                                        <a href="{{ route('pay-to-vendors.view', $bill->id) }}" class="btn btn-icon btn-sm bg-primary-subtle me-1" title="View bill">
                                            <i class="mdi mdi-eye-outline fs-14 text-primary"></i>
                                        </a>
                                        @canroute('pay-to-vendors.edit')
                                            <a href="{{ route('pay-to-vendors.edit', $bill->id) }}" class="btn btn-icon btn-sm bg-warning-subtle" title="Record payment / edit">
                                                <i class="mdi mdi-pencil-outline fs-14 text-warning"></i>
                                            </a>
                                        @endcanroute
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
