@extends('warehouse/layouts/master')

@section('content')
    <div class="content">

        <!-- Start Content-->
        <div class="container-fluid">   

            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">     
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Add Vendor</h4>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <form action="{{ route('vendor_list.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('POST')
                        <p class="text-muted"><span class="text-danger">*</span> Required fields</p>
                        <div class="row">
                            <div class="col-lg-12">
                                <div class="card">
                                    <div class="card-header border-bottom-dashed">
                                        <div class="row g-4 align-items-center">
                                            <div class="col-sm">
                                                <h5 class="card-title mb-0">
                                                    Vendor Information
                                                </h5>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'Company Name',
                                                    'name' => 'company_name',
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Company Name',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'First Name',
                                                    'name' => 'first_name',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter First Name',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [ 
                                                    'label' => 'Last Name', 
                                                    'name' => 'last_name',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Last Name',
                                                ])
                                            </div>

                                            <div class="col-4">     
                                                @include('components.form.input', [
                                                    'label' => 'Phone number',
                                                    'name' => 'phone',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Phone number',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'Email',
                                                    'name' => 'email',
                                                    'required' => true,
                                                    'type' => 'email',
                                                    'placeholder' => 'Enter Email',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'Address 1',
                                                    'name' => 'address1',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Address 1',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'Address 2',
                                                    'name' => 'address2',
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Address 2',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'City',
                                                    'name' => 'city',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter City',
                                                ])
                                            </div>  

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'State',
                                                    'name' => 'state',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter State',
                                                ])
                                            </div>  

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'Country',
                                                    'name' => 'country',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Country',
                                                ])
                                            </div>  

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'Pincode',
                                                    'name' => 'pincode',
                                                    'required' => true,
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter Pincode',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'GST No',
                                                    'name' => 'gst_no',
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter GST No',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.input', [
                                                    'label' => 'PAN No',
                                                    'name' => 'pan_no',
                                                    'type' => 'text',
                                                    'placeholder' => 'Enter PAN No',
                                                ])
                                            </div>

                                            <div class="col-4">
                                                @include('components.form.select', [
                                                    'label' => 'Status',
                                                    'name' => 'status',
                                                    'required' => true,
                                                    'value' => 'active',
                                                    'options' => [
                                                        'inactive' => 'Inactive',
                                                        'active' => 'Active',
                                                    ],
                                                ])
                                            </div>
                                            <div class="col-12">@include('components.form.input', ['label' => 'Remarks', 'name' => 'remarks', 'type' => 'text', 'placeholder' => 'Payment terms, contact times, notes'])</div>
                                        </div>
                                    </div>
                                </div>

                            </div>

                            <div class="col-lg-12">
                                <div class="text-start mb-3">
                                    <button type="submit" class="btn btn-success w-sm waves ripple-light">
                                        Submit
                                    </button> 
                                    {{-- <a href="{{ route('pincodes.index') }}"
                                        class="btn btn-success w-sm waves ripple-light">Submit</a> --}}
                                </div>
                            </div>

                        </div>
                    </form>
                </div>
            </div>
        </div> 
    </div> 
@endsection
