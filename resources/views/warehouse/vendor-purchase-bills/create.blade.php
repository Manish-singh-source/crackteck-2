@extends('warehouse/layouts/master')

@section('content')

    <div class="content">

        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Create Vendor Invoice</h4>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Vendor Invoice Details</h5>
                        </div>
                        <div class="card-body">
                            @if ($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="mb-0">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <form action="{{ route('vendor.store') }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                @method('POST')
                                <div class="row g-3 pb-3">

                                    <div class="col-4">
                                        @include('components.form.select', [
                                            'label' => 'Vendor Name',
                                            'name' => 'vendor_id',
                                            'required' => true,
                                            'options' => $vendors->pluck('first_name', 'id')->prepend('--Select Vendor--', 0),
                                        ])
                                    </div>

                                    <div class="col-4">
                                        @include('components.form.input', [
                                            'label' => 'PO Number (Optional)',
                                            'name' => 'po_number',
                                            'type' => 'text',
                                            'placeholder' => 'Enter PO Number',
                                        ])
                                    </div>

                                    <div class="col-4">
                                        @include('components.form.input', [
                                            'label' => 'Invoice Number',
                                            'name' => 'invoice_number',
                                            'required' => true,
                                            'type' => 'text',   
                                            'placeholder' => 'Enter Invoice Number',
                                        ])
                                    </div>

                                    <div class="col-4">
                                        @include('components.form.input', [
                                            'label' => 'Invoice PDF',
                                            'name' => 'invoice_pdf',
                                            'type' => 'file',
                                            'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png',
                                        ])
                                    </div>      

                                    <div class="col-4"> 
                                        @include('components.form.input', [
                                            'label' => 'Purchase Date',
                                            'name' => 'purchase_date',
                                            'type' => 'date',
                                            'placeholder' => 'Enter Purchase Date',
                                        ])
                                    </div>  

                                    <div class="col-4">     
                                        @include('components.form.input', [
                                            'label' => 'Invoice Due Date',
                                            'name' => 'po_amount_due_date',
                                            'type' => 'date',
                                            'placeholder' => 'Enter Invoice Due Date',
                                        ])
                                    </div>  

                                    <div class="col-4">     
                                        @include('components.form.input', [
                                            'label' => 'Invoice Amount',
                                            'name' => 'po_amount',
                                            'type' => 'number',
                                            'placeholder' => 'Enter Invoice Amount',
                                        ])
                                    </div>  

                                    <div class="col-4">     
                                        @include('components.form.input', [
                                            'label' => 'Invoice Amount Paid',
                                            'name' => 'po_amount_paid',
                                            'type' => 'number',
                                            'placeholder' => 'Enter Invoice Amount Paid',
                                        ])
                                    </div>  

                                    {{-- GST on the bill (input tax credit) --}}
                                    <div class="col-4"><label class="form-label">Taxable value (₹)</label><input type="number" step="0.01" min="0" name="taxable_amount" class="form-control" value="{{ old('taxable_amount') }}" placeholder="Amount before GST"></div>
                                    <div class="col-4"><label class="form-label">GST on bill (₹)</label><input type="number" step="0.01" min="0" name="tax_amount" class="form-control" value="{{ old('tax_amount') }}" placeholder="CGST + SGST or IGST"></div>
                                    <div class="col-4"><label class="form-label">Vendor GSTIN</label><input name="vendor_gstin" maxlength="15" class="form-control text-uppercase" value="{{ old('vendor_gstin') }}" placeholder="27ABCDE1234F1Z5"></div>

                                    {{-- 
                                    <div class="col-4">     
                                        @include('components.form.input', [
                                            'label' => 'PO Amount Pending',    
                                            'name' => 'po_amount_pending',
                                            'type' => 'number', 
                                            'placeholder' => 'Enter PO Amount Pending',
                                        ])
                                    </div>
                                    --}}

                                    <div class="col-4">     
                                        @include('components.form.select', [
                                            'label' => 'Invoice Status',
                                            'name' => 'po_status',          
                                            'options' => [
                                                'pending' => 'Pending',
                                                'approved' => 'Approved',
                                                'rejected' => 'Rejected',
                                                'cancelled' => 'Cancelled',
                                            ],
                                        ])
                                    </div>

                                    <div class="col-12">
                                        <div class="text-start">
                                            <button type="submit" class="btn btn-primary">
                                                Submit
                                            </button>
                                            <a href="{{ route('vendor.index') }}" class="btn btn-secondary ms-2">
                                                Cancel
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>


@endsection
