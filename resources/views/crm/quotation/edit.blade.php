@extends('crm/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">
            <div class="bradcrumb pt-3 ps-2 bg-light">
                <div class="row">
                    <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ route('crm/index') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('quotation.index') }}">Quotation</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Edit Quotation</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="py-2">
                <h4 class="fs-18 fw-semibold m-0">Edit Quotation #{{ $quotation->quote_number }}</h4>
            </div>

            @include('crm.quotation._form')
        </div>
    </div>
@endsection
