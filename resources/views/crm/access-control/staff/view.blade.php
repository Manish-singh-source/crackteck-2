@extends('crm/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">
            <div class="pt-2">
                <div class="pb-3 d-flex align-items-sm-center flex-sm-row flex-column">
                    <div class="flex-grow-1">
                        <h4 class="fs-18 fw-semibold m-0">{{ ucwords(str_replace('_', ' ', $staff->staff_role)) }} Details
                        </h4>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-12 col-lg-12 col-xl-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="widget-first">
                                    <div class="d-flex align-items-center gap-3 mb-2">
                                        <div class="overflow-hidden ms-md-4 ms-0">
                                            <h4 class="m-0 text-dark fs-20 mt-2 mt-md-0">{{ ucwords($staff->first_name) }}
                                                {{ ucwords($staff->last_name) }}</h4>
                                            <!-- <div class="mb-0 text-dark fs-15">John Doe</div> -->
                                            <p class="my-1 text-muted fs-16">
                                                {{ ucwords(str_replace('_', ' ', $staff->staff_role)) }}</p>
                                            <span class="fs-15">KYC Status: <span
                                                    class="badge bg-success-subtle text-success px-2 py-1 fs-13 fw-normal">{{ ucwords($staff->kyc_status) }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-4 col-xl">
                        <div class="card">
                            <div class="card-body">
                                <div class="widget-first">

                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center mb-2">
                                            <div
                                                class="p-2 border border-primary border-opacity-10 bg-primary-subtle rounded-2 me-2">
                                                <div class="bg-primary rounded-circle widget-size text-center">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                                        viewBox="0 0 24 24">
                                                        <path fill="#ffffff"
                                                            d="M12 4a4 4 0 0 1 4 4a4 4 0 0 1-4 4a4 4 0 0 1-4-4a4 4 0 0 1 4-4m0 10c4.42 0 8 1.79 8 4v2H4v-2c0-2.21 3.58-4 8-4">
                                                        </path>
                                                    </svg>
                                                </div>
                                            </div>
                                            <p class="mb-0 text-dark fs-15">Total Tasks</p>
                                        </div>
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $totalTasks ?? 0 }}</h3>
                                    </div>

                                    {{-- 
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $totalTasks ?? 0 }}</h3>
                                        <div class="text-center">
                                            <a href="{{ route('engineers.task') }}" class="btn btn-primary btn-sm">View</a>
                                        </div>
                                    </div> --}}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 col-lg-4 col-xl">
                        <div class="card">
                            <div class="card-body">
                                <div class="widget-first">

                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center mb-2">
                                            <div
                                                class="p-2 border border-secondary border-opacity-10 bg-secondary-subtle rounded-2 me-2">
                                                <div class="bg-secondary rounded-circle widget-size text-center">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                                        viewBox="0 0 24 24">
                                                        <path fill="#ffffff"
                                                            d="m10 17l-5-5l1.41-1.42L10 14.17l7.59-7.59L19 8m-7-6A10 10 0 0 0 2 12a10 10 0 0 0 10 10a10 10 0 0 0 10-10A10 10 0 0 0 12 2">
                                                        </path>
                                                    </svg>
                                                </div>
                                            </div>
                                            <p class="mb-0 text-dark fs-15">Tasks Completed</p>
                                        </div>
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $completedTasks ?? 0 }}</h3>
                                    </div>

                                    {{-- 
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $completedTasks ?? 0 }}</h3>
                                        <div class="text-center">
                                            <a href="{{ route('engineers.task') }}" class="btn btn-primary btn-sm">View</a>
                                        </div>
                                    </div> --}}

                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 col-lg-4 col-xl">
                        <div class="card">
                            <div class="card-body">
                                <div class="widget-first">

                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center mb-2">
                                            <div
                                                class="p-2 border border-danger border-opacity-10 bg-danger-subtle rounded-2 me-2">
                                                <div class="bg-danger rounded-circle widget-size text-center">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                                        viewBox="0 0 24 24">
                                                        <path fill="#ffffff"
                                                            d="M22 19H2v2h20zM4 15c0 .5.2 1 .6 1.4s.9.6 1.4.6V6c-.5 0-1 .2-1.4.6S4 7.5 4 8zm9.5-9h-3c0-.4.1-.8.4-1.1s.6-.4 1.1-.4c.4 0 .8.1 1.1.4c.2.3.4.7.4 1.1M7 6v11h10V6h-2q0-1.2-.9-2.1C13.2 3 12.8 3 12 3q-1.2 0-2.1.9T9 6zm11 11c.5 0 1-.2 1.4-.6s.6-.9.6-1.4V8c0-.5-.2-1-.6-1.4S18.5 6 18 6z">
                                                        </path>
                                                    </svg>
                                                </div>
                                            </div>
                                            <p class="mb-0 text-dark fs-15">Tasks Pending</p>
                                        </div>
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $pendingTasks ?? 0 }}</h3>
                                    </div>

                                    {{-- 
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $pendingTasks ?? 0}}</h3>
                                        <div class="text-center">
                                            <a href="{{ route('engineers.task') }}" class="btn btn-primary btn-sm">View</a>
                                        </div>
                                    </div> --}}

                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 col-lg-6 col-xl">
                        <div class="card">
                            <div class="card-body">
                                <div class="widget-first">

                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center mb-2">
                                            <div
                                                class="p-2 border border-warning border-opacity-10 bg-warning-subtle rounded-2 me-2">
                                                <div class="bg-warning rounded-circle widget-size text-center">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                                        viewBox="0 0 24 24">
                                                        <path fill="#ffffff"
                                                            d="M7 15h2c0 1.08 1.37 2 3 2s3-.92 3-2c0-1.1-1.04-1.5-3.24-2.03C9.64 12.44 7 11.78 7 9c0-1.79 1.47-3.31 3.5-3.82V3h3v2.18C15.53 5.69 17 7.21 17 9h-2c0-1.08-1.37-2-3-2s-3 .92-3 2c0 1.1 1.04 1.5 3.24 2.03C14.36 11.56 17 12.22 17 15c0 1.79-1.47 3.31-3.5 3.82V21h-3v-2.18C8.47 18.31 7 16.79 7 15">
                                                        </path>
                                                    </svg>
                                                </div>
                                            </div>
                                            <p class="mb-0 text-dark fs-15">Tasks In Progress</p>
                                        </div>
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $inProgressTasks ?? 0 }}</h3>
                                    </div>


                                    {{-- 
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h3 class="mb-0 fs-22 text-dark me-3">{{ $inProgressTasks ?? 0 }}</h3>

                                        <div class="text-muted">
                                            <a href="{{ route('engineers.task') }}" class="btn btn-primary btn-sm">View</a>
                                        </div>
                                    </div> --}}

                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body pt-0">
                                <ul class="nav nav-underline border-bottom pt-2" id="pills-tab" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <a class="nav-link active p-2" id="profile_about_tab" data-bs-toggle="tab"
                                            href="#profile_about" role="tab">
                                            <span class="d-block d-sm-none"><i class="mdi mdi-information"></i></span>
                                            <span class="d-none d-sm-block">Personal Information</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link p-2" id="profile_experience_tab" data-bs-toggle="tab"
                                            href="#profile_experience" role="tab">
                                            <span class="d-block d-sm-none"><i class="mdi mdi-sitemap-outline"></i></span>
                                            <span class="d-none d-sm-block">Professional</span>
                                        </a>
                                    </li>
                                    {{-- 
                                    <li class="nav-item">
                                        <a class="nav-link p-2" id="portfolio_education_tab" data-bs-toggle="tab"
                                            href="#profile_education" role="tab">
                                            <span class="d-block d-sm-none"><i class="mdi mdi-school"></i></span>
                                            <span class="d-none d-sm-block">Employment History</span>
                                        </a>
                                    </li>
                                    --}}
                                    <li class="nav-item">
                                        <a class="nav-link p-2" id="logsdetiles_tab" data-bs-toggle="tab"
                                            href="#logsdetiles" role="tab">
                                            <span class="d-block d-sm-none"><i class="mdi mdi-school"></i></span>
                                            <span class="d-none d-sm-block">Login Logs</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link p-2" id="servicehistory_tab" data-bs-toggle="tab"
                                            href="#servicehistory" role="tab">
                                            <span class="d-block d-sm-none"><i class="mdi mdi-history"></i></span>
                                            <span class="d-none d-sm-block">Service History ({{ $serviceHistory->count() }})</span>
                                        </a>
                                    </li>
                                    @if ($staff->staff_role == 'engineer')
                                        <li class="nav-item">
                                            <a class="nav-link p-2" id="stockinhand_tab" data-bs-toggle="tab"
                                                href="#stockinhand" role="tab">
                                                <span class="d-block d-sm-none"><i class="mdi mdi-school"></i></span>
                                                <span class="d-none d-sm-block">Stock In Hand</span>
                                            </a>
                                        </li>
                                    @endif
                                </ul>

                                <div class="tab-content text-muted">
                                    <div class="tab-pane active show pt-4" id="profile_about" role="tabpanel">
                                        <div class="row">
                                            <div class="col-md-12 col-sm-12 col-md-12 mb-4">

                                                <div class="card shadow-none p-lg-3">
                                                    <div class="border-bottom-dashed">
                                                        <div class="d-flex">
                                                            <h5 class="card-title flex-grow-1 mb-0">
                                                                Personal Information
                                                            </h5>
                                                        </div>
                                                    </div>

                                                    <div class="card-body">
                                                        <ul class="list-group list-group-flush">

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">
                                                                    Full Name :
                                                                </span>
                                                                <span>
                                                                    <span>{{ $staff->first_name }}
                                                                        {{ $staff->last_name }}</span><br>
                                                                </span>
                                                            </li>

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Contact No. :
                                                                </span>
                                                                <span>
                                                                    <div>{{ $staff->phone }} </div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">E-mail :
                                                                </span>
                                                                <span>
                                                                    <div>{{ $staff->email }}</div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Address :
                                                                </span>
                                                                <span>
                                                                    <div class="text-end">
                                                                        {{ $staff->address->address1 ?? '' }}</div>
                                                                    <div class="text-end">
                                                                        {{ $staff->address->address2 ?? '' }}</div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Status :</span>
                                                                <span>
                                                                    {{ ucwords($staff->status) }}
                                                                </span>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="tab-pane pt-4" id="profile_experience" role="tabpanel">
                                        <div class="row">
                                            <div class="col-md-12 col-sm-12 col-md-12 mb-4">
                                                <div class="card shadow-none p-lg-3">
                                                    <div class="border-bottom-dashed">
                                                        <div class="d-flex">
                                                            <h5 class="card-title flex-grow-1 mb-0">
                                                                Professional Information
                                                            </h5>
                                                        </div>
                                                    </div>

                                                    <div class="card-body">
                                                        <ul class="list-group list-group-flush">

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">
                                                                    Job Title :
                                                                </span>
                                                                <span>
                                                                    <span
                                                                        class="fw-bold text-dark">{{ ucwords(str_replace('_', ' ', $staff->staff_role)) }}</span><br>
                                                                </span>
                                                            </li>

                                                            {{-- 
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Department :
                                                                </span>
                                                                <span>
                                                                    <div>AMC Support Team</div>
                                                                </span>
                                                            </li> --}}
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Employee Type :

                                                                </span>
                                                                <span>{{ ucwords(str_replace('_', ' ', $staff->employment_type)) }}</span>
                                                            </li>

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Date of Joining :
                                                                </span>
                                                                <span>{{ Carbon\Carbon::parse($staff->joining_date)->format('d M Y') }}</span>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                </div>

                                            </div>

                                            @include('crm.access-control.staff.partials.documents')
                                            <div class="col-md-12 col-sm-12 col-md-12 mb-4">

                                                <div class="card shadow-none p-lg-3">
                                                    <div class="border-bottom-dashed">
                                                        <div class="d-flex">
                                                            <h5 class="card-title flex-grow-1 mb-0">
                                                                Skills and Certificates
                                                            </h5>
                                                        </div>
                                                    </div>

                                                    <div class="card-body">
                                                        <ul class="list-group list-group-flush">

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">
                                                                    Technical Skills :
                                                                </span>
                                                                <span>
                                                                    {{ implode(', ', json_decode($staff->workSkills->primary_skills ?? '[]')) ?: 'N/A' }}
                                                                </span>
                                                            </li>

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Qualification :
                                                                </span>
                                                                <span>
                                                                    <div>
                                                                        @if($staff->workSkills?->qualification == 'post-graduation')
                                                                            Post-Graduation Degree
                                                                        @elseif($staff->workSkills?->qualification == 'graduation')
                                                                            Graduation Degree
                                                                        @elseif($staff->workSkills?->qualification == '12')
                                                                            12th Marksheet
                                                                        @elseif($staff->workSkills?->qualification == '10')
                                                                            10th Marksheet
                                                                        @else
                                                                            N/A
                                                                        @endif
                                                                    </div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Qualification Certifications :
                                                                </span>
                                                                <span>
                                                                    @if (!empty($staff->workSkills?->qualification_certifications))
                                                                        <a href="{{ asset($staff->workSkills?->qualification_certifications) }}"
                                                                            target="_blank" class="btn btn-sm btn-outline-primary">
                                                                            View
                                                                        </a>
                                                                    @else
                                                                        N/A
                                                                    @endif
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Address Proof :
                                                                </span>
                                                                <span>
                                                                    @if (!empty($staff->workSkills?->address_proof))
                                                                        <a href="{{ asset($staff->workSkills?->address_proof) }}"
                                                                            target="_blank" class="btn btn-sm btn-outline-primary">
                                                                            View
                                                                        </a>
                                                                    @else
                                                                        N/A
                                                                    @endif
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Certifications :
                                                                </span>
                                                                <span>
                                                                    @if (!empty($staff->workSkills?->certifications))
                                                                        <a href="{{ asset($staff->workSkills?->certifications) }}"
                                                                            target="_blank" class="btn btn-sm btn-outline-primary">
                                                                            View
                                                                        </a>
                                                                    @else
                                                                        N/A
                                                                    @endif
                                                                </span>
                                                            </li>

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Experience :
                                                                </span>
                                                                <span>
                                                                    <div>{{ $staff->workSkills->experience ?? '0' }}
                                                                        Years</div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Languages Known :
                                                                </span>
                                                                <span>
                                                                    <div>
                                                                        {{ implode(', ', json_decode($staff->workSkills->languages_known ?? '[]')) ?: 'N/A' }}
                                                                    </div>
                                                                </span>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- 
                                    <div class="tab-pane pt-4" id="profile_education" role="tabpanel">
                                        <div class="row">
                                            <div class="col-md-12 col-sm-12 col-md-12 mb-4">

                                                <div class="card shadow-none p-lg-3">
                                                    <div class="border-bottom-dashed">
                                                        <div class="d-flex">
                                                            <h5 class="card-title flex-grow-1 mb-0">
                                                                Employment History
                                                            </h5>
                                                        </div>
                                                    </div>

                                                    <div class="card-body">
                                                        <ul class="list-group list-group-flush">

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">
                                                                    Previous Company :
                                                                </span>
                                                                <span>
                                                                    <span class="fw-bold text-dark">Hardware
                                                                        Maintenance</span><br>
                                                                </span>
                                                            </li>

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Duration of Employment
                                                                    :
                                                                </span>
                                                                <span>
                                                                    <div>CompTIA A+</div>
                                                                </span>
                                                            </li>

                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Job Title :
                                                                </span>
                                                                <span>
                                                                    <div>5 Years</div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Responsibilities :
                                                                </span>
                                                                <span>
                                                                    <div>English, Hindi, Marathi</div>
                                                                </span>
                                                            </li>
                                                            <li
                                                                class="list-group-item d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                                                <span class="fw-semibold text-break">Reason for Leaving :
                                                                </span>
                                                                <span>
                                                                    <div>NA</div>
                                                                </span>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div> --}}
                                    <div class="tab-pane" id="logsdetiles" role="tabpanel">
                                        <div class="row">
                                            <div class="col-md-12 col-sm-12 col-md-12 mb-4">

                                                <div class="card shadow-none p-lg-3">


                                                    <div class="tab-content text-muted">
                                                        <div class="tab-pane active show" id="all_customer"
                                                            role="tabpanel">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="card shadow-none">
                                                                        <div class="card-body">
                                                                            <table id="responsive-datatable"
                                                                                class="table table-striped table-borderless dt-responsive nowrap">
                                                                                <thead>
                                                                                    <tr>
                                                                                        <th>Login Time</th>
                                                                                        <th>Logout Time</th>
                                                                                        <th>Last Activity</th>
                                                                                        <th>IP Address</th>
                                                                                        <th>Device</th>
                                                                                        <th>Status</th>
                                                                                        <th>Security</th>
                                                                                    </tr>
                                                                                </thead>

                                                                                <tbody>
                                                                                    @forelse($loginLogs as $log)
                                                                                        <tr>
                                                                                            <td>
                                                                                                {{ $log->login_at?->format('d M Y h:i A') ?? 'N/A' }}
                                                                                            </td>

                                                                                            <td>
                                                                                                {{ $log->logout_at?->format('d M Y h:i A') ?? 'Still Logged In' }}
                                                                                            </td>

                                                                                            <td>
                                                                                                {{ $log->last_activity_at?->format('d M Y h:i A') ?? 'N/A' }}
                                                                                            </td>

                                                                                            <td>{{ $log->ip_address ?? 'N/A' }}
                                                                                            </td>

                                                                                            <td>{{ $log->device_name ?? 'Unknown Device' }}
                                                                                            </td>

                                                                                            <td>
                                                                                                @if ($log->login_successful)
                                                                                                    <span
                                                                                                        class="badge bg-success">Successful</span>
                                                                                                @else
                                                                                                    <span
                                                                                                        class="badge bg-danger">Failed</span>
                                                                                                @endif
                                                                                            </td>

                                                                                            <td>
                                                                                                @if ($log->is_suspicious)
                                                                                                    <span
                                                                                                        class="badge bg-warning text-dark">
                                                                                                        Suspicious
                                                                                                    </span>
                                                                                                @else
                                                                                                    <span
                                                                                                        class="badge bg-secondary">
                                                                                                        Normal
                                                                                                    </span>
                                                                                                @endif
                                                                                            </td>
                                                                                        </tr>
                                                                                    @empty
                                                                                        <tr>
                                                                                            <td colspan="7"
                                                                                                class="text-center">No
                                                                                                Login Logs Found</td>
                                                                                        </tr>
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
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Every case this person worked on, with a link to the case --}}
                                    <div class="tab-pane pt-4" id="servicehistory" role="tabpanel">
                                        <div class="table-responsive">
                                            <table class="table table-hover align-middle">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Assigned On</th>
                                                        <th>Case</th>
                                                        <th>Type</th>
                                                        <th>Customer</th>
                                                        <th>Role in Case</th>
                                                        <th>Assignment</th>
                                                        <th>Case Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse ($serviceHistory as $entry)
                                                        @php
                                                            $case = $entry['case'];
                                                            $caseUrl = route($case->service_type === 'amc' ? 'service-request.view-amc-service-request' : 'service-request.view-quick-service-request', $case->id);
                                                        @endphp
                                                        <tr>
                                                            <td>{{ $entry['date'] ? \Carbon\Carbon::parse($entry['date'])->format('d M Y, h:i A') : 'N/A' }}</td>
                                                            <td>
                                                                <a href="{{ $caseUrl }}" class="fw-semibold link-primary">#{{ $case->request_id }}</a>
                                                                <div class="text-muted small">{{ ucwords(str_replace('_', ' ', (string) $case->service_type)) }}</div>
                                                            </td>
                                                            <td><span class="badge bg-light text-dark">{{ $entry['kind'] }}</span></td>
                                                            <td>{{ trim(($case->customer->first_name ?? '') . ' ' . ($case->customer->last_name ?? '')) ?: 'N/A' }}</td>
                                                            <td>{{ $entry['role'] }}</td>
                                                            <td>{{ $entry['role_status'] ?? '—' }}</td>
                                                            <td>{{ ucwords(str_replace('_', ' ', (string) $case->status)) }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="7" class="text-center text-muted py-4">No service cases yet.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <div class="tab-pane" id="stockinhand" role="tabpanel">
                                        <div class="row">
                                            <div class="col-md-12 col-sm-12 col-md-12 mb-4">

                                                <div class="card shadow-none p-lg-3">


                                                    <div class="tab-content text-muted">
                                                        <div class="tab-pane active show" id="all_customer"
                                                            role="tabpanel">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="card shadow-none">
                                                                        <div class="card-body">
                                                                            <table id="responsive-datatable"
                                                                                class="table table-striped table-borderless dt-responsive nowrap">
                                                                                <thead>
                                                                                    <tr>
                                                                                        <th>Product Name</th>
                                                                                        <th>Quantity</th>
                                                                                        <th>Service ID</th>
                                                                                        <th>Customer Name</th>
                                                                                        <th>Picked Date</th>
                                                                                        <th>Assignment Type</th>
                                                                                        <th>Issue Type</th>
                                                                                        <th>Status</th>
                                                                                        <th>Action</th>
                                                                                    </tr>
                                                                                </thead>
                                                                                <tbody>
                                                                                    @forelse($stockInHand as $data)
                                                                                        <tr>
                                                                                            <td>
                                                                                                {{ $data->product->product_name }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ $data->requested_quantity }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ $data->serviceRequest->request_id }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ $data->serviceRequest->customer->first_name }}
                                                                                                {{ $data->serviceRequest->customer->last_name }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ $data->picked_at ?? 'N/A' }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ $data->assigned_person_type ?? 'N/A' }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ $data->reason ?? 'N/A' }}
                                                                                            </td>
                                                                                            <td>
                                                                                                {{ ucwords(str_replace('_', ' ', $data->status)) }}
                                                                                            </td>
                                                                                            <td>
                                                                                                <a href="{{ route('spare-parts-requests.view', $data->id) }}"
                                                                                                    class="btn btn-primary btn-sm">View</a>
                                                                                            </td>
                                                                                        </tr>
                                                                                    @empty
                                                                                        <tr>
                                                                                            <td colspan="10"
                                                                                                class="text-center text-muted py-4">
                                                                                                No tasks assigned yet</td>
                                                                                        </tr>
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

    @push('scripts')
        <script>
            $(document).ready(function() {
                // CSRF token setup for AJAX
                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    }
                });

                // Handle approve task button click
                $('.approve-task-btn').on('click', function() {
                    const button = $(this);
                    const assignmentId = button.data('assignment-id');
                    const row = button.closest('tr');

                    // Confirm approval
                    if (!confirm('Are you sure you want to approve this task?')) {
                        return;
                    }

                    // Disable button and show loading
                    button.prop('disabled', true);
                    button.html('<i class="bx bx-loader bx-spin"></i> Approving...');

                    // Send AJAX request
                    $.ajax({
                        url: '{{ route('staff.approve.task') }}',
                        type: 'POST',
                        data: {
                            assignment_id: assignmentId
                        },
                        success: function(response) {
                            if (response.success) {
                                // Show success message
                                const alertHtml = `
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    ${response.message}
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            `;
                                $('.card-body').prepend(alertHtml);

                                // Update the approval status column
                                const statusCell = row.find('td:eq(5)');
                                statusCell.html(`
                                <span class="badge bg-success-subtle text-success">
                                    <i class="bx bx-check-circle"></i> Approved
                                </span>
                                <br><small class="text-muted">${response.approved_at}</small>
                            `);

                                // Remove the approve button
                                button.remove();

                                // Remove warning highlight if present
                                row.removeClass('table-warning');

                                // Auto-dismiss alert after 5 seconds
                                setTimeout(function() {
                                    $('.alert-success').fadeOut('slow', function() {
                                        $(this).remove();
                                    });
                                }, 5000);
                            } else {
                                alert('Error: ' + response.message);
                                button.prop('disabled', false);
                                button.html('<i class="bx bx-check"></i> Approve');
                            }
                        },
                        error: function(xhr) {
                            let errorMessage = 'An error occurred while approving the task.';
                            if (xhr.responseJSON && xhr.responseJSON.message) {
                                errorMessage = xhr.responseJSON.message;
                            }

                            const alertHtml = `
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                ${errorMessage}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        `;
                            $('.card-body').prepend(alertHtml);

                            button.prop('disabled', false);
                            button.html('<i class="bx bx-check"></i> Approve');

                            // Auto-dismiss alert after 5 seconds
                            setTimeout(function() {
                                $('.alert-danger').fadeOut('slow', function() {
                                    $(this).remove();
                                });
                            }, 5000);
                        }
                    });
                });

                // Initialize tooltips
                $('[data-bs-toggle="tooltip"]').tooltip();
            });
        </script>
    @endpush
@endsection
