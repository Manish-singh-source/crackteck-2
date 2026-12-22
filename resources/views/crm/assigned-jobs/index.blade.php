@extends('crm/layouts/master')

@section('content')
    <div class="content">

        <!-- Start Content-->
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Assigned Jobs </h4>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body pt-0">
                            <ul class="nav nav-underline border-bottom pt-2">
                                @foreach ([null => 'All', 'pending' => 'Pending Issues', 'escalated' => 'Escalated', 'unresolved' => 'Unresolved', 'resolved' => 'Resolved'] as $key => $title)
                                    <li class="nav-item">
                                        <a class="nav-link p-2 {{ (string) $filter === (string) $key ? 'active' : '' }}"
                                            href="{{ route('assigned-jobs.index', $key ? ['filter' => $key] : []) }}">
                                            {{ $title }} ({{ $key ? $counts[$key] : $total }})
                                        </a>
                                    </li>
                                @endforeach
                            </ul>

                            <div class="tab-content text-muted">
                                <div class="tab-pane active show pt-4" id="all_customer" role="tabpanel">
                                    <div class="row">
                                        <div class="col-12">
                                            <div class="card shadow-none">
                                                <div class="card-body">
                                                    <table id="responsive-datatable"
                                                        class="table table-striped table-borderless dt-responsive nowrap">
                                                        <thead>
                                                            <tr>
                                                                <th>Sr. No.</th>
                                                                <th>Service Request Id</th>
                                                                <th>Service Type</th>
                                                                <th>Engineer Name</th>
                                                                <th>Customer Name</th>
                                                                <th>Assigned Date/Time</th>
                                                                <th>Status</th>
                                                                <th>Days Open</th>
                                                                <th>Latest Note</th>
                                                                <th>Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach ($jobs as $job)
                                                                <tr>
                                                                    <td>
                                                                        {{ $loop->iteration }}
                                                                    </td>
                                                                    <td>
                                                                        {{ $job->serviceRequest->request_id }}
                                                                    </td>
                                                                    <td>
                                                                        {{ ucwords(str_replace('_', ' ', $job->serviceRequest->service_type)) }}
                                                                    </td>
                                                                    <td>{{ $job->engineer->first_name }}
                                                                        {{ $job->engineer->last_name }}</td>
                                                                    <td>{{ $job->serviceRequest->customer->first_name }}
                                                                        {{ $job->serviceRequest->customer->last_name }}</td>
                                                                    <td>{{ \App\Helpers\DateFormat::formatDateTime($job->assigned_at) }}</td>
                                                                    <td>
                                                                        {{ ucwords(str_replace('_', ' ', $job->status)) }}
                                                                    </td>
                                                                    <td>
                                                                        {{ $job->status === 'resolved' ? '-' : (int) \Carbon\Carbon::parse($job->assigned_at ?? $job->created_at)->diffInDays(now()) }}
                                                                    </td>
                                                                    <td>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::afterLast($job->notes ?? '', "\n"), 60) ?: '-' }}</td>
                                                                    <td>
                                                                        <a class="btn btn-sm btn-primary"
                                                                            href="{{ route('assigned-jobs.view', $job->id) }}">View</a>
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
            </div> <!-- container-fluid -->
        </div> <!-- content -->
    @endsection
