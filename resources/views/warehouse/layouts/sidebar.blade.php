<div class="app-sidebar-menu">
    <div class="h-100" data-simplebar>

        <div id="sidebar-menu">

            <div class="logo-box">
                <a class='logo logo-light' href="{{ route('warehouse/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
                <a class='logo logo-dark' href="{{ route('warehouse/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
            </div>

            <ul id="side-menu">

                <li>
                    <a class='tp-link' href="{{ route('attendance.mine') }}">
                        <i class="fas fa-user-clock"></i>
                        <span class="ps-1"> My Attendance </span>
                    </a>
                </li>

                @canroute('warehouse/index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse/index') }}">
                        <i class="fas fa-tachometer-alt"></i>
                        <span class="ps-1">Dashboard</span>
                    </a>
                </li>
                @endcanroute
                @canroute('products.index', 'vendor_list.index', 'opening-stock.create')
                <li class="menu-title mt-2">Catalogue &amp; Vendors</li>
                @endcanroute
                @canroute('products.index')
                <li>
                    <a class='tp-link' href="{{ route('products.index') }}">
                        <i class="fas fa-list"></i>
                        <span class="ps-1">Product Catalogue</span>
                    </a>
                </li>
                @endcanroute
                @canroute('vendor_list.index')
                <li>
                    <a class='tp-link' href="{{ route('vendor_list.index') }}">
                        <i class="fas fa-handshake"></i>
                        <span class="ps-1">Vendors</span>
                    </a>
                </li>
                @endcanroute
                @canroute('opening-stock.create')
                <li>
                    <a class='tp-link' href="{{ route('opening-stock.create') }}">
                        <i class="fas fa-file-import"></i>
                        <span class="ps-1">Opening Stock Import</span>
                    </a>
                </li>
                @endcanroute
                @canroute('purchases.index', 'purchase-requests.index', 'grn.index')
                <li class="menu-title mt-2">Purchase &amp; Receipt</li>
                @endcanroute
                @canroute('purchases.index')
                <li>
                    <a class='tp-link' href="{{ route('purchases.index') }}">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span class="ps-1">Purchases</span>
                    </a>
                </li>
                @endcanroute
                @canroute('purchase-requests.index')
                <li>
                    <a class='tp-link' href="{{ route('purchase-requests.index') }}">
                        <i class="fas fa-cart-arrow-down"></i>
                        <span class="ps-1">Purchase Requests</span>
                    </a>
                </li>
                @endcanroute
                @canroute('grn.index')
                <li>
                    <a class='tp-link' href="{{ route('grn.index') }}">
                        <i class="fas fa-truck-loading"></i>
                        <span class="ps-1">Goods Receipt (GRN)</span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock.index', 'stock-adjustments.index', 'stock-counts.index', 'stock-transfers.index', 'engineer-stock.index', 'spare-parts.index', 'damaged-stock.index', 'scrap-items.index', 'warehouse.low-stock.index')
                <li class="menu-title mt-2">Stock</li>
                @endcanroute
                @canroute('stock.index')
                <li>
                    <a class='tp-link' href="{{ route('stock.index') }}">
                        <i class="fas fa-boxes"></i>
                        <span class="ps-1">Stock Management</span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-counts.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-counts.index') }}">
                        <i class="fas fa-clipboard-check"></i>
                        <span class="ps-1">Stock Count</span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-adjustments.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-adjustments.index') }}">
                        <i class="fas fa-sliders-h"></i>
                        <span class="ps-1">Stock Adjustments</span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-transfers.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-transfers.index') }}">
                        <i class="fas fa-exchange-alt"></i>
                        <span class="ps-1">Stock Transfers</span>
                    </a>
                </li>
                @endcanroute
                @canroute('engineer-stock.index')
                <li>
                    <a class='tp-link' href="{{ route('engineer-stock.index') }}">
                        <i class="fas fa-user-cog"></i>
                        <span class="ps-1">Engineer Stock</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouse-reports.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse-reports.index', ['report' => 'holding']) }}">
                        <i class="fas fa-toolbox"></i>
                        <span class="ps-1">Engineer Stock in Hand</span>
                    </a>
                </li>
                @endcanroute
                @canroute('spare-parts.index')
                <li>
                    <a class='tp-link' href="{{ route('spare-parts.index') }}">
                        <i class="fas fa-tools"></i>
                        <span class="ps-1">Spare Parts Request</span>
                    </a>
                </li>
                @endcanroute
                @canroute('damaged-stock.index')
                <li>
                    <a class='tp-link' href="{{ route('damaged-stock.index') }}">
                        <i class="fas fa-heart-broken"></i>
                        <span class="ps-1">Damaged &amp; Scrap</span>
                    </a>
                </li>
                @endcanroute
                @canroute('scrap-items.index')
                <li>
                    <a class='tp-link' href="{{ route('scrap-items.index') }}">
                        <i class="fas fa-trash"></i>
                        <span class="ps-1">Scrap Items</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouse.low-stock.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse.low-stock.index') }}">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span class="ps-1">Low Stock</span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-deliveries.index', 'installations.index', 'stock-returns.index')
                <li class="menu-title mt-2">Customers</li>
                @endcanroute
                @canroute('stock-deliveries.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-deliveries.index') }}">
                        <i class="fas fa-truck"></i>
                        <span class="ps-1">Deliveries</span>
                    </a>
                </li>
                @endcanroute
                @canroute('installations.index')
                <li>
                    <a class='tp-link' href="{{ route('installations.index') }}">
                        <i class="fas fa-wrench"></i>
                        <span class="ps-1">Installations</span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-returns.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-returns.index') }}">
                        <i class="fas fa-undo"></i>
                        <span class="ps-1">Returns</span>
                    </a>
                </li>
                @endcanroute
                @canroute('serials.index', 'warranty-master.index', 'warranty-master.claims', 'track-product.index', 'barcode.scan', 'barcode.report')
                <li class="menu-title mt-2">Serial Number &amp; Warranty</li>
                @endcanroute
                @canroute('serials.index')
                <li>
                    <a class='tp-link' href="{{ route('serials.index') }}">
                        <i class="fas fa-hashtag"></i>
                        <span class="ps-1">Serial Number &amp; Barcode</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warranty-master.index')
                <li>
                    <a class='tp-link' href="{{ route('warranty-master.index') }}">
                        <i class="fas fa-shield-alt"></i>
                        <span class="ps-1">Warranty Master</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warranty-master.claims')
                <li>
                    <a class='tp-link' href="{{ route('warranty-master.claims') }}">
                        <i class="fas fa-clipboard-check"></i>
                        <span class="ps-1">Warranty Claims</span>
                    </a>
                </li>
                @endcanroute
                @canroute('track-product.index')
                <li>
                    <a class='tp-link' href="{{ route('track-product.index') }}">
                        <i class="fas fa-shipping-fast"></i>
                        <span class="ps-1">Track Product</span>
                    </a>
                </li>
                @endcanroute
                @canroute('barcode.scan')
                <li>
                    <a class='tp-link' href="{{ route('barcode.scan') }}">
                        <i class="fas fa-barcode"></i>
                        <span class="ps-1">Barcode Scan</span>
                    </a>
                </li>
                @endcanroute
                @canroute('barcode.report')
                <li>
                    <a class='tp-link' href="{{ route('barcode.report') }}">
                        <i class="fas fa-list-ol"></i>
                        <span class="ps-1">Barcode Report</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouses-list.index', 'rack.index', 'branches.index', 'branch-stock.index')
                <li class="menu-title mt-2">Warehouse &amp; Branches</li>
                @endcanroute
                @canroute('warehouses-list.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouses-list.index') }}">
                        <i class="fas fa-warehouse"></i>
                        <span class="ps-1">Warehouses</span>
                    </a>
                </li>
                @endcanroute
                @canroute('rack.index')
                <li>
                    <a class='tp-link' href="{{ route('rack.index') }}">
                        <i class="fas fa-layer-group"></i>
                        <span class="ps-1">Racks &amp; Bins</span>
                    </a>
                </li>
                @endcanroute
                @canroute('branches.index')
                <li>
                    <a class='tp-link' href="{{ route('branches.index') }}">
                        <i class="fas fa-code-branch"></i>
                        <span class="ps-1">Branches</span>
                    </a>
                </li>
                @endcanroute
                @canroute('branch-stock.index')
                <li>
                    <a class='tp-link' href="{{ route('branch-stock.index') }}">
                        <i class="fas fa-th"></i>
                        <span class="ps-1">Branch-wise Stock</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouse-reports.index', 'branch-report.index', 'warehouse.stock-report.index', 'warehouse.analytics')
                <li class="menu-title mt-2">Reports</li>
                @endcanroute
                @canroute('warehouse-reports.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse-reports.index') }}">
                        <i class="fas fa-chart-bar"></i>
                        <span class="ps-1">Stock Reports</span>
                    </a>
                </li>
                @endcanroute
                @canroute('branch-report.index')
                <li>
                    <a class='tp-link' href="{{ route('branch-report.index') }}">
                        <i class="fas fa-chart-pie"></i>
                        <span class="ps-1">Branch-wise Report</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouse.stock-report.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse.stock-report.index') }}">
                        <i class="fas fa-calendar-alt"></i>
                        <span class="ps-1">Daily Stock Report</span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouse.analytics')
                <li>
                    <a class='tp-link' href="{{ route('warehouse.analytics') }}">
                        <i class="fas fa-chart-line"></i>
                        <span class="ps-1">Analytics</span>
                    </a>
                </li>
                @endcanroute
            </ul>

        </div>

        <div class="clearfix"></div>

    </div>
</div>
