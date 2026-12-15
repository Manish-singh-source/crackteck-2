@extends('crm/layouts/master')

@section('content')
    <style>
        @media print {
            .no-print, .app-sidebar-menu, .topbar-custom, footer {
                display: none !important;
            }
            .content-page, .content, .container-fluid {
                margin: 0 !important;
                padding: 0 !important;
            }
            .barcode-card {
                break-inside: avoid;
                border: 1px solid #333 !important;
            }
        }
    </style>

    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
                <div>
                    <h4 class="fs-18 fw-semibold m-0">Device Barcodes — Quotation {{ $quotation->quote_number }}</h4>
                    <small class="text-muted">
                        Client: {{ trim(($quotation->leadDetails?->customer?->first_name ?? '') . ' ' . ($quotation->leadDetails?->customer?->last_name ?? '')) ?: 'N/A' }}
                    </small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                        <i class="mdi mdi-printer me-1"></i> Print Labels
                    </button>
                    <a href="{{ route('quotation.barcodes.pdf', $quotation->id) }}" class="btn btn-outline-danger btn-sm">
                        <i class="mdi mdi-file-pdf-box me-1"></i> Download All (PDF)
                    </a>
                    <a href="{{ route('quotation.barcodes.word', $quotation->id) }}" class="btn btn-outline-primary btn-sm">
                        <i class="mdi mdi-file-word-box me-1"></i> Download All (Word)
                    </a>
                    <a href="{{ route('quotation.view', $quotation->id) }}" class="btn btn-outline-secondary btn-sm">
                        Back to Quotation
                    </a>
                </div>
            </div>

            @if ($quotation->products->whereNotNull('barcode_value')->isEmpty())
                <div class="alert alert-warning">
                    Barcodes are generated once the quotation is approved by the customer.
                </div>
            @else
                <div class="row g-3">
                    @foreach ($quotation->products as $product)
                        @if ($product->barcode_value)
                            <div class="col-md-4 col-sm-6">
                                <div class="card barcode-card border h-100">
                                    <div class="card-body text-center p-3">
                                        <div class="small text-muted mb-1">{{ $quotation->quote_number }} • {{ $product->device_type ?? $product->type ?? 'Device' }}</div>
                                        <h6 class="fw-bold mb-1">{{ $product->name }}</h6>
                                        <div class="small text-muted mb-2">
                                            {{ trim(($product->brand ?? '') . ' ' . ($product->model_no ?? '')) }}
                                            @if ($product->serial_number)
                                                <br>SN: <code>{{ $product->serial_number }}</code>
                                            @endif
                                        </div>

                                        @if ($product->barcode_image_url)
                                            <img src="{{ asset($product->barcode_image_url) }}"
                                                 alt="Barcode {{ $product->barcode_value }}"
                                                 class="img-fluid my-2"
                                                 style="max-height: 70px;">
                                        @endif

                                        <div class="fw-bold font-monospace">{{ $product->barcode_value }}</div>

                                        <div class="mt-2 no-print">
                                            <a href="{{ route('quotation.product.barcode.download', $product->id) }}"
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="mdi mdi-download me-1"></i> Download Barcode
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
