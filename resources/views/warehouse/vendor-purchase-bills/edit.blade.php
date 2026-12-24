@extends('warehouse/layouts/master')

@section('content')

<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Edit Vendor Invoice</h4>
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

                        <form action="{{ route('vendor.update', $vendorPurchaseBill->id) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @method('PUT')

                            <div class="row g-3 pb-3">
                                {{-- vendor_id --}}
                                <div class="col-4">
                                    @include('components.form.select', [
                                        'label'   => 'Vendor Name',
                                        'name'    => 'vendor_id',
                                        'options' => $vendors->pluck('first_name', 'id')->prepend('--Select Vendor--', 0),
                                        'model'   => $vendorPurchaseBill,
                                    ])
                                </div>

                                {{-- po_number --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'       => 'PO Number (Optional)',
                                        'name'        => 'po_number',
                                        'type'        => 'text',
                                        'placeholder' => 'Enter PO Number',
                                        'model'       => $vendorPurchaseBill,
                                    ])
                                </div>

                                {{-- invoice_number --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'       => 'Invoice Number',
                                        'required'    => true,
                                        'name'        => 'invoice_number',
                                        'type'        => 'text',
                                        'placeholder' => 'Enter Invoice Number',
                                        'model'       => $vendorPurchaseBill,
                                    ])
                                </div>

                                {{-- invoice_pdf --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'  => 'Invoice PDF',
                                        'name'   => 'invoice_pdf',
                                        'type'   => 'file',
                                        'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png',
                                    ])
                                    @if($vendorPurchaseBill->invoice_pdf)
                                        <small class="text-info d-block mt-1">
                                            Current file:
                                            <a href="{{ asset($vendorPurchaseBill->invoice_pdf) ?? '#' }}" target="_blank">
                                                View Current Invoice
                                            </a>
                                        </small>
                                    @endif
                                </div>

                                {{-- purchase_date --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'       => 'Purchase Date',
                                        'name'        => 'purchase_date',
                                        'type'        => 'date',
                                        'placeholder' => 'Enter Purchase Date',
                                        'model'       => $vendorPurchaseBill,
                                    ])
                                </div>

                                {{-- po_amount_due_date --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'       => 'Invoice Due Date',
                                        'name'        => 'po_amount_due_date',
                                        'type'        => 'date',
                                        'placeholder' => 'Enter Invoice Due Date',
                                        'model'       => $vendorPurchaseBill,
                                    ])
                                </div>

                                {{-- po_amount --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'       => 'Invoice Amount',
                                        'name'        => 'po_amount',
                                        'type'        => 'number',
                                        'placeholder' => 'Enter Invoice Amount',
                                        'model'       => $vendorPurchaseBill,
                                    ])
                                </div>

                                {{-- po_amount_paid --}}
                                <div class="col-4">
                                    @include('components.form.input', [
                                        'label'       => 'Invoice Amount Paid',
                                        'name'        => 'po_amount_paid',
                                        'type'        => 'number',
                                        'placeholder' => 'Enter Invoice Amount Paid',
                                        'model'       => $vendorPurchaseBill,
                                    ])
                                </div>


                                {{-- GST on the bill (input tax credit) --}}
                                <div class="col-4"><label class="form-label">Taxable value (₹)</label><input type="number" step="0.01" min="0" name="taxable_amount" class="form-control" value="{{ old('taxable_amount', $vendorPurchaseBill->taxable_amount) }}" placeholder="Amount before GST"></div>
                                <div class="col-4"><label class="form-label">GST on bill (₹)</label><input type="number" step="0.01" min="0" name="tax_amount" class="form-control" value="{{ old('tax_amount', $vendorPurchaseBill->tax_amount) }}" placeholder="CGST + SGST or IGST"></div>
                                <div class="col-4"><label class="form-label">Vendor GSTIN</label><input name="vendor_gstin" maxlength="15" class="form-control text-uppercase" value="{{ old('vendor_gstin', $vendorPurchaseBill->vendor_gstin) }}" placeholder="27ABCDE1234F1Z5"></div>

                                {{-- po_status --}}
                                <div class="col-4">
                                    @include('components.form.select', [
                                        'label'   => 'Invoice Status',
                                        'name'    => 'po_status',
                                        'options' => [
                                            'pending' => 'Pending',
                                            'approved' => 'Approved',
                                            'rejected' => 'Rejected',
                                            'cancelled' => 'Cancelled',
                                        ],
                                        'model'   => $vendorPurchaseBill,
                                    ])
                                </div>

                                <div class="col-12">
                                    <div class="text-start">
                                        <button type="submit" class="btn btn-primary">
                                            Update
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
