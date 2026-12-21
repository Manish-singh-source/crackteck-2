
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Stock Reports</h4>
                <p class="text-muted mb-0">Current stock and value by product</p>
            </div>
            <div>
                <a href="{{ route('stock-report.export', $filters) }}" class="btn btn-primary">Export Stock Report</a>
            </div>
        </div>

        <form method="GET" class="card card-body">
            <div class="row g-2 align-items-end">
                @foreach (['warehouse_id' => ['Warehouse', $warehouses], 'parent_category_id' => ['Category', $categories], 'brand_id' => ['Brand', $brands], 'level' => ['Stock Level', $levels]] as $field => [$title, $options])
                    <div class="col-md">
                        <label class="form-label">{{ $title }}</label>
                        <select name="{{ $field }}" class="form-select">
                            <option value="">All</option>
                            @foreach ($options as $value => $name)
                                <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ url()->current() }}" class="btn btn-light">Reset</a>
                </div>
            </div>
        </form>

        <div class="row">
            @foreach ($summary as $title => $value)
                <div class="col-md col-6">
                    <div class="card card-body">
                        <p class="text-muted mb-1">{{ $title }}</p>
                        <h4 class="mb-0">{{ $value }}</h4>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body">
                @if ($stockReports->isEmpty())
                    <div class="alert alert-info mb-0">No products match these filters.</div>
                @else
                    <table id="responsive-datatable" class="table table-striped table-borderless dt-responsive nowrap">
                        <thead>
                            <tr>
                                <th>Product Name</th>
                                <th>SKU / Product Code</th>
                                <th>Warehouse</th>
                                <th>Category</th>
                                <th>Brand</th>
                                <th>Current Quantity</th>
                                <th>Stock Level</th>
                                <th>Stock Value</th>
                                <th>Last Restocked</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stockReports as $product)
                                <tr class="align-middle">
                                    <td><a href="{{ route('product-list.view', $product->id) }}" class="text-dark fw-medium">{{ $product->product_name }}</a></td>
                                    <td>{{ $product->sku ?? 'N/A' }}</td>
                                    <td>{{ $product->warehouse->name ?? 'N/A' }}</td>
                                    <td>{{ $product->parentCategorie->name ?? 'N/A' }}</td>
                                    <td>{{ $product->brand->name ?? 'N/A' }}</td>
                                    <td>{{ $product->stock_quantity }}</td>
                                    <td>
                                        <span class="badge bg-{{ ['in' => 'success', 'low' => 'warning', 'out' => 'danger'][$product->stockLevel()] ?? 'secondary' }}">{{ $levels[$product->stockLevel()] }}</span>
                                    </td>
                                    <td>₹{{ number_format($product->stock_value, 2) }}</td>
                                    <td>{{ $product->last_restocked_at ? \Carbon\Carbon::parse($product->last_restocked_at)->format('Y-m-d') : 'N/A' }}</td>
                                    <td>
                                        <a href="{{ route('product-list.view', $product->id) }}" class="btn btn-sm bg-primary-subtle" title="View Product">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</div>
