@extends('crm/layouts/master')

@section('content')

    <div class="content">
        <div class="container-fluid">

            <div class="row py-3">

                <div class="col-12">
                    <div class="card sticky-side-div">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex align-items-center">
                                <h5 class="card-title mb-0 flex-grow-1">
                                    Customer Details
                                </h5>
                            </div>
                        </div>


                        <div class="card-body">
                            {{-- Customer Info Table --}}
                            <div class="row">
                                <div class="col-12 mb-3 d-flex justify-content-between align-items-start">
                                    <h4 class="mb-0">{{ $customer->first_name }} {{ $customer->last_name }}</h4>
                                    @canroute('customer.edit')
                                    <a href="{{ route('customer.edit', $customer->id) }}"
                                        class="btn btn-sm btn-primary">Edit</a>
                                    @endcanroute
                                </div>

                                <div class="col-12">
                                    <table class="table table-bordered table-striped align-middle">
                                        <tbody>
                                            <tr>
                                                <th style="width: 20%;">Customer Code</th>
                                                <td>{{ $customer->customer_code }}</td>
                                            </tr>
                                            <tr>
                                                <th style="width: 20%;">Profile Image</th>
                                                <td>
                                                    @if ($customer->profile)
                                                        <img src="{{ asset('storage/' . $customer->profile) }}"
                                                            alt="Profile Image" class="img-fluid rounded"
                                                            style="width: 80px; height: 80px; object-fit: cover;">
                                                    @else
                                                        <span class="text-muted">No Image</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <th style="width: 20%;">Name</th>
                                                <td>{{ $customer->first_name }} {{ $customer->last_name }}</td>
                                            </tr>
                                            <tr>
                                                <th>Joining Date</th>
                                                <td>{{ $customer->created_at->format('d M Y') }}</td>
                                            </tr>
                                            <tr>
                                                <th>Total Branch</th>
                                                <td>{{ $customer->branches->count() }}</td>
                                            </tr>
                                            <tr>
                                                <th>Account Type</th>
                                                <td>{{ ucfirst($customer->account_type ?? 'individual') }}</td>
                                            </tr>
                                            <tr>
                                                <th>Email</th>
                                                <td class="text-break">{{ $customer->email }}</td>
                                            </tr>
                                            <tr>
                                                <th>Phone</th>
                                                <td>{{ $customer->phone }}</td>
                                            </tr>
                                            <tr>
                                                <th>Status</th>
                                                <td>
                                                    <span class="badge bg-{{ $customer->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($customer->status ?? 'N/A') }}</span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {{-- Branch Information Table --}}
                            <div class="row mt-4">
                                <div class="col-12">
                                    <h6 class="mb-3 fw-bold">Branch Information</h6>

                                    @if ($customer->branches && $customer->branches->count() > 0)
                                        <table class="table table-bordered table-striped align-middle">
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th>Branch Name</th>
                                                    <th>Primary</th>
                                                    <th>Address</th>
                                                    <th>City</th>
                                                    <th>State</th>
                                                    <th>Country</th>
                                                    <th>Pincode</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($customer->branches as $index => $branch)
                                                    <tr>
                                                        <td>{{ $index + 1 }}</td>
                                                        <td>{{ $branch->branch_name }}</td>
                                                        <td>
                                                            @if ($branch->is_primary)
                                                                <span class="badge bg-success">Primary</span>
                                                            @else
                                                                <span class="badge bg-secondary">Secondary</span>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            {{ $branch->address1 }}
                                                            @if ($branch->address2)
                                                                {{ $branch->address2 }}
                                                            @endif
                                                        </td>
                                                        <td>{{ $branch->city }}</td>
                                                        <td>{{ $branch->state }}</td>
                                                        <td>{{ $branch->country }}</td>
                                                        <td>{{ $branch->pincode }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    @else
                                        <div class="alert alert-info">
                                            <i class="mdi mdi-information-outline"></i>
                                            No branch information available for this customer.
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="col-12">
                    @include('crm.customer.partials.account')
                    @include('crm.customer.partials.history')
                </div>

            </div>

        </div>
    </div> <!-- content -->

@endsection
