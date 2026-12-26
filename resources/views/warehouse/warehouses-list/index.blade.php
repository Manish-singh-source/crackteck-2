@extends('warehouse/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Warehouses List</h4>
                </div>
                <div>
                    <a href="{{ route('warehouse-list.create') }}" class="btn btn-primary">Create Warehouse</a>
                </div>
            </div>


            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body pt-0">

                            <ul class="nav nav-underline border-bottom pt-2" id="pills-tab" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link {{ request()->get('status') === 'all' || request()->get('status') === null ? 'active' : '' }} p-2"
                                        href="{{ route('warehouses-list.index') }}">
                                        <span class="d-block d-sm-none"><i
                                                class="mdi mdi-format-list-bulleted fs-16 me-1"></i></span>
                                        <span class="d-none d-sm-block"><i
                                                class="mdi mdi-format-list-bulleted fs-16 me-1"></i>All</span>
                                    </a>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link {{ request()->get('status') === 'active' ? 'active' : '' }} p-2"
                                        href="{{ route('warehouses-list.index', ['status' => 'active']) }}">
                                        <span class="d-block d-sm-none"><i class="mdi mdi-check-circle-outline fs-16 me-1 text-success"></i></span>
                                        <span class="d-none d-sm-block"><i class="mdi mdi-check-circle-outline fs-16 me-1 text-success"></i>Active</span>
                                    </a>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link {{ request()->get('status') === 'inactive' ? 'active' : '' }} p-2"
                                        href="{{ route('warehouses-list.index', ['status' => 'inactive']) }}">
                                        <span class="d-block d-sm-none"><i class="mdi mdi-close-circle-outline fs-16 me-1 text-danger"></i></span>
                                        <span class="d-none d-sm-block"><i class="mdi mdi-close-circle-outline fs-16 me-1 text-danger"></i>Inactive</span>
                                    </a>
                                </li>
                            </ul>

                            <div class="tab-content text-muted">
                                <div class="tab-pane active show" id="all_warehouse" role="tabpanel">
                                    <div class="row">
                                        <div class="col-12">
                                            <div class="card shadow-none">
                                                <div class="card-body">
                                                    <table id="responsive-datatable"
                                                        class="table table-striped table-borderless dt-responsive nowrap">
                                                        <thead>
                                                            <tr>
                                                                <th>Sr. No.</th>
                                                                <th>Warehouse Code</th>
                                                                <th>Name</th>
                                                                <th>Type</th>
                                                                <th>Address</th>
                                                                <th>Contact Person</th>
                                                                <th>Contact Number</th>
                                                                <th>Total Products</th>
                                                                <th>Total Stock Quantity</th>
                                                                <th>Default</th>
                                                                <th>Verified</th>
                                                                <th>Status</th>
                                                                <th>Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @php
                                                                $status = [
                                                                    'inactive' => 'Inactive',
                                                                    'active' => 'Active',
                                                                ];
                                                                $badge = [
                                                                    'inactive' => 'bg-danger-subtle text-danger',
                                                                    'active' => 'bg-success-subtle text-success',
                                                                ];
                                                                $default = ['no' => 'No', 'yes' => 'Yes'];
                                                                $defaultBadge = [
                                                                    'no' => 'bg-danger-subtle text-danger',
                                                                    'yes' => 'bg-success-subtle text-success',
                                                                ];

                                                                $verificationStatus = [
                                                                    'pending' => 'Pending',
                                                                    'verified' => 'Verified',
                                                                    'rejected' => 'Rejected',
                                                                ];
                                                                $verificationBadge = [
                                                                    'pending' => 'bg-danger-subtle text-danger',
                                                                    'verified' => 'bg-success-subtle text-success',
                                                                    'rejected' => 'bg-warning-subtle text-warning',
                                                                ];
                                                            @endphp
                                                            @foreach ($warehouses as $warehouse)
                                                                <tr>
                                                                    <td>
                                                                        {{ $loop->iteration }}
                                                                    </td>
                                                                    <td>{{ $warehouse->warehouse_code }}</td>
                                                                    <td>{{ $warehouse->name }}@if ($warehouse->branch)<div class="small text-muted">{{ $warehouse->branch->name }}</div>@endif</td>
                                                                    <td>{{ $warehouse->type == '0' ? 'N/A' : $warehouse->type }}</td>
                                                                    <td>{{ implode(', ', array_filter([$warehouse->address1, $warehouse->city])) }}</td>
                                                                    <td>{{ $warehouse->contact_person_name }}</td>
                                                                    <td>{{ $warehouse->phone_number }}</td>
                                                                    <td>{{ $warehouse->stocked_products }}</td>
                                                                    <td>{{ (int) $warehouse->stock_units }}</td>
                                                                    <td>
                                                                        <span
                                                                            class="badge {{ $defaultBadge[$warehouse->default_warehouse] }} fw-semibold">{{ $default[$warehouse->default_warehouse] }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span
                                                                            class="badge {{ $verificationBadge[$warehouse->verification_status] }} fw-semibold">{{ $verificationStatus[$warehouse->verification_status] }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span
                                                                            class="badge {{ $badge[$warehouse->status] }} fw-semibold">{{ $status[$warehouse->status] }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <a aria-label="anchor"
                                                                            href="{{ route('warehouses-list.view', $warehouse->id) }}"
                                                                            class="btn btn-icon btn-sm bg-primary-subtle me-1"
                                                                            data-bs-toggle="tooltip"
                                                                            data-bs-original-title="View">
                                                                            <i
                                                                                class="mdi mdi-eye-outline fs-14 text-primary"></i>
                                                                        </a>
                                                                        <a aria-label="anchor"
                                                                            href="{{ route('warehouses-list.edit', $warehouse->id) }}"
                                                                            class="btn btn-icon btn-sm bg-warning-subtle me-1"
                                                                            data-bs-toggle="tooltip"
                                                                            data-bs-original-title="Edit">
                                                                            <i
                                                                                class="mdi mdi-pencil-outline fs-14 text-warning"></i>
                                                                        </a>
                                                                        @canroute('stock.index')<a href="{{ route('stock.index', ['warehouse_id' => $warehouse->id]) }}" class="btn btn-sm btn-light">Stock</a>@endcanroute
                                                                        @canroute('stock.history')<a href="{{ route('stock.history', ['warehouse_id' => $warehouse->id]) }}" class="btn btn-sm btn-light">History</a>@endcanroute
                                                                        @canroute('warehouse.updateStatus')
                                                                        <form style="display: inline-block" action="{{ route('warehouse.updateStatus', $warehouse->id) }}" method="POST">
                                                                            @csrf @method('PUT')
                                                                            <input type="hidden" name="default_warehouse" value="{{ $warehouse->default_warehouse }}"><input type="hidden" name="verification_status" value="{{ $warehouse->verification_status }}"><input type="hidden" name="status" value="{{ $warehouse->status === 'active' ? 'inactive' : 'active' }}">
                                                                            <button class="btn btn-sm btn-light">{{ $warehouse->status === 'active' ? 'Deactivate' : 'Activate' }}</button>
                                                                        </form>
                                                                        @endcanroute
                                                                        <form style="display: inline-block"
                                                                            action="{{ route('warehouse.delete', $warehouse->id) }}"
                                                                            method="POST"
                                                                            onsubmit="return confirm('Are you sure?')">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button type="submit"
                                                                                class="btn btn-icon btn-sm bg-danger-subtle delete-row"
                                                                                data-bs-toggle="tooltip"
                                                                                data-bs-original-title="Delete"><i
                                                                                    class="mdi mdi-delete fs-14 text-danger"></i>
                                                                            </button>
                                                                        </form>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endsection
