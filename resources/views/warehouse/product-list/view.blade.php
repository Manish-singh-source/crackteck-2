@extends('warehouse/layouts/master')

@section('content')

    <div class="content">
        <div class="container-fluid">

            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Product Details & Serial Numbers</h4>
                    <p class="text-muted">{{ (int) $product->stock_quantity }} {{ $product->unit }} in stock · {{ \App\Models\Product::TYPES[$product->product_type] }}</p>
                </div>
                <div>
                    <a href="{{ route('product-list.edit', $product->id) }}" class="btn btn-primary">Edit Product</a>
                    @canroute('stock.show')<a href="{{ route('stock.show', $product->id) }}" class="btn btn-outline-primary">Stock Details</a>@endcanroute
                    @canroute('serials.index')@if ($product->isSerialized())<a href="{{ route('serials.index', ['product_id' => $product->id]) }}" class="btn btn-outline-primary">Serials &amp; Warranty</a>@endif @endcanroute
                    @canroute('product-list.destroy')
                        <form action="{{ route('product-list.destroy', $product->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this product?')">@csrf @method('DELETE')<button class="btn btn-outline-danger">Delete</button></form>
                    @endcanroute
                    <a href="{{ route('products.index') }}" class="btn btn-secondary">Back to List</a>
                </div>
            </div>

            @include('crm.partials.flash')

            <div class="row">
                <div class="col-lg-8">
                    <!-- Vendor Information -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Vendor Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Vendor Name:</label>
                                        <p class="text-muted">
                                            {{ trim(($product->vendor?->first_name ?? '') . ' ' . ($product->vendor?->last_name ?? '')) ?: 'N/A' }}
                                            <span>{{ $product->vendor ? ' : ' . ($product->vendor->vendor_code ?? 'N/A') : '' }}</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">PO Number:</label>
                                        <p class="text-muted">{{ $product->vendorPurchaseOrder->po_number ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Invoice Number:</label>
                                        <p class="text-muted">{{ $product->vendorPurchaseOrder->invoice_number ?? 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Purchase Date:</label>
                                        <p class="text-muted">
                                            {{ $product->vendorPurchaseOrder?->purchase_date ? $product->vendorPurchaseOrder?->purchase_date : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Bill Due Date:</label>
                                        <p class="text-muted">
                                            {{ $product->vendorPurchaseOrder?->po_amount_due_date ? $product->vendorPurchaseOrder?->po_amount_due_date : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Bill Amount:</label>
                                        <p class="text-muted">
                                            {{ $product->vendorPurchaseOrder?->po_amount ? '₹' . number_format($product->vendorPurchaseOrder?->po_amount, 2) : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Basic Product Information -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Basic Product Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Warehouse:</label>
                                        <p class="text-muted">{{ $product->warehouse?->name ?? 'N/A' }}
                                            <br><span class="small"><i class="mdi mdi-map-marker"></i> Rack: {{ $product->rack?->label() ?? 'Not put away' }}</span></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Product Name:</label>
                                        <p class="text-muted">{{ $product->product_name ?? 'N/A'}}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">SKU:</label>
                                        <p class="text-muted">{{ $product->sku ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">HSN Code:</label>
                                        <p class="text-muted">{{ $product->hsn_code ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Brand:</label>
                                        <p class="text-muted">{{ $product->brand->name ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Model No:</label>
                                        <p class="text-muted">{{ $product->model_no ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Parent Category:</label>
                                        <p class="text-muted">{{ $product->parentCategorie?->name ?? 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Sub Category:</label>
                                        <p class="text-muted">{{ $product->subCategorie?->name ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Brand Warranty:</label>
                                        <p class="text-muted">{{ $product->brand_warranty ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Company Warranty:</label>
                                        <p class="text-muted">{{ $product->company_warranty ?? 'N/A' }}</p>
                                    </div>
                                </div>                            </div>
                        </div>
                    </div>

                    <!-- Product Details -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Product Details</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="fw-semibold">Short Description:</label>
                                <div class="text-muted">
                                    {!! $product->short_description ?? 'N/A' !!}
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="fw-semibold">Full Description:</label>
                                <div class="text-muted">
                                    {!! $product->full_description ?? 'N/A' !!}
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="fw-semibold">Technical Specification:</label>
                                <div class="text-muted">
                                    {!! $product->technical_specification ?? 'N/A' !!}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Product Serial Numbers -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h5 class="card-title mb-0">Product Serial Numbers</h5>
                                    <p class="text-muted mb-0">Each product item with unique serial number</p>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="print-selected-barcodes">
                                        <i class="mdi mdi-printer me-1"></i>Print Selected
                                    </button>
                                    <a href="{{ route('product-list.print-barcodes', $product->id) }}" target="_blank" class="btn btn-primary btn-sm">
                                        <i class="mdi mdi-printer me-1"></i>Print All
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th><input type="checkbox" id="select-all-barcodes" aria-label="Select all barcodes"></th>
                                            <th>SR No</th>
                                            <th>Product Name</th>
                                            <th>Auto Generated Serial</th>
                                            <th>Manual Serial Number</th>
                                            <th>Barcode</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($product->productSerials as $index => $serial)
                                            <tr id="serial-row-{{ $serial->id }}">
                                                <td><input type="checkbox" class="barcode-selection" value="{{ $serial->id }}" aria-label="Select {{ $serial->final_serial }}"></td>
                                                <td>
                                                    <span>{{ $index + 1 }}</span>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        @if ($product->main_product_image)
                                                            <img src="{{ asset($product->main_product_image) }}"
                                                                alt="{{ $product->product_name }}" width="100"
                                                                height="40" class="img-fluid rounded me-2">
                                                        @else
                                                            <div class="bg-light rounded d-flex align-items-center justify-content-center me-2"
                                                                style="width: 40px; height: 40px;">
                                                                <i class="mdi mdi-package-variant text-muted"></i>
                                                            </div>
                                                        @endif
                                                        <div>
                                                            <div class="fw-semibold">{{ $product->product_name ?? 'N/A' }}</div>
                                                            <div class="text-muted small">SKU: {{ $product->sku ?? 'N/A' }}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>{{ $serial->auto_generated_serial ?? 'N/A'}}</td>
                                                <td>{{ $serial->manual_serial ?? 'N/A' }}</td>
                                                <td>
                                                    @if ($serial->barcode_url)
                                                        <img src="{{ asset($serial->barcode_url) }}"
                                                            alt="Barcode for {{ $serial->final_serial }}" width="200">
                                                        <div class="d-flex flex-wrap gap-1 mt-2">
                                                            <button type="button" class="btn btn-sm btn-outline-primary print-barcode-btn"
                                                                data-barcode-url="{{ asset($serial->barcode_url) }}"
                                                                data-serial-number="{{ $serial->final_serial }}"
                                                                data-product-name="{{ $product->product_name }}">
                                                                <i class="mdi mdi-printer me-1"></i>Print
                                                            </button>
                                                            <a href="{{ asset($serial->barcode_url) }}" class="btn btn-sm btn-outline-secondary"
                                                                download="barcode-{{ $serial->final_serial }}.png">
                                                                <i class="mdi mdi-download me-1"></i>Download
                                                            </a>
                                                        </div>
                                                    @else
                                                        <span class="text-muted">Barcode unavailable</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <div class="d-flex flex-wrap gap-2">
                                                    {{-- Edit button --}}
                                                    <button type="button" class="btn btn-sm btn-warning edit-serial-btn"
                                                        data-serial-id="{{ $serial->id }}">
                                                        <i class="mdi mdi-pencil"></i>
                                                    </button>
                                                    {{-- Scrap button --}}
                                                    <button type="button" class="btn btn-sm btn-danger scrap-serial-btn"
                                                        data-serial-id="{{ $serial->id }}"
                                                        data-serial-number="{{ $serial->auto_generated_serial }}">
                                                        <i class="mdi mdi-recycle"></i>
                                                    </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="text-center">No serial numbers found.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">

                    <!-- Pricing Information -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Pricing Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Cost Price:</label>
                                        <p class="text-muted">
                                            {{ $product->cost_price ? '₹' . number_format($product->cost_price, 2) : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Selling Price:</label>
                                        <p class="text-muted">
                                            {{ $product->selling_price ? '₹' . number_format($product->selling_price, 2) : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Discount Price:</label>
                                        <p class="text-muted">
                                            {{ $product->discount_price ? '₹' . number_format($product->discount_price, 2) : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Tax Rate:</label>
                                        <p class="text-muted">{{ $product->tax ? $product->tax . '%' : 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Final Price:</label>
                                        <p class="text-muted">{{ $product->final_price ? $product->final_price : 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Inventory Information -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Inventory Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Stock Quantity:</label>
                                        <p class="text-muted">{{ $product->stock_quantity ?? 0 }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Stock Status:</label>
                                        @php
                                            $status = [
                                                'in_stock' => 'In Stock',
                                                'out_of_stock' => 'Out of Stock',
                                                'low_stock' => 'Low Stock',
                                                'scrap' => 'Scrap',
                                            ];
                                            $badgeClasses = [
                                                'in_stock' => 'bg-success-subtle text-success',
                                                'out_of_stock' => 'bg-danger-subtle text-danger',
                                                'low_stock' => 'bg-warning-subtle text-warning',
                                                'scrap' => 'bg-secondary-subtle text-secondary',
                                            ];
                                            $stockStatus = $status[$product->stock_status] ?? null;
                                            $badgeClass = $badgeClasses[$product->stock_status] ?? 'bg-secondary-subtle text-secondary';
                                        @endphp
                                        <p class="text-muted">
                                            <span
                                                class="badge {{ $badgeClass }}">{{ $stockStatus ?? 'Out of Stock' }}</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6"><label class="fw-semibold">Unit:</label><p class="text-muted">{{ $product->unit }}</p></div>
                                <div class="col-md-6"><label class="fw-semibold">Minimum Stock Alert:</label><p class="text-muted">{{ $product->alertLevel() }}</p></div>
                            </div>
                            @foreach ($product->warehouseStocks->where('quantity', '!=', 0) as $ws)
                                <div class="d-flex justify-content-between border-top py-1"><span>{{ $ws->warehouse?->name }}</span><strong>{{ $ws->quantity }}</strong></div>
                            @endforeach
                        </div>
                    </div>

                    <!-- Product Images -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Product Images</h5>
                        </div>
                        <div class="card-body">
                            @if ($product->main_product_image)
                                <div class="mb-3">
                                    <label class="fw-semibold">Main Product Image:</label>
                                    <div class="mt-2">
                                        <img src="{{ asset($product->main_product_image) }}" alt="Main Product Image"
                                            class="img-fluid rounded" style="max-height: 200px;">
                                    </div>
                                </div>
                            @endif

                            @php
                                // Handle both JSON and comma-separated string
                                $images = [];
                                if ($product->additional_product_images) {
                                    if (is_array($product->additional_product_images)) {
                                        $images = $product->additional_product_images;
                                    } else {
                                        // Try JSON decode
                                        $decoded = json_decode($product->additional_product_images, true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $images = $decoded;
                                        } else {
                                            // Fallback: comma-separated string
                                            $images = explode(',', $product->additional_product_images);
                                        }
                                    }
                                }
                            @endphp

                            @if (!empty($images))
                                <div class="mb-3">
                                    <label class="fw-semibold">Additional Images:</label>
                                    <div class="row mt-2">
                                        @foreach ($images as $image)
                                            <div class="col-6 mb-2">
                                                <img src="{{ asset(trim($image)) }}" alt="Additional Image"
                                                    class="img-fluid rounded" style="max-height: 100px;">
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif


                            @if ($product->datasheet_manual)
                                <div class="mb-3">
                                    <label class="fw-semibold">Datasheet/Manual:</label>
                                    <div class="mt-2">
                                        <a href="{{ asset($product->datasheet_manual) }}" target="_blank"
                                            class="btn btn-sm btn-outline-primary">
                                            <i class="mdi mdi-file-pdf-outline"></i> Download PDF
                                        </a>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Product Variations -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Product Variations</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                @if (is_array($product?->variation_options))
                                    @foreach ($product?->variation_options as $key => $attribute)
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="fw-semibold">{{ $key }}:</label>
                                                <p class="text-muted">
                                                    @if (is_array($attribute))
                                                        @foreach ($attribute as $value)
                                                            {{ $value }},
                                                        @endforeach
                                                    @endif
                                                </p>
                                            </div>
                                        </div>
                                    @endforeach
                                @else
                                    <div class="col-12">
                                        <p class="text-muted">No variations available for this product.</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                    </div>

                    <!-- Shipping Information -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Shipping Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Weight:</label>
                                        <p class="text-muted">{{ $product->weight ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Dimensions:</label>
                                        <p class="text-muted">{{ $product->dimensions ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Shipping Time:</label>
                                        <p class="text-muted">{{ $product->shipping_time ?? 'N/A' }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Cash on Delivery (COD):</label>
                                        <p class="text-muted">
                                            @if ($product->cod == 'yes')
                                                <span class="badge bg-success">Yes</span>
                                            @elseif($product->cod == 'no')
                                                <span class="badge bg-secondary">No</span>
                                            @else
                                                N/A
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Installation:</label>
                                        <p class="text-muted">
                                            @if ($product->installation == 'yes')
                                                <span class="badge bg-success">Yes</span>
                                            @elseif($product->installation == 'no')
                                                <span class="badge bg-secondary">No</span>
                                            @else
                                                N/A
                                            @endif
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Product Status -->
                    <div class="card">
                        <div class="card-header border-bottom-dashed">
                            <h5 class="card-title mb-0">Product Status</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Status:</label>
                                        <p class="text-muted">
                                            <span
                                                class="badge {{ $product->status == 'active' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} fw-semibold">
                                                {{ $product->status == 'active' ? 'Active' : 'Inactive' }}
                                            </span>
                                        </p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Created Date:</label>
                                        <p class="text-muted">{{ $product->created_at->format('d M Y, h:i A') }}</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="fw-semibold">Last Updated:</label>
                                        <p class="text-muted">{{ $product->updated_at->format('d M Y, h:i A') }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div> <!-- content -->

    <!-- Edit Serial Modal -->
    <div class="modal fade" id="editSerialModal" tabindex="-1" aria-labelledby="editSerialModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editSerialModalLabel">Edit Serial Number</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editSerialForm">
                    @csrf
                    <input type="hidden" id="editSerialId" name="serial_id">
                    <div class="modal-body" style="background-color: #fff; padding: 20px;">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Auto Generated Serial</label>
                                    <input type="text" class="form-control" id="editAutoSerial" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Manual Serial</label>
                                    <input type="text" class="form-control" id="editManualSerial"
                                        name="manual_serial">
                                    <div class="invalid-feedback" id="manual_serial_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Cost Price <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" class="form-control" id="editCostPrice"
                                        name="cost_price" required>
                                    <div class="invalid-feedback" id="cost_price_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Selling Price <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" class="form-control" id="editSellingPrice"
                                        name="selling_price" required>
                                    <div class="invalid-feedback" id="selling_price_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Discount Price</label>
                                    <input type="number" step="0.01" class="form-control" id="editDiscountPrice"
                                        name="discount_price">
                                    <div class="invalid-feedback" id="discount_price_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Tax (%)</label>
                                    <input type="number" step="0.01" class="form-control" id="editTax"
                                        name="tax">
                                    <div class="invalid-feedback" id="tax_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Final Price <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" class="form-control" id="editFinalPrice"
                                        name="final_price" required>
                                    <div class="invalid-feedback" id="final_price_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Status <span class="text-danger">*</span></label>
                                    <select class="form-select" id="editStatus" disabled title="The status follows the stock steps: issue, transfer, damage, sale">
                                        <option value="inactive">Inactive</option>
                                        <option value="active">Active</option>
                                        <option value="sold">Sold</option>
                                        <option value="scrap">Scrap</option>
                                    </select>
                                    <div class="invalid-feedback" id="status_error"></div>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">Main Product Image</label>
                                    <input type="file" class="form-control" id="editMainImage"
                                        name="main_product_image" accept="image/*">
                                    <div class="mt-2" id="currentMainImage"></div>
                                    <div class="invalid-feedback" id="main_product_image_error"></div>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">Additional Product Images</label>
                                    <input type="file" class="form-control" id="editAdditionalImages"
                                        name="additional_product_images[]" accept="image/*" multiple>
                                    <div class="mt-2" id="currentAdditionalImages"></div>
                                    <div class="invalid-feedback" id="additional_product_images_error"></div>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">Variations</label>
                                    <textarea class="form-control" id="editVariations" name="variations" rows="3"
                                        placeholder='{"color": "Red", "size": "Large"}'></textarea>
                                    <small class="text-muted">Enter variations in JSON format</small>
                                    <div class="invalid-feedback" id="variations_error"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="editSerialSubmitBtn">
                            <span class="spinner-border spinner-border-sm d-none" role="status"
                                aria-hidden="true"></span>
                            <i class="mdi mdi-content-save me-1"></i>
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scrap Serial Modal -->
    <div class="modal fade" id="scrapSerialModal" tabindex="-1" aria-labelledby="scrapSerialModalLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="scrapSerialModalLabel">Scrap Serial Number</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="scrapSerialForm">
                    @csrf
                    <div class="modal-body" style="background-color: #fff; padding: 20px;">
                        <div class="alert alert-warning">
                            <i class="mdi mdi-alert-circle-outline me-2"></i>
                            The unit leaves available stock now. It is scrapped after someone approves it in Damaged Stock.
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Serial Number</label>
                            <input type="text" class="form-control" id="scrapSerialNumber" readonly>
                            <input type="hidden" id="scrapSerialId" name="serial_ids">
                        </div>
                        <div class="mb-3">
                            <label for="scrapReason" class="form-label">Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="scrapReason" name="reason" rows="3"
                                placeholder="Enter the reason for scrapping this serial number" required></textarea>
                            <div class="invalid-feedback" id="reason_error"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" id="scrapSerialSubmitBtn">
                            <span class="spinner-border spinner-border-sm d-none" role="status"
                                aria-hidden="true"></span>
                            <i class="mdi mdi-delete me-1"></i>
                            Scrap Serial
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    <script>
        function saveSerial(serialId) {
            const manualSerialInput = document.getElementById(`manual-serial-${serialId}`);
            const saveBtn = document.querySelector(`[data-serial-id="${serialId}"]`);
            const currentSerialSpan = document.getElementById(`current-serial-${serialId}`);

            // Show loading state
            const originalBtnText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="mdi mdi-loading mdi-spin"></i> Saving...';
            saveBtn.disabled = true;

            // Prepare data
            const formData = new FormData();
            formData.append('serial_id', serialId);
            formData.append('manual_serial', manualSerialInput.value.trim());
            formData.append('_token', '{{ csrf_token() }}');

            // Make AJAX request
            fetch('{{ route('product-list.save-serial') }}', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update current serial display
                        currentSerialSpan.textContent = data.data.final_serial;

                        // Update the status indicator
                        const row = document.getElementById(`serial-row-${serialId}`);
                        const statusElement = row.querySelector('small');

                        if (data.data.is_manual) {
                            statusElement.innerHTML = '<i class="mdi mdi-check-circle"></i> Using manual serial';
                            statusElement.className = 'text-success';
                        } else {
                            statusElement.innerHTML = '<i class="mdi mdi-auto-fix"></i> Using auto-generated serial';
                            statusElement.className = 'text-muted';
                        }

                        // Show success message
                        showAlert('success', data.message);
                    } else {
                        // Show error message
                        showAlert('error', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showAlert('error', 'An error occurred while saving the serial number');
                })
                .finally(() => {
                    // Reset button state
                    saveBtn.innerHTML = originalBtnText;
                    saveBtn.disabled = false;
                });
        }

        function showAlert(type, message) {
            // Create alert element
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type === 'success' ? 'success' : 'danger'} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                <i class="mdi mdi-${type === 'success' ? 'check-circle' : 'alert-circle'}-outline me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;

            // Insert at the top of the content
            const content = document.querySelector('.content .container-fluid');
            content.insertBefore(alertDiv, content.firstChild);

            // Auto remove after 5 seconds
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        // Edit serial function
        function editSerial(serialId) {
            // Clear previous errors
            document.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
            document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

            // Fetch serial data
            const url = "{{ route('product-list.get-serial-data', ':id') }}".replace(':id', serialId);
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const serial = data.data;

                        // Populate form fields
                        document.getElementById('editSerialId').value = serial.id;
                        document.getElementById('editAutoSerial').value = serial.auto_generated_serial || '';
                        document.getElementById('editManualSerial').value = serial.manual_serial || '';
                        document.getElementById('editCostPrice').value = serial.cost_price || '';
                        document.getElementById('editSellingPrice').value = serial.selling_price || '';
                        document.getElementById('editDiscountPrice').value = serial.discount_price || '';
                        document.getElementById('editTax').value = serial.tax || '';
                        document.getElementById('editFinalPrice').value = serial.final_price || '';
                        document.getElementById('editStatus').value = serial.status || 'active';

                        // Handle variations (JSON)
                        if (serial.variations) {
                            document.getElementById('editVariations').value = typeof serial.variations === 'string' ?
                                serial.variations :
                                JSON.stringify(serial.variations, null, 2);
                        } else {
                            document.getElementById('editVariations').value = '';
                        }

                        // Display current main image
                        const mainImageDiv = document.getElementById('currentMainImage');
                        if (serial.main_product_image) {
                            mainImageDiv.innerHTML =
                                `<img src="{{ asset('') }}${serial.main_product_image}" alt="Main Image" class="img-thumbnail" style="max-height: 100px;">`;
                        } else {
                            mainImageDiv.innerHTML = '<small class="text-muted">No image uploaded</small>';
                        }

                        // Display current additional images
                        const additionalImagesDiv = document.getElementById('currentAdditionalImages');
                        if (serial.additional_product_images && serial.additional_product_images.length > 0) {
                            let imagesHtml = '<div class="d-flex flex-wrap gap-2">';
                            serial.additional_product_images.forEach(img => {
                                imagesHtml +=
                                    `<img src="{{ asset('') }}${img}" alt="Additional Image" class="img-thumbnail" style="max-height: 80px;">`;
                            });
                            imagesHtml += '</div>';
                            additionalImagesDiv.innerHTML = imagesHtml;
                        } else {
                            additionalImagesDiv.innerHTML = '<small class="text-muted">No additional images</small>';
                        }

                        // Show modal
                        const modal = new bootstrap.Modal(document.getElementById('editSerialModal'));
                        modal.show();
                    } else {
                        showAlert('error', data.message || 'Failed to load serial data');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showAlert('error', 'An error occurred while loading serial data');
                });
        }

        // Scrap serial function
        function scrapSerial(serialNumber, serialId) {
            // Set modal data
            document.getElementById('scrapSerialNumber').value = serialNumber;
            document.getElementById('scrapSerialId').value = serialNumber;
            document.getElementById('scrapReason').value = '';

            // Clear previous errors
            document.getElementById('reason_error').textContent = '';
            document.getElementById('scrapReason').classList.remove('is-invalid');

            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('scrapSerialModal'));
            modal.show();
        }

        // Add Enter key support for serial inputs
        document.addEventListener('DOMContentLoaded', function() {
            const serialInputs = document.querySelectorAll('.serial-input');

            serialInputs.forEach(input => {
                input.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        const serialId = this.id.replace('manual-serial-', '');
                        saveSerial(serialId);
                    }
                });
            });

            // Handle edit button clicks
            document.querySelectorAll('.edit-serial-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const serialId = this.getAttribute('data-serial-id');
                    editSerial(serialId);
                });
            });

            // Handle scrap button clicks
            document.querySelectorAll('.scrap-serial-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const serialId = this.getAttribute('data-serial-id');
                    const serialNumber = this.getAttribute('data-serial-number');
                    scrapSerial(serialNumber, serialId);
                });
            });

            // Print one barcode label at a time, without the rest of the page.
            document.querySelectorAll('.print-barcode-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const printWindow = window.open('', '_blank', 'width=500,height=400');

                    if (!printWindow) {
                        showAlert('error', 'Please allow pop-ups to print the barcode.');
                        return;
                    }

                    const documentToPrint = printWindow.document;
                    documentToPrint.title = `Barcode - ${this.dataset.serialNumber}`;
                    documentToPrint.head.innerHTML = '<style>body{font-family:Arial,sans-serif;text-align:center;margin:30px}.barcode{max-width:100%;height:auto}.serial{font-size:16px;font-weight:700;margin:12px 0 0}.product{font-size:14px;margin:0 0 12px;color:#555}@media print{body{margin:0}}</style>';

                    const productName = documentToPrint.createElement('p');
                    productName.className = 'product';
                    productName.textContent = this.dataset.productName;
                    const barcode = documentToPrint.createElement('img');
                    barcode.className = 'barcode';
                    barcode.src = this.dataset.barcodeUrl;
                    barcode.alt = `Barcode for ${this.dataset.serialNumber}`;
                    const serialNumber = documentToPrint.createElement('p');
                    serialNumber.className = 'serial';
                    serialNumber.textContent = this.dataset.serialNumber;

                    documentToPrint.body.append(productName, barcode, serialNumber);
                    barcode.addEventListener('load', () => {
                        printWindow.focus();
                        printWindow.print();
                    });
                });
            });

            // Handle edit serial form submission
            document.getElementById('editSerialForm').addEventListener('submit', function(e) {
                e.preventDefault();

                const form = this;
                const submitBtn = document.getElementById('editSerialSubmitBtn');
                const spinner = submitBtn.querySelector('.spinner-border');

                // Clear previous errors
                document.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
                document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

                // Show loading state
                submitBtn.disabled = true;
                spinner.classList.remove('d-none');

                // Prepare form data
                const formData = new FormData(form);

                fetch('{{ route('product-list.update-serial') }}', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        // Hide loading state
                        submitBtn.disabled = false;
                        spinner.classList.add('d-none');

                        if (data.success) {
                            // Show success message
                            showAlert('success', data.message);

                            // Close modal
                            const modal = bootstrap.Modal.getInstance(document.getElementById(
                                'editSerialModal'));
                            modal.hide();

                            // Reload page to show updated data
                            setTimeout(() => {
                                location.reload();
                            }, 1000);
                        } else {
                            // Show validation errors
                            if (data.errors) {
                                Object.keys(data.errors).forEach(key => {
                                    const errorElement = document.getElementById(
                                        `${key}_error`);
                                    const inputElement = document.querySelector(
                                        `[name="${key}"]`);
                                    if (errorElement && inputElement) {
                                        errorElement.textContent = data.errors[key][0];
                                        inputElement.classList.add('is-invalid');
                                    }
                                });
                            }
                            showAlert('error', data.message || 'Validation failed');
                        }
                    })
                    .catch(error => {
                        // Hide loading state
                        submitBtn.disabled = false;
                        spinner.classList.add('d-none');

                        console.error('Error:', error);
                        showAlert('error', 'An error occurred while updating the serial number');
                    });
            });

            // Handle scrap serial form submission
            (document).ready(function() {
                // Handle scrap product form submission
                $('#scrapProductForm').on('submit', function(e) {
                    e.preventDefault();
                    const form = $(this);
                    const submitBtn = $('#scrapSubmitBtn');
                    const spinner = submitBtn.find('.spinner-border');
                    console.log(form.serialize());
                    // Clear previous errors
                    $('.is-invalid').removeClass('is-invalid');
                    $('.invalid-feedback').text('');

                    // Show loading state
                    submitBtn.prop('disabled', true);
                    spinner.removeClass('d-none');

                    $.ajax({
                        url: '{{ route('scrap-items.add-to-scrap') }}',
                        method: 'POST',
                        data: form.serialize(),
                        success: function(response) {
                            // Hide loading state first
                            submitBtn.prop('disabled', false);
                            spinner.addClass('d-none');

                            if (response.success) {
                                // Show success message
                                toastr.success(response.message);

                                // Reset form and close modal
                                form[0].reset();
                                $('#addScrapModal').modal('hide');

                                // Reload page to show updated data
                                setTimeout(function() {
                                    location.reload();
                                }, 1000);
                            } else {
                                toastr.error(response.message);
                            }
                        },
                        error: function(xhr) {
                            console.log(xhr.responseJSON);
                            // Hide loading state first
                            submitBtn.prop('disabled', false);
                            spinner.addClass('d-none');

                            if (xhr.status === 422) {
                                // Validation errors
                                const errors = xhr.responseJSON.errors;
                                Object.keys(errors).forEach(function(key) {
                                    $('#' + key).addClass('is-invalid');
                                    $('#' + key + '_error').text(errors[key][
                                        0
                                    ]);
                                });
                            } else {
                                toastr.error(
                                    'An error occurred while processing your request.'
                                );
                            }
                        }
                    });
                });

                // Handle restore product
                $('.restore-btn').on('click', function() {
                    const scrapId = $(this).data('scrap-id');
                    const button = $(this);

                    if (confirm('Are you sure you want to restore this product?')) {
                        button.prop('disabled', true);

                        $.ajax({
                            url: '{{ route('scrap-items.remove-from-scrap', ':id') }}'
                                .replace(':id',
                                    scrapId),
                            method: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}'
                            },
                            success: function(response) {
                                if (response.success) {
                                    // toastr.success(response.message);
                                    location.reload();
                                    // Remove the row from table
                                    button.closest('tr').fadeOut(function() {
                                        $(this).remove();

                                        // Check if table is empty and reload if needed
                                        if ($('tbody tr:visible').length ===
                                            0) {
                                            setTimeout(function() {
                                                location.reload();
                                            }, 1000);
                                        }
                                    });
                                } else {
                                    console.log(response)
                                    button.prop('disabled', false);
                                }
                            },
                            error: function(xhr) {
                                console.log(xhr.responseJSON)
                                toastr.error(
                                    'An error occurred while restoring the product.'
                                );
                                button.prop('disabled', false);
                            }
                        });
                    }
                });
            });

        });

        // Handle scrap serial form submission
        $('#scrapSerialForm').on('submit', function(e) {
            e.preventDefault();
            const form = $(this);
            const submitBtn = $('#scrapSerialSubmitBtn');
            const spinner = submitBtn.find('.spinner-border');

            console.log(form.serialize());
            // Clear previous errors
            $('.invalid-feedback').text('');
            $('.is-invalid').removeClass('is-invalid');

            // Show loading state
            submitBtn.prop('disabled', true);
            spinner.removeClass('d-none');

            $.ajax({
                url: '{{ route('scrap-items.add-to-scrap') }}',
                method: 'POST',
                data: form.serialize(),
                success: function(response) {
                    // Hide loading state first
                    submitBtn.prop('disabled', false);
                    spinner.addClass('d-none');

                    if (response.success) {
                        // Close modal
                        $('#scrapSerialModal').modal('hide');

                        // Reload page to show updated data
                        setTimeout(function() {
                            location.reload();
                        }, 1000);
                    } else {
                        toastr.error(response.message);
                    }
                },
                error: function(xhr) {
                    // Hide loading state first
                    submitBtn.prop('disabled', false);
                    spinner.addClass('d-none');

                    if (xhr.status === 422) {
                        // Validation errors
                        const errors = xhr.responseJSON.errors;
                        Object.keys(errors).forEach(function(key) {
                            $('#' + key).addClass('is-invalid');
                            $('#' + key + '_error').text(errors[key][0]);
                        });
                    } else {
                        toastr.error('An error occurred while processing your request.');
                    }
                }
            });
        });

        const selectAllBarcodes = document.getElementById('select-all-barcodes');
        const barcodeSelections = document.querySelectorAll('.barcode-selection');
        const printSelectedBarcodes = document.getElementById('print-selected-barcodes');

        selectAllBarcodes?.addEventListener('change', function() {
            barcodeSelections.forEach((checkbox) => checkbox.checked = this.checked);
        });

        printSelectedBarcodes?.addEventListener('click', function() {
            const selectedIds = Array.from(barcodeSelections)
                .filter((checkbox) => checkbox.checked)
                .map((checkbox) => `serial_ids[]=${encodeURIComponent(checkbox.value)}`);

            if (!selectedIds.length) {
                alert('Select at least one barcode to print.');
                return;
            }

            window.open('{{ route('product-list.print-barcodes', $product->id) }}?' + selectedIds.join('&'), '_blank');
        });
    </script>
@endsection
