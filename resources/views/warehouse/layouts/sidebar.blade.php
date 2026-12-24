<div class="app-sidebar-menu">
    <div class="h-100" data-simplebar>

        <div id="sidebar-menu">

            <div class="logo-box">
                <a class='logo logo-light' href="{{ route('warehouse/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/logo-sm.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-light.png') }}" alt="">
                    </span>
                </a>
                <a class='logo logo-dark' href="{{ route('warehouse/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/logo-sm.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
            </div>

            <ul id="side-menu">

                @canroute('warehouses-list.index')
                <li class="menu-title mt-2">Manage Warehouse</li>
                @endcanroute
                @canroute('warehouses-list.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouses-list.index') }}">
                        <i class="fas fa-warehouse"></i>
                        <span class="ps-1">Warehouses</span>
                    </a>
                </li>
                @endcanroute
                {{-- <li>
                    <a class='tp-link' href="{{ route('rack.index') }}">
                        <i class="fas fa-th"></i>
                        <span class="ps-1">Warehouse Rack</span>
                    </a>
                </li> --}}

                @canroute('vendor_list.index', 'vendor.index')
                <li class="menu-title mt-2">Manage Vendor</li>
                @endcanroute
                @canroute('vendor_list.index')
                <li>
                    <a class='tp-link' href="{{ route('vendor_list.index') }}">
                        <i class="fas fa-person"></i>
                        <span class="ps-1">Vendor</span>
                    </a>
                </li>
                @endcanroute
                @canroute('vendor.index')
                <li>
                    <a class='tp-link' href="{{ route('vendor.index') }}">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span class="ps-1"> Vendor Invoices </span>
                    </a>
                </li>
                @endcanroute


                @canroute('products.index', 'opening-stock.create', 'scrap-items.index', 'warranty-master.index', 'track-product.index', 'spare-parts.index')
                <li class="menu-title mt-2">Manage Products</li>
                @endcanroute
                @canroute('products.index')
                <li>
                    <a class='tp-link' href="{{ route('products.index') }}">
                        <i class="fas fa-list"></i>
                        <span class="ps-1">Product List</span>
                    </a>
                </li>
                @endcanroute
                @canroute('opening-stock.create')
                <li>
                    <a class='tp-link' href="{{ route('opening-stock.create') }}">
                        <i class="fas fa-file-import"></i>
                        <span class="ps-1"> Opening Stock Import </span>
                    </a>
                </li>
                @endcanroute
                @canroute('scrap-items.index')
                <li>
                    <a class='tp-link' href="{{ route('scrap-items.index') }}">
                        <i class="fas fa-trash"></i>
                        <span class="ps-1"> Scrap items </span>
                    </a>
                </li>
                @endcanroute
                @canroute('warranty-master.index')
                <li>
                    <a class='tp-link' href="{{ route('warranty-master.index') }}">
                        <i class="fas fa-shield-alt"></i>
                        <span class="ps-1"> Warranty Master </span>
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
                @canroute('spare-parts.index')
                <li>
                    <a class='tp-link' href="{{ route('spare-parts.index') }}">
                        <i class="fas fa-tools"></i>
                        <span class="ps-1">Spare Parts Request </span>
                    </a>
                </li>
                @endcanroute

                @canroute('branches.index', 'branch-stock.index', 'stock-transfers.index', 'purchase-requests.index', 'barcode.scan', 'barcode.report', 'branch-report.index', 'warranty-master.claims')
                <li class="menu-title mt-2">Branches &amp; Stock Control</li>
                @endcanroute
                @canroute('branches.index')
                <li>
                    <a class='tp-link' href="{{ route('branches.index') }}">
                        <i class="fas fa-code-branch"></i>
                        <span class="ps-1"> Branches </span>
                    </a>
                </li>
                @endcanroute
                @canroute('branch-stock.index')
                <li>
                    <a class='tp-link' href="{{ route('branch-stock.index') }}">
                        <i class="fas fa-warehouse"></i>
                        <span class="ps-1"> Branch-wise Stock </span>
                    </a>
                </li>
                @endcanroute
                @canroute('stock-transfers.index')
                <li>
                    <a class='tp-link' href="{{ route('stock-transfers.index') }}">
                        <i class="fas fa-exchange-alt"></i>
                        <span class="ps-1"> Stock Transfers </span>
                    </a>
                </li>
                @endcanroute
                @canroute('purchase-requests.index')
                <li>
                    <a class='tp-link' href="{{ route('purchase-requests.index') }}">
                        <i class="fas fa-cart-arrow-down"></i>
                        <span class="ps-1"> Purchase Requests </span>
                    </a>
                </li>
                @endcanroute
                @canroute('barcode.scan')
                <li>
                    <a class='tp-link' href="{{ route('barcode.scan') }}">
                        <i class="fas fa-barcode"></i>
                        <span class="ps-1"> Barcode Scan </span>
                    </a>
                </li>
                @endcanroute
                @canroute('barcode.report')
                <li>
                    <a class='tp-link' href="{{ route('barcode.report') }}">
                        <i class="fas fa-list-ol"></i>
                        <span class="ps-1"> Barcode Report </span>
                    </a>
                </li>
                @endcanroute
                @canroute('branch-report.index')
                <li>
                    <a class='tp-link' href="{{ route('branch-report.index') }}">
                        <i class="fas fa-chart-pie"></i>
                        <span class="ps-1"> Branch-wise Report </span>
                    </a>
                </li>
                @endcanroute
                @canroute('warranty-master.claims')
                <li>
                    <a class='tp-link' href="{{ route('warranty-master.claims') }}">
                        <i class="fas fa-shield-alt"></i>
                        <span class="ps-1"> Warranty Claims </span>
                    </a>
                </li>
                @endcanroute

                @canroute('warehouse.stock-report.index', 'warehouse.low-stock.index')
                <li class="menu-title mt-2">Manage Stock Alerts</li>
                @endcanroute
                
                @canroute('warehouse.stock-report.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse.stock-report.index') }}">
                        <i class="fas fa-chart-bar"></i>
                        <span class="ps-1"> Stock Reports </span>
                    </a>
                </li>
                @endcanroute
                @canroute('warehouse.low-stock.index')
                <li>
                    <a class='tp-link' href="{{ route('warehouse.low-stock.index') }}">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span class="ps-1"> Low Stock Reports </span>
                    </a>
                </li>
                @endcanroute
            </ul>

        </div>

        <div class="clearfix"></div>

    </div>
</div>
