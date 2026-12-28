@extends('crm/layouts.master')

@section('content')
@php
    $profileStaff = Auth::guard('staff_web')->user();
    $profileAvatar = $profileStaff?->avatar;
    $profileAvatarUrl = $profileAvatar
        ? (\Illuminate\Support\Str::startsWith($profileAvatar, ['http://', 'https://']) ? $profileAvatar : asset($profileAvatar))
        : asset('assets/images/users/user-13.jpg');
@endphp
<div class="content">

    <!-- Start Content-->
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Profile</h4>
            </div>

            <!-- <div class="text-end">
                <ol class="breadcrumb m-0 py-0">
                    <li class="breadcrumb-item"><a href="javascript: void(0);">Components</a></li>
                    <li class="breadcrumb-item active">Profile</li>
                </ol>
            </div> -->
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="align-items-center">

                            <div class="hando-main-sections">
                                <div class="hando-profile-main">
                                    <img src="{{ $profileAvatarUrl }}" class="rounded-circle img-fluid avatar-xxl img-thumbnail float-start" alt="Profile image">

                                    <span class="sil-profile_main-pic-change img-thumbnail">
                                        <i class="mdi mdi-camera text-white"></i>
                                    </span>
                                </div>

                                <div class="overflow-hidden ms-md-4 ms-0">
                                    <h4 class="m-0 text-dark fs-20 my-2 mt-md-0">{{ Auth::guard('staff_web')->user()->first_name .' '. Auth::guard('staff_web')->user()->last_name ?? 'Guest' }}</h4>
                                    {{-- <p class="my-1 text-muted fs-16">
                                        <span class="badge bg-primary-subtle text-primary px-2 py-1 fs-13 fw-normal">
                                            Superadmin
                                        </span>
                                    </p> --}}
                                    <p>
                                        <span class="fw-bold">Contact No:</span> {{ Auth::guard('staff_web')->user()->phone }}
                                        <br>
                                        <span class="fw-bold">E-mail:</span> {{ Auth::guard('staff_web')->user()->email }}
                                    </p>
                                    <p>
                                    </p>
                                </div>
                            </div>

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
                                <a class="nav-link active p-2" id="setting_tab" data-bs-toggle="tab" href="#profile_setting" role="tab">
                                    <span class="d-block d-sm-none"><i class="mdi mdi-information"></i></span>
                                    <span class="d-none d-sm-block">Setting</span>
                                </a>
                            </li>
                        </ul>

                        <div class="tab-content text-muted">
                            <div class="tab-pane active pt-4" id="profile_setting" role="tabpanel">
                                <div class="row">

                                    <div class="row">
                                        <div class="col-lg-6 col-xl-6">
                                            <div class="card border">

                                                <div class="card-header">
                                                    <div class="row align-items-center">
                                                        <div class="col">
                                                            <h4 class="card-title mb-0">Personal Information</h4>
                                                        </div><!--end col-->
                                                    </div>
                                                </div>

                                                <div class="card-body">
                                                    <form action="{{ route('staff.profile.update') }}" method="POST" enctype="multipart/form-data">
                                                        @csrf
                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label" for="avatar">Profile Image</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <input class="form-control" type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp">
                                                                <small class="text-muted">JPG, PNG or WEBP. Maximum 2 MB.</small>
                                                            </div>
                                                        </div>
                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">First Name</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <input class="form-control" type="text" 
                                                                    name="first_name"
                                                                    value="{{ old('first_name', Auth::guard('staff_web')->user()->first_name) }}">
                                                            </div>
                                                        </div>

                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">Last Name</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <input class="form-control" type="text" 
                                                                    name="last_name"
                                                                    value="{{ old('last_name', Auth::guard('staff_web')->user()->last_name) }}">
                                                            </div>
                                                        </div>

                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">Contact Phone</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <div class="input-group">
                                                                    <span class="input-group-text"><i class="mdi mdi-phone-outline"></i></span>
                                                                    <input class="form-control" type="text" 
                                                                        name="phone"
                                                                        placeholder="Phone" 
                                                                        value="{{ old('phone', Auth::guard('staff_web')->user()->phone) }}">
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">Email Address</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <div class="input-group">
                                                                    <span class="input-group-text"><i class="mdi mdi-email"></i></span>
                                                                    <input type="text" class="form-control" 
                                                                        name="email"
                                                                        value="{{ old('email', Auth::guard('staff_web')->user()->email) }}"
                                                                        placeholder="Email">
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="form-group mb-3 row">
                                                            <div class="text-end">
                                                                <button type="submit" class="btn btn-sm btn-success">Update</button>
                                                            </div>
                                                        </div>
                                                    </form>
                                                </div><!--end card-body-->
                                            </div>
                                        </div>

                                        <div class="col-lg-6 col-xl-6">
                                            <div class="card border mb-0">

                                                <div class="card-header">
                                                    <div class="row align-items-center">
                                                        <div class="col">
                                                            <h4 class="card-title mb-0">Change Password</h4>
                                                        </div><!--end col-->
                                                    </div>
                                                </div>

                                                <div class="card-body mb-0">
                                                    <form action="{{ route('staff.password.update') }}" method="POST" id="passwordForm">
                                                        @csrf
                                                        
                                                        @php
                                                            $hasPassword = !empty(Auth::guard('staff_web')->user()->password);
                                                        @endphp
                                                        
                                                        @if($hasPassword)
                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">Old Password</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <input class="form-control" type="password" name="old_password" placeholder="Old Password">
                                                            </div>
                                                        </div>
                                                        @endif
                                                        
                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">New Password</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <input class="form-control" type="password" name="new_password" placeholder="New Password">
                                                            </div>
                                                        </div>
                                                        <div class="form-group mb-3 row">
                                                            <label class="form-label">Confirm Password</label>
                                                            <div class="col-lg-12 col-xl-12">
                                                                <input class="form-control" type="password" name="new_password_confirmation" placeholder="Confirm Password">
                                                            </div>
                                                        </div>

                                                        <div class="form-group row">
                                                            <div class="col-lg-12 col-xl-12">
                                                                <button type="submit" class="btn btn-primary mb-2 mb-md-0">Change Password</button>
                                                                <button type="button" class="btn btn-danger">Cancel</button>
                                                            </div>
                                                        </div>

                                                    </form>
                                                </div><!--end card-body-->
                                            </div>
                                        </div>

                                        <div class="col-12 mt-4">
                                            <div class="card border mb-0">
                                                <div class="card-header">
                                                    <h4 class="card-title mb-0">Staff Documents</h4>
                                                    <small class="text-muted">Upload JPG, PNG, or PDF files up to 5 MB each.</small>
                                                </div>
                                                <div class="card-body">
                                                    <form action="{{ route('staff.profile.documents.update') }}" method="POST" enctype="multipart/form-data">
                                                        @csrf
                                                        <div class="row mb-2">
                                                            <div class="col-md-3 mb-3">
                                                                <label class="form-label" for="aadhar_number">Aadhaar Number</label>
                                                                <input class="form-control" type="text" id="aadhar_number" name="aadhar_number" maxlength="12" value="{{ old('aadhar_number', $profileStaff->aadharDetails?->aadhar_number) }}">
                                                            </div>
                                                            <div class="col-md-3 mb-3">
                                                                <label class="form-label" for="pan_number">PAN Number</label>
                                                                <input class="form-control" type="text" id="pan_number" name="pan_number" maxlength="10" value="{{ old('pan_number', $profileStaff->panDetails?->pan_number) }}">
                                                            </div>
                                                            <div class="col-md-3 mb-3">
                                                                <label class="form-label" for="bank_acc_holder_name">Bank Account Holder</label>
                                                                <input class="form-control" type="text" id="bank_acc_holder_name" name="bank_acc_holder_name" value="{{ old('bank_acc_holder_name', $profileStaff->bankDetails?->bank_acc_holder_name) }}">
                                                            </div>
                                                            <div class="col-md-3 mb-3">
                                                                <label class="form-label" for="bank_acc_number">Bank Account Number</label>
                                                                <input class="form-control" type="text" id="bank_acc_number" name="bank_acc_number" value="{{ old('bank_acc_number', $profileStaff->bankDetails?->bank_acc_number) }}">
                                                            </div>
                                                            <div class="col-md-3 mb-3">
                                                                <label class="form-label" for="bank_name">Bank Name</label>
                                                                <input class="form-control" type="text" id="bank_name" name="bank_name" value="{{ old('bank_name', $profileStaff->bankDetails?->bank_name) }}">
                                                            </div>
                                                            <div class="col-md-3 mb-3">
                                                                <label class="form-label" for="ifsc_code">IFSC Code</label>
                                                                <input class="form-control" type="text" id="ifsc_code" name="ifsc_code" value="{{ old('ifsc_code', $profileStaff->bankDetails?->ifsc_code) }}">
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            @php
                                                                $documentFields = [
                                                                    ['name' => 'passbook_pic', 'label' => 'Passbook', 'current' => $profileStaff->bankDetails?->passbook_pic],
                                                                    ['name' => 'qualification_certifications', 'label' => 'Qualification Certificate', 'current' => $profileStaff->workSkills?->qualification_certifications],
                                                                    ['name' => 'address_proof', 'label' => 'Address Proof', 'current' => $profileStaff->workSkills?->address_proof],
                                                                    ['name' => 'aadhar_front_path', 'label' => 'Aadhaar Front', 'current' => $profileStaff->aadharDetails?->aadhar_front_path],
                                                                    ['name' => 'aadhar_back_path', 'label' => 'Aadhaar Back', 'current' => $profileStaff->aadharDetails?->aadhar_back_path],
                                                                    ['name' => 'pan_card_front_path', 'label' => 'PAN Card Front', 'current' => $profileStaff->panDetails?->pan_card_front_path],
                                                                    ['name' => 'pan_card_back_path', 'label' => 'PAN Card Back', 'current' => $profileStaff->panDetails?->pan_card_back_path],
                                                                    ['name' => 'driving_license_front_path', 'label' => 'Driving Licence Front', 'current' => $profileStaff->vehicleDetails?->driving_license_front_path],
                                                                    ['name' => 'driving_license_back_path', 'label' => 'Driving Licence Back', 'current' => $profileStaff->vehicleDetails?->driving_license_back_path],
                                                                    ['name' => 'police_certificate', 'label' => 'Police Verification Certificate', 'current' => $profileStaff->policeVerification?->police_certificate],
                                                                ];
                                                            @endphp
                                                            @foreach($documentFields as $document)
                                                                <div class="col-md-6 mb-3">
                                                                    <label class="form-label" for="{{ $document['name'] }}">{{ $document['label'] }}</label>
                                                                    <input class="form-control" type="file" id="{{ $document['name'] }}" name="{{ $document['name'] }}" accept=".jpg,.jpeg,.png,.pdf">
                                                                    @if($document['current'])
                                                                        <a href="{{ asset($document['current']) }}" target="_blank" class="small text-primary d-inline-block mt-1">View current document</a>
                                                                    @else
                                                                        <small class="text-muted d-block mt-1">No document uploaded</small>
                                                                    @endif
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                        <button type="submit" class="btn btn-primary">Upload Documents</button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </div>
                            </div> <!-- end education -->

                        </div>
                        <!-- Tab panes -->
                    </div>
                </div>
            </div>
        </div>
    </div> <!-- container-fluid -->
</div> <!-- content -->

<script>
    // Show validation errors
    @if($errors->any())
        @foreach($errors->all() as $error)
            toastr.error('{{ $error }}');
        @endforeach
    @endif

    // Show success message
    @if(session('success'))
        toastr.success('{{ session('success') }}');
    @endif

    // Show error message
    @if(session('error'))
        toastr.error('{{ session('error') }}');
    @endif
</script>
@endsection
