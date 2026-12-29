@extends('warehouse/layouts/master')

@section('content')
    <div class="content">
        <div class="container-fluid">
            <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
                <div class="flex-grow-1">
                    <h4 class="fs-18 fw-semibold m-0">Import Opening Stock</h4>
                    <p class="text-muted mb-0">Upload new products only. Existing SKU values are rejected to prevent accidental stock duplication.</p>
                </div>
                <div class="mt-2 mt-sm-0">
                    <a href="{{ route('warehouse-reports.index', ['report' => 'opening']) }}" class="btn btn-outline-success me-1">
                        <i class="mdi mdi-chart-box-outline me-1"></i>View Opening Stock Value
                    </a>
                    <a href="{{ route('opening-stock.template') }}" class="btn btn-outline-primary">
                        <i class="mdi mdi-download me-1"></i>Download Excel Template
                    </a>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-body">
                            @if (session('import_errors'))
                                <div class="alert alert-danger">
                                    <strong>Import was not completed. Please correct these rows:</strong>
                                    <ul class="mb-0 mt-2">
                                        @foreach (session('import_errors') as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <form action="{{ route('opening-stock.store') }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                <div class="mb-3">
                                    <label for="opening_stock_file" class="form-label">Opening Stock File <span class="text-danger">*</span></label>
                                    <input type="file" class="form-control @error('opening_stock_file') is-invalid @enderror"
                                        id="opening_stock_file" name="opening_stock_file" accept=".xlsx,.csv" required>
                                    <div class="form-text">Allowed files: .xlsx or .csv, maximum 5 MB.</div>
                                    @error('opening_stock_file')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <button type="submit" class="btn btn-success">
                                    <i class="mdi mdi-upload me-1"></i>Validate and Import
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Before Uploading</h5></div>
                        <div class="card-body">
                            <ul class="mb-0 ps-3">
                                <li>Create the Vendor Invoice first.</li>
                                <li>Use existing Vendor Code, Brand, Category and Warehouse names. Sub Category is optional.</li>
                                <li>Every row creates a new product and its unit-wise barcodes.</li>
                                <li>If any row is invalid, no rows are imported.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card" id="imported-stock">
                <div class="card-header">
                    <h5 class="card-title mb-0">Imported Stock</h5>
                    <p class="text-muted mb-0">Uploaded a wrong file? Delete it here. Products already sold, moved or used cannot be deleted.</p>
                </div>
                <div class="card-body">
                    @if (session('deleted'))
                        <div class="alert alert-success">{{ session('deleted') }}</div>
                    @endif
                    @if (session('delete_error') || $errors->has('product_ids'))
                        <div class="alert alert-danger">{{ session('delete_error') ?? $errors->first('product_ids') }}</div>
                    @endif

                    @forelse ($imports as $import)
                        <details class="border rounded p-3 mb-2" @if ($loop->first) open @endif>
                            <summary>
                                <strong>{{ $import['imported_at']?->format('d M Y, h:i A') }}</strong>
                                &middot; {{ $import['items']->count() }} product(s), {{ $import['items']->sum('quantity') }} unit(s)
                                @if ($import['file']) &middot; {{ $import['file'] }} @endif
                                @if ($import['staff']) &middot; by {{ $import['staff'] }} @endif
                            </summary>
                            <form action="{{ route('opening-stock.destroy') }}" method="POST" class="mt-3 js-delete-import">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="product_ids">
                                <div class="table-responsive" style="max-height: 400px">
                                    <table class="table table-sm align-middle">
                                        <thead>
                                            <tr>
                                                @canroute('opening-stock.destroy')
                                                    <th><input type="checkbox" class="form-check-input js-all" aria-label="Select all products" checked></th>
                                                @endcanroute
                                                <th>SKU</th>
                                                <th>Product</th>
                                                <th>Quantity</th>
                                                <th>Can be deleted?</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($import['items'] as $item)
                                                <tr>
                                                    @canroute('opening-stock.destroy')
                                                        <td><input type="checkbox" class="form-check-input js-item" value="{{ $item->product_id }}"
                                                                aria-label="Select {{ $item->sku }}" @if ($item->blocked) disabled @else checked @endif></td>
                                                    @endcanroute
                                                    <td>{{ $item->sku }}</td>
                                                    <td>{{ $item->name }}</td>
                                                    <td>{{ $item->quantity }}</td>
                                                    <td>
                                                        @if ($item->blocked)
                                                            <span class="text-danger">No: {{ $item->blocked }}</span>
                                                        @else
                                                            <span class="text-success">Yes</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @canroute('opening-stock.destroy')
                                    <button type="submit" class="btn btn-danger mt-2">
                                        <i class="mdi mdi-delete me-1"></i>Delete Selected (<span class="js-count">0</span>)
                                    </button>
                                @endcanroute
                            </form>
                        </details>
                    @empty
                        <p class="text-muted mb-0">No imported stock found.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('.js-delete-import').forEach(function (form) {
            const all = form.querySelector('.js-all');
            const button = form.querySelector('button[type="submit"]');
            if (!all || !button) return;
            const items = Array.from(form.querySelectorAll('.js-item:not(:disabled)'));
            const selected = () => items.filter(item => item.checked);
            const refresh = function () {
                const count = selected().length;
                form.querySelector('.js-count').textContent = count;
                button.disabled = count === 0;
                all.checked = count > 0 && count === items.length;
                all.disabled = items.length === 0;
            };
            all.addEventListener('change', function () {
                items.forEach(item => item.checked = all.checked);
                refresh();
            });
            items.forEach(item => item.addEventListener('change', refresh));
            form.addEventListener('submit', function (event) {
                const ids = selected().map(item => item.value);
                if (!confirm('Permanently delete ' + ids.length + ' product(s) with all their stock, serial numbers and barcodes? This cannot be undone.')) {
                    event.preventDefault();
                    return;
                }
                form.querySelector('input[name="product_ids"]').value = ids.join(',');
            });
            refresh();
        });
    </script>
@endsection
