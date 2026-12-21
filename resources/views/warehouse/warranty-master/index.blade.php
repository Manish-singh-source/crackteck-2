@extends('warehouse/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Warranty Master</h4>
                    <p class="text-muted mb-0 fs-13">Warranties are created automatically when an order is delivered. Check a unit by serial number, log service center claims and record repairs.</p>
                </div>
            </div>

            @include('warehouse.warranty-master._alerts')

            {{-- Serial lookup: the first thing the service center does when a product comes in --}}
            <div class="card">
                <div class="card-body">
                    <form method="get" action="{{ route('warranty-master.index') }}" class="row g-2 align-items-end">
                        @if ($status)
                            <input type="hidden" name="status" value="{{ $status }}">
                        @endif
                        <div class="col-md-8">
                            <label for="q" class="form-label fw-semibold">Look up a unit</label>
                            <input type="text" name="q" id="q" value="{{ $search }}" class="form-control"
                                placeholder="Serial number (current or old), warranty no., customer name or phone" autofocus>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-search me-1"></i> Search</button>
                            @if ($search !== '')
                                <a href="{{ route('warranty-master.index', array_filter(['status' => $status])) }}" class="btn btn-light">Clear</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body pt-0">
                    @php
                        $tabs = [
                            '' => ['label' => 'All', 'icon' => 'mdi-format-list-bulleted', 'color' => '', 'count' => $counts['all']],
                            'active' => ['label' => 'In Warranty', 'icon' => 'mdi-shield-check-outline', 'color' => 'text-success', 'count' => $counts['active']],
                            'expired' => ['label' => 'Expired', 'icon' => 'mdi-shield-off-outline', 'color' => 'text-danger', 'count' => $counts['expired']],
                            'serial_pending' => ['label' => 'Serial Pending', 'icon' => 'mdi-barcode-off', 'color' => 'text-warning', 'count' => $counts['serial_pending']],
                        ];
                    @endphp
                    <ul class="nav nav-underline border-bottom">
                        @foreach ($tabs as $key => $tab)
                            <li class="nav-item">
                                <a class="nav-link p-2 {{ (string) $status === (string) $key ? 'active' : '' }}"
                                    href="{{ route('warranty-master.index', array_filter(['status' => $key, 'q' => $search])) }}">
                                    <i class="mdi {{ $tab['icon'] }} fs-16 me-1 {{ $tab['color'] }}"></i>{{ $tab['label'] }}
                                    <span class="badge bg-light text-dark ms-1">{{ $tab['count'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($counts['open_claims'] > 0)
                        <p class="mt-3 mb-0 fs-13"><i class="fas fa-tools text-warning me-1"></i>
                            {{ $counts['open_claims'] }} unit(s) currently at the service center.</p>
                    @endif

                    <div class="table-responsive mt-3">
                        <table id="warranty-table" class="table table-striped table-borderless align-middle">
                            <thead>
                                <tr>
                                    <th>Warranty No.</th>
                                    <th>Product</th>
                                    <th>Serial Number</th>
                                    <th>Customer</th>
                                    <th>Valid</th>
                                    <th>Status</th>
                                    <th>Repairs</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($warranties as $warranty)
                                    <tr>
                                        <td>
                                            {{ $warranty->warranty_number }}
                                            <div class="fs-12 text-muted">{{ $warranty->order ? 'Order '.$warranty->order->order_number : 'Manual (old entry)' }}</div>
                                        </td>
                                        <td>
                                            {{ $warranty->product->product_name ?? '-' }}
                                            <div class="fs-12 text-muted">{{ $warranty->product->sku ?? '' }}</div>
                                        </td>
                                        <td>
                                            @if ($warranty->serial_number)
                                                <span class="fw-semibold">{{ $warranty->serial_number }}</span>
                                                @if ($warranty->original_serial_number && $warranty->original_serial_number !== $warranty->serial_number)
                                                    <div class="fs-12 text-muted">Originally {{ $warranty->original_serial_number }}</div>
                                                @endif
                                            @else
                                                <span class="text-warning">Not set</span>
                                            @endif
                                        </td>
                                        <td>
                                            {{ $warranty->customer_name ?? '-' }}
                                            <div class="fs-12 text-muted">{{ $warranty->customer_phone }}</div>
                                        </td>
                                        <td>
                                            {{ $warranty->start_date->format('d M Y') }} &ndash; {{ $warranty->end_date->format('d M Y') }}
                                            @if ($warranty->status === 'active')
                                                <div class="fs-12 text-muted">{{ $warranty->days_left }} days left</div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $warranty->status_badge }} fw-semibold">{{ $warranty->status_label }}</span>
                                            @if ($warranty->openClaim)
                                                <div><span class="badge {{ $warranty->openClaim->status_badge }} mt-1">At service center</span></div>
                                                @if ($warranty->openClaim->effective_expected_return_date)
                                                    <div class="fs-12 text-muted mt-1">
                                                        Return: {{ $warranty->openClaim->effective_expected_return_date->format('d M Y') }}
                                                    </div>
                                                @endif
                                            @endif
                                        </td>
                                        <td>{{ $warranty->repair_count }}</td>
                                        <td>
                                            <a href="{{ route('warranty-master.show', $warranty->id) }}" class="btn btn-sm btn-soft-primary">
                                                <i class="fas fa-eye me-1"></i> Open
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">
                                            @if ($search !== '')
                                                No warranty found for "{{ $search }}". A warranty is created only when the unit's order is
                                                delivered and its product has a Company Warranty (e.g. "1 year").
                                            @else
                                                No warranties yet. They appear here automatically when orders are delivered.
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
