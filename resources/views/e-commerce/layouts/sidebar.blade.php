<div class="app-sidebar-menu">
    <div class="h-100" data-simplebar>

        <!--- Sidemenu -->
        <div id="sidebar-menu">

            <div class="logo-box">
                <a class='logo logo-light' href="{{ route('e-commerce/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
                <a class='logo logo-dark' href="{{ route('e-commerce/index') }}">
                    <span class="logo-sm">
                        <img src="{{ asset('assets/images/favicon.png') }}" alt="">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ asset('assets/images/logo-dark.png') }}" alt="">
                    </span>
                </a>
            </div>

            <ul id="side-menu">

                @canroute('attendance.mine')
                <li>
                    <a class='tp-link' href="{{ route('attendance.mine') }}">
                        <i class="fas fa-user-clock"></i>
                        <span class="ps-1"> My Attendance </span>
                    </a>
                </li>
                @endcanroute

                @canroute('ec.customer.index', 'order.index', 'order-feedback.index')
                <li class="menu-title mt-2">USERS & ORDERS</li>
                @endcanroute

                @canroute('ec.customer.index')
                <li>
                    <a class='tp-link' href="{{ route('ec.customer.index') }}">
                        <i class="fas fa-user"></i>
                        <span class="ps-1"> Customers </span>
                    </a>
                </li>
                @endcanroute

                @canroute('order.index')
                <li>
                    <a class='tp-link' href="{{ route('order.index') }}">
                        <i class="fas fa-receipt"></i>
                        <span class="ps-1"> Orders </span>
                        <span data-unread-count="orders" class="badge bg-danger rounded-pill ms-auto {{ $unreadCounts['orders'] ? '' : 'd-none' }}" aria-label="Unread orders">{{ $unreadCounts['orders'] }}</span>
                    </a>
                </li>
                @endcanroute

                {{-- Reviews --}}
                @canroute('order-feedback.index')
                <li>
                    <a class='tp-link' href="{{ route('order-feedback.index') }}">
                        <i class="fas fa-star"></i>
                        <span class="ps-1"> Reviews </span>
                        <span data-unread-count="reviews" class="badge bg-danger rounded-pill ms-auto {{ $unreadCounts['reviews'] ? '' : 'd-none' }}" aria-label="Unread reviews">{{ $unreadCounts['reviews'] }}</span>
                    </a>
                </li>
                @endcanroute

                @canroute('ec.product.index', 'category.index', 'brand.index', 'variant.index')
                <li class="menu-title mt-2">PRODUCTS</li>
                @endcanroute
                @canroute('ec.product.index')
                <li>
                    <a class='tp-link' href="{{ route('ec.product.index') }}">
                        <i class="fas fa-shopping-cart"></i>
                        <span class="ps-1"> Products </span>
                    </a>
                </li>
                @endcanroute

                @canroute('category.index')
                <li>
                    <a class='tp-link' href="{{ route('category.index') }}">
                        <i class="fas fa-th-list"></i>
                        <span class="ps-1"> Categories </span>
                    </a>
                </li>
                @endcanroute
                @canroute('brand.index')
                <li>
                    <a class='tp-link' href="{{ route('brand.index') }}">
                        <i class="fas fa-tag"></i>
                        <span class="ps-1"> Brands </span>
                    </a>
                </li>
                @endcanroute
                @canroute('variant.index')
                <li>
                    <a class='tp-link' href="{{ route('variant.index') }}">
                        <i class="fas fa-palette"></i>
                        <span class="ps-1"> Product Variants </span>
                    </a>
                </li>
                @endcanroute

                @canroute('coupon.index', 'subscriber.index', 'contact.index')
                <li class="menu-title mt-2">MARKETING</li>
                @endcanroute

                @canroute('coupon.index')
                <li>
                    <a class='tp-link' href="{{ route('coupon.index') }}">
                        <i class="fas fa-tags"></i>
                        <span class="ps-1"> Coupons </span>
                    </a>
                </li>
                @endcanroute
                @canroute('subscriber.index')
                <li>
                    <a class='tp-link' href="{{ route('subscriber.index') }}">
                        <i class="fas fa-envelope-open-text"></i>

                        <span class="ps-1"> Subscribers </span>
                    </a>
                </li>
                @endcanroute

                @canroute('contact.index')
                <li>
                    <a class='tp-link' href="{{ route('contact.index') }}">
                        <i class="fas fa-address-book"></i>
                        <span class="ps-1"> Contacts </span>
                    </a>
                </li>
                @endcanroute
                
                @canroute('website.banner.index', 'product-deals.index', 'collection.index')
                <li class="menu-title">Website Setup</li>
                @endcanroute
                @canroute('website.banner.index')
                <li>
                    <a class='tp-link' href="{{ route('website.banner.index') }}">
                        <i class="fas fa-flag"></i>
                        <span class="ps-1"> Banner </span>
                    </a>
                </li>
                @endcanroute

                @canroute('product-deals.index')
                <li>
                    <a class='tp-link' href="{{ route('product-deals.index') }}">
                    <i class="fas fa-bolt"></i>
                        <span class="ps-1"> Product Deal Offer </span>
                    </a>
                </li>
                @endcanroute

                @canroute('collection.index')
                <li>
                    <a class='tp-link' href="{{ route('collection.index') }}">
                      <i class="fas fa-th-large"></i>
                        <span> Collection </span>
                    </a>
                </li>
                @endcanroute
            </ul>

        </div>
        <!-- End Sidebar -->

        <div class="clearfix"></div>

    </div>
</div>
