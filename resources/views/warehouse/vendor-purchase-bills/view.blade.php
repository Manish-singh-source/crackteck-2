@extends('warehouse/layouts/master')

@section('content')

<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Vendor Invoice Details</h4>
            </div>
            <div>
                <a href="{{ route('vendor.index') }}" class="btn btn-secondary">Back to List</a>
                <a href="{{ route('vendor.edit', $vendorPurchaseBill->id) }}" class="btn btn-primary ms-2">Edit</a>
            </div>
        </div>

        <div class="row pt-3">
            <div class="col-xl-12 mx-auto">

                <div class="card">
                    <div class="card-header border-bottom-dashed">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Vendor Invoice Details</h5>
                            <div class="fw-bold text-dark">Invoice No: {{ $vendorPurchaseBill->invoice_number }}</div>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="row">

                            <!-- Left Column -->
                            <div class="col-lg-6">
                                <ul class="list-group list-group-flush">
                                    
                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Vendor Name:</span>
                                        <span>{{ ($vendorPurchaseBill->vendor->first_name . ' ' . $vendorPurchaseBill->vendor->last_name) ?? 'N/A' }}</span>
                                    </li>   

                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">PO Number:</span>
                                        <span>{{ $vendorPurchaseBill->po_number ?? 'N/A' }}</span>
                                    </li>

                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Invoice Number:</span>
                                        <span>{{ $vendorPurchaseBill->invoice_number ?? 'N/A' }}</span>
                                    </li>

                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Purchase Date:</span>
                                        <span>{{ $vendorPurchaseBill->purchase_date ?? 'N/A' }}</span>
                                    </li>
                                    
                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Invoice PDF:</span>
                                        @if($vendorPurchaseBill->invoice_pdf)
                                            <a href="{{ asset($vendorPurchaseBill->invoice_pdf) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="mdi mdi-download me-1"></i>View/Download
                                            </a>
                                        @else
                                            <span>N/A</span>
                                        @endif
                                    </li>
                                
                                </ul>
                            </div>

                            <!-- Right Column -->
                            <div class="col-lg-6">
                                <ul class="list-group list-group-flush">


                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Invoice Amount Paid:</span>
                                        <span>{{ $vendorPurchaseBill->po_amount_paid ?? 'N/A' }}</span>
                                    </li>

                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Invoice Amount Pending:</span>
                                        <span>{{ $vendorPurchaseBill->po_amount_pending ?? 'N/A' }}</span>
                                    </li>

                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Total Amount:</span>
                                        <span class="fw-bold text-success">{{ $vendorPurchaseBill->po_amount ?? 'N/A' }}</span>
                                    </li>

                                    <li class="list-group-item border-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold">Created Date:</span>
                                        <span>{{ $vendorPurchaseBill->created_at->format('d M Y, h:i A') ?? 'N/A' }}</span>
                                    </li>

                                </ul>
                            </div>

                        </div>
                    </div>
                </div>

                {{-- Purchase stock entry: goods received against this bill --}}
                <div class="card" id="receiveStock">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Stock Received ({{ $receipts->sum(fn ($r) => $r->items->sum('quantity')) }} units)</h5>
                    </div>
                    <div class="card-body">
                        @if ($errors->any())
                            <div class="alert alert-danger py-2">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                        @endif

                        @forelse ($receipts as $receipt)
                            <div class="border rounded p-2 mb-2">
                                <div class="d-flex justify-content-between small">
                                    <strong>{{ $receipt->receipt_number }}</strong>
                                    <span class="text-muted">{{ $receipt->received_at->format('d M Y, h:i A') }} · {{ $receipt->receiver?->first_name ?? 'staff' }}</span>
                                </div>
                                <table class="table table-sm mb-0 mt-1 small">
                                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Unit cost</th><th>Rack</th><th>Serials</th></tr></thead>
                                    <tbody>
                                        @foreach ($receipt->items as $item)
                                            <tr>
                                                <td>{{ $item->product?->product_name }} <span class="text-muted">{{ $item->product?->sku }}</span></td>
                                                <td class="text-end">{{ $item->quantity }}</td>
                                                <td class="text-end">₹{{ number_format($item->unit_cost, 2) }}</td>
                                                <td>{{ $item->rack?->label() ?? '—' }}</td>
                                                <td>{{ $item->serials ? count($item->serials).' generated (e.g. '.$item->serials[0].')' : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if ($receipt->notes)<div class="small text-muted">{{ $receipt->notes }}</div>@endif
                            </div>
                        @empty
                            <p class="text-muted small">No stock has been received against this bill yet.</p>
                        @endforelse

                        @canroute('vendor.receive-stock')
                            <form method="POST" action="{{ route('vendor.receive-stock', $vendorPurchaseBill->id) }}" class="border rounded p-2 mt-3 bg-light" id="grnForm">
                                @csrf
                                <h6 class="fw-semibold">Receive stock</h6>
                                <div class="d-flex align-items-center gap-2 mb-2 small"><label class="mb-0 text-nowrap">Receive into warehouse</label>
                                    <select name="warehouse_id" class="form-select form-select-sm" style="max-width:320px">@foreach (\App\Models\Warehouse::with('branch')->orderBy('name')->get() as $grnWh)<option value="{{ $grnWh->id }}" @selected($grnWh->default_warehouse === 'yes')>{{ $grnWh->name }}{{ $grnWh->branch ? ' · '.$grnWh->branch->name : '' }}</option>@endforeach</select></div>
                                <table class="table table-sm align-middle mb-2">
                                    <thead><tr><th>Product</th><th style="width:100px">Qty</th><th style="width:130px">Unit cost (₹)</th><th style="width:220px">Put away in rack</th><th style="width:40px"></th></tr></thead>
                                    <tbody id="grnLines"></tbody>
                                </table>
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="grnAddLine()"><i class="mdi mdi-plus"></i> Add product</button>
                                <input name="notes" class="form-control form-control-sm mt-2" maxlength="1000" placeholder="Notes (delivery challan no., condition on arrival...)">
                                <button class="btn btn-primary btn-sm mt-2"><i class="mdi mdi-package-down"></i> Receive &amp; add to stock</button>
                                <div class="small text-muted mt-1">Stock goes up immediately; serial-tracked products get one new serial per unit.</div>
                            </form>
                            <script>
                                window.grnProducts = @json($receiveProducts->map(fn ($p) => ['id' => $p->id, 'label' => $p->product_name.($p->sku ? ' ('.$p->sku.')' : '').' · stock '.$p->stock_quantity, 'cost' => (float) $p->cost_price]));
                                window.grnRacks = @json($racks->map(fn ($r) => ['id' => $r->id, 'label' => $r->label().' · free '.($r->quantity ? $r->freeSpace() : '∞')]));
                                window.grnIndex = 0;
                                function grnAddLine() {
                                    const i = window.grnIndex++;
                                    const tr = document.createElement('tr');
                                    tr.innerHTML =
                                        '<td><select name="items[' + i + '][product_id]" class="form-select form-select-sm" required onchange="this.closest(\'tr\').querySelector(\'.grn-cost\').value = (window.grnProducts.find(p => p.id == this.value) || {}).cost || 0"><option value="">Select product...</option>' +
                                        window.grnProducts.map(p => '<option value="' + p.id + '">' + p.label.replace(/</g, '&lt;') + '</option>').join('') + '</select></td>' +
                                        '<td><input type="number" min="1" value="1" name="items[' + i + '][quantity]" class="form-control form-control-sm" required></td>' +
                                        '<td><input type="number" min="0" step="0.01" name="items[' + i + '][unit_cost]" class="form-control form-control-sm grn-cost"></td>' +
                                        '<td><select name="items[' + i + '][warehouse_rack_id]" class="form-select form-select-sm"><option value="">No rack</option>' +
                                        window.grnRacks.map(r => '<option value="' + r.id + '">' + r.label.replace(/</g, '&lt;') + '</option>').join('') + '</select></td>' +
                                        '<td><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest(\'tr\').remove()"><i class="mdi mdi-delete"></i></button></td>';
                                    document.getElementById('grnLines').appendChild(tr);
                                }
                                grnAddLine();
                            </script>
                        @endcanroute
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

@endsection
