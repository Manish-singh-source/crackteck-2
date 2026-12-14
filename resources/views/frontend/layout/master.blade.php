<!DOCTYPE html>

<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en-US" lang="en-US">

<meta http-equiv="content-type" content="text/html;charset=utf-8" />

<head>
    <meta charset="utf-8">
    <meta name="author" content="SRB Computers">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {!! seo()->generate() !!}


    <!-- font -->
    <link rel="stylesheet" href="{{ asset('frontend-assets/fonts/font.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/icons/icomoon/style.css') }}">
    <!-- css -->
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/drift-basic.min.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/photoswipe.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/nice-select.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/swiper-bundle.min.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/animate.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ asset('frontend-assets/css/styles.css') }}">

    <!-- Favicon and Touch Icons  -->
    <link rel="shortcut icon" href="{{ asset('frontend-assets/images/logo/favicon.png') }}">
    <link rel="apple-touch-icon-precomposed" href="{{ asset('frontend-assets/images/logo/favicon.png') }}">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/custom.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/media.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend-assets/css/brand.css') }}?v={{ filemtime(public_path('frontend-assets/css/brand.css')) }}">
    
    <!-- Search Suggestions CSS -->
    <style>
        .search-fieldset {
            position: relative !important;
        }
        .search-suggestions-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: #fff;
            border: 1px solid #e5e5e5;
            border-top: none;
            max-height: 400px;
            overflow-y: auto;
            z-index: 9999;
            display: none;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .search-suggestions-dropdown.show {
            display: block;
        }
        .search-suggestion-item {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
            transition: background-color 0.2s;
        }
        .search-suggestion-item:hover {
            background-color: #f8f9fa;
        }
        .search-suggestion-item:last-child {
            border-bottom: none;
        }
        .search-suggestion-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
            margin-right: 12px;
            flex-shrink: 0;
        }
        .search-suggestion-info {
            flex: 1;
            min-width: 0;
        }
        .search-suggestion-name {
            font-weight: 500;
            color: #333;
            margin-bottom: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .search-suggestion-brand {
            font-size: 12px;
            color: #666;
        }
        .search-suggestion-price {
            font-weight: 600;
            color: #1987ff;
            white-space: nowrap;
            margin-left: 10px;
        }
        .search-no-results {
            padding: 15px;
            text-align: center;
            color: #666;
        }
    </style>

    @yield('style')

</head>

<body class="preload-wrapper popup-loader {{ request()->is('support') || request()->is('website/support') ? 'support-page' : '' }}">

    <!-- Scroll Top -->
    <button id="goTop">
        <span class="border-progress"></span>
        <i class="icon icon-arrow-right"></i>
    </button>

    <!-- preload -->
    {{-- <div class="preload preload-container" id="preload">
        <div class="preload-logo">
            <div class="spinner"></div>
        </div>
    </div> --}}
    <!-- /preload -->

    <div id="wrapper">
        <!-- Top Bar-->
        <div class="tf-topbar" style="background-color: rgb(216 216 216);">
            <div class="container">
                <div class="row">
                    <div class="col-xl-6 col-12">
                        <div class="topbar-left justify-content-xl-start">
                            <p class="body-small">
                                FREE delivery & 40% Discount for next 3 orders
                            </p>
                            <!-- <p class="body-small text-main-2">
                                FREE delivery & 40% Discount for next 3 orders
                                <span class="fw-semibold text-main">₹50+</span>
                            </p> -->
                        </div>
                    </div>
                    <div class="col-xl-6 d-none d-xl-block">
                        <div class="tf-cur justify-content-end bar-lang">
                            <!-- <div class="tf-cur-item tf-currencies gap-0">
                                <i class="icon icon-budget"></i>
                                <div class="tf-curs">
                                    <select class="image-select center style-default type-cur">
                                        <option selected>USD | United States (₹)</option>
                                        <option>EUR | France (€)</option>
                                        <option>EUR | Germany (€)</option>
                                        <option>VND | Vietnam (₫)</option>
                                    </select>
                                </div>
                            </div> -->
                            <!-- <div class="tf-cur-item tf-languages gap-0">
                                <i class="icon icon-global"></i>
                                <div class="tf-lans">
                                    <select class="image-select center style-default type-lan">
                                        <option>English</option>
                                        <option>العربية</option>
                                        <option>简体中文</option>
                                        <option>اردو</option>
                                    </select>
                                </div>
                            </div> -->
                            @if (Auth::guard('customer_web')->check())
                                <a href="{{ route('my-account') }}" class="tf-cur-item link">My
                                    Account</a>
                            @else
                                <a href="#log " data-bs-toggle="modal" class="tf-cur-item link">
                                    <!-- <img width="20" height="20" src="https://img.icons8.com/ios-glyphs/30/1A1A1A/person-male.png" alt="person-male" /> -->
                                    <i class="fa-solid fa-user" style="color: #1987ff;"></i>
                                    {{-- <i class="fa-solid fa-user" style="color: #BCFE09;"></i> --}}
                                    <span class="body-small text-black">My Account:
                                        {{ Auth::guard('customer_web')->user()->first_name ?? 'Guest' }}</span>
                                    <i class="icon-arrow-down" style="color:rgb(0, 0, 0);"></i>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /Top Bar -->
        <!-- Header -->
        <header class="tf-header style-3 p-2">
            <div class="inner-header">
                <div class="container">
                    <div class="row justify-content-xl-start">
                        <div class="col-md-3 col-7 d-flex align-items-center">
                            <div class="logo-site">
                                <a href="{{ route('website') }}">
                                    <img src="{{ asset('frontend-assets/images/logo/header-logo.png') }}"
                                        alt="Logo">
                                </a>
                            </div>
                        </div>
                        <div class="col-md-5 d-none d-xl-block">
                            <nav class="main-nav-menu d-flex justify-content-center">
                                <ul class="nav-list">
                                    <li class="nav-item active pst-unset">
                                        <a href="{{ route('website') }}" class="item-link body-md-2 fw-semibold">
                                            <span class="text-uppercase">Home</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>

                                    </li>
                                    <li class="nav-item">
                                        <a href="{{ route('shop') }}" class="item-link body-md-2 fw-semibold">
                                            <span class="text-uppercase">Shop</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>

                                    </li>
                                    <li class="nav-item relative">
                                        <a href="{{ route('about') }}" class="item-link body-md-2 fw-semibold">
                                            <span class="text-uppercase">About US</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>
                                    </li>
                                    <li class="nav-item relative">
                                        <a href="{{ route('onsite-amc') }}" class="item-link body-md-2 fw-semibold">
                                            <span class="text-uppercase">Onsite AMC</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>
                                    </li>
                                    <li class="nav-item relative">
                                        <a href="{{ route('remote-amc') }}" class="item-link body-md-2 fw-semibold">
                                            <span class="text-uppercase">Remote AMC</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>
                                    </li>
                                    <li class="nav-item relative">
                                        <a href="{{ route('contact') }}" class="item-link body-md-2 fw-semibold">
                                            <span class="text-uppercase">Contact US</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                        <!-- Right Side -->
                        <div class="col-md-4 col-lg-4 d-none d-xl-block email-phone">
                            <div class="d-flex align-items-center justify-content-center gap-3">
                                <div class="d-none d-md-block d-lg-flex text-center">
                                    <div>
                                        <i class="fa-solid fa-envelope ps-4 pe-1 text-primary fa-lg"></i>
                                        <strong>info@srbcomputers.com</strong>
                                    </div>
                                    <strong> <i class="fa-solid fa-phone-volume ps-4 pe-1 text-primary fa-lg"></i> +91
                                        9607 78 8836</strong>
                                </div>
                                <!-- <a href="#" class="special-btn d-none d-md-block">SPECIAL OFFERS!</a> -->
                            </div>
                        </div>
                        <div class="col d-flex align-items-center justify-content-end gap-3">
                            <div class="d-flex d-xl-none text-center">
                                <li class="btn-mobile d-flex d-xl-none align-items-center">
                                    <a href="#mobileMenu" class="mobile-button p-0" data-bs-toggle="offcanvas"
                                        aria-controls="mobileMenu">
                                        <span></span>
                                    </a>
                                </li>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="header-bottom  d-none d-xl-block">
                <div class="container">
                    <div class="header-bt-left active-container relative d-flex justify-content-between">
                        <div class="col-2 nav-category-wrap style-2 style-white">
                            <div class="nav-title btn-active">
                                <i class="icon-menu-dots fs-20 text-primary"></i>
                                <p class="title fw-semibold">
                                    Shop By Categories
                                </p>
                            </div>
                            <nav class="category-menu active-item">
                                <div class="menu-category-menu-container">
                                    <ul id="primary-menu" class="megamenu">
                                        @forelse($categories as $category)
                                            <li class="menu-item">
                                                <a href="{{ route('shop', ['category' => $category->slug]) }}">
                                                    @if($category->image)
                                                        <img width="50" height="50"
                                                            src="{{ asset($category->image) }}"
                                                            alt="{{ $category->name }}" />
                                                    @else
                                                        <i class="icon-tool fs-20"></i>
                                                    @endif
                                                    <span>{{ $category->name }}</span>
                                                </a>
                                            </li>
                                        @empty
                                            <li class="menu-item">
                                                <a href="#">
                                                    <span>No categories available</span>
                                                </a>
                                            </li>
                                        @endforelse
                                    </ul>
                                </div>
                            </nav>
                        </div>
                        <div class="col-md-6 d-none d-md-block justify-content-center">
                            <div class="header-center justify-content-end">
                                <form class="form-search-product style-3" id="header-search-form" action="{{ route('shop') }}" method="GET">
                                    <div class="select-category" id="select-category-dropdown">
                                        {{-- <select name="product_cat" id="product_cat" class="dropdown_product_cat" style="display: none;">
                                            <option value="" selected="selected"> All Categories </option>
                                            @forelse($categories as $category)
                                            <option class="level-0" value="{{ $category->slug }}">{{ $category->name }}</option>
                                            @empty
                                            @endforelse
                                        </select> --}}
                                        <option value="" selected="selected"> All Categories </option>
                                        <ul class="select-options">
                                            <li class="link" rel="" data-url="{{ route('shop') }}"><span> All Categories </span></li>
                                            @forelse($categories as $category)
                                                <li class="link" rel="{{ $category->slug }}" data-url="{{ route('shop', $category->slug) }}"><span> {{ $category->name }} </span></li>
                                            @empty
                                            @endforelse
                                        </ul>
                                    </div>
                                    <span class="br-line type-vertical bg-line"></span>
                                    <fieldset class="search-fieldset">
                                        <input type="text" id="header-search-input" name="search" placeholder="Search for products" autocomplete="off">
                                        <div id="search-suggestions" class="search-suggestions-dropdown"></div>
                                    </fieldset>
                                    <button type="submit" class="btn-submit-form">
                                        <!-- <i class="icon-search"></i> -->
                                        Search
                                    </button>
                                </form>
                                <!-- <p class="body-small text-main-2 d-none d-xl-block">
                                    Popular search: Ps5 digital edition, fashion sale, macbook m1 pro, zenfone 3 max
                                </p> -->
                            </div>
                        </div>
                        <div class="col-md-2 col-5 d-flex align-items-center justify-content-end">
                            <div class="header-right">
                                <ul class="nav-icon style-3">
                                    <li class="d-none d-xl-block">
                                        <a href="{{ route('wishlist') }}" class="nav-icon-item">
                                            <span class="icon position-relative">
                                                <i class="icon-hearth"></i>
                                                {{-- <span class="count-box">0</span> --}}
                                            </span>
                                        </a>
                                    </li>
                                    <li class="d-none d-xl-block">
                                        <a href="{{ route('shop-cart') }}" class="nav-icon-item">
                                            <span class="icon position-relative">
                                                <i class="icon-cart"></i>
                                                {{-- <span class="count-box">0</span> --}}
                                            </span>
                                        </a>
                                    </li>
                                    {{-- Compare Section  --}}
                                    <li class="d-none d-xl-block">
                                        <a href="{{ route('compare') }}" class="nav-icon-item">
                                            <span class="icon position-relative">
                                                <img width="35" height="35"
                                                src="https://img.icons8.com/ios/50/1A1A1A/compare-git.png"
                                                alt="compare-git" />
                                                {{-- <span class="count-box" id="compare-count">0</span> --}}
                                            </span>
                                            
                                        </a>
                                    </li>
                                </ul>
                                <ul class="nav-icon justify-content-xl-center d-xl-none">
                                    <li class="nav-account">
                                        <a href="#log" data-bs-toggle="modal" class="link nav-icon-item">
                                            <span>
                                                <svg width="22" height="23" viewBox="0 0 22 23"
                                                    fill="none" xmlns="http://www.w3.org/2000/svg">
                                                    <path
                                                        d="M10.9998 11.5283C5.20222 11.5283 0.485352 16.2452 0.485352 22.0428C0.485352 22.2952 0.69017 22.5 0.942518 22.5C1.19487 22.5 1.39968 22.2952 1.39968 22.0428C1.39968 16.749 5.70606 12.4426 10.9999 12.4426C16.2937 12.4426 20.6001 16.749 20.6001 22.0428C20.6001 22.2952 20.8049 22.5 21.0572 22.5C21.3096 22.5 21.5144 22.2952 21.5144 22.0428C21.5144 16.2443 16.7975 11.5283 10.9998 11.5283Z"
                                                        fill="#333E48" stroke="#333E48" stroke-width="0.3"></path>
                                                    <path
                                                        d="M10.9999 0.5C8.22767 0.5 5.97119 2.75557 5.97119 5.52866C5.97119 8.30174 8.22771 10.5573 10.9999 10.5573C13.772 10.5573 16.0285 8.30174 16.0285 5.52866C16.0285 2.75557 13.772 0.5 10.9999 0.5ZM10.9999 9.64303C8.73146 9.64303 6.88548 7.79705 6.88548 5.52866C6.88548 3.26027 8.73146 1.41429 10.9999 1.41429C13.2682 1.41429 15.1142 3.26027 15.1142 5.52866C15.1142 7.79705 13.2682 9.64303 10.9999 9.64303Z"
                                                        fill="#333E48" stroke="#333E48" stroke-width="0.3"></path>
                                                </svg>

                                            </span>
                                            <p class="body-small">
                                                Sign in
                                            </p>
                                        </a>
                                    </li>
                                    <li class="nav-cart">
                                        <a href="#shoppingCart" data-bs-toggle="offcanvas"
                                            class="link nav-icon-item">
                                            <span>
                                                <svg width="216" height="26" viewBox="0 0 26 26"
                                                    fill="none" xmlns="http://www.w3.org/2000/svg">
                                                    <path
                                                        d="M8.55865 19.1096C6.8483 19.1096 5.46191 20.496 5.46191 22.2064C5.46191 23.9165 6.8483 25.3029 8.55865 25.3029C10.2688 25.3029 11.6552 23.9165 11.6552 22.2064C11.6534 20.4969 10.2681 19.1114 8.55865 19.1096ZM8.55865 24.1644C7.47712 24.1644 6.60037 23.2877 6.60037 22.2064C6.60037 21.1248 7.47712 20.2481 8.55865 20.2481C9.63996 20.2481 10.5167 21.1248 10.5167 22.2064C10.5167 23.2877 9.63996 24.1644 8.55865 24.1644Z"
                                                        fill="#333E48"></path>
                                                    <path
                                                        d="M25.436 6.1144H5.33643L4.92663 3.82036C4.67403 2.40819 3.56715 1.30353 2.15453 1.05382L0.668757 0.792113C0.359017 0.736969 0.0635073 0.943536 0.00836329 1.25305C-0.0465584 1.56279 0.159787 1.8583 0.469527 1.91345L1.96086 2.17516C2.90187 2.34193 3.63853 3.07859 3.80529 4.01959L5.82027 15.387C6.05819 16.7472 7.24001 17.7393 8.62083 17.738H20.5746C21.8305 17.7418 22.9396 16.9197 23.3014 15.7172L25.9767 6.84861C26.0263 6.67562 25.995 6.48929 25.8913 6.34209C25.7831 6.19956 25.6147 6.11551 25.436 6.1144ZM22.214 15.3813C21.9992 16.1035 21.3337 16.5975 20.5804 16.5938H8.62661C7.79745 16.596 7.08769 15.9994 6.94739 15.182L5.54144 7.24707H24.6731L22.214 15.3813Z"
                                                        fill="#333E48"></path>
                                                    <path
                                                        d="M20.512 19.1096C18.8017 19.1096 17.4153 20.496 17.4153 22.2064C17.4153 23.9165 18.8017 25.3029 20.512 25.3029C22.2221 25.3029 23.6085 23.9165 23.6085 22.2064C23.6068 20.4969 22.2215 19.1114 20.512 19.1096ZM20.512 24.1644C19.4305 24.1644 18.5537 23.2877 18.5537 22.2064C18.5537 21.1248 19.4305 20.2481 20.512 20.2481C21.5933 20.2481 22.4701 21.1248 22.4701 22.2064C22.4701 23.2877 21.5933 24.1644 20.512 24.1644Z"
                                                        fill="#333E48"></path>
                                                </svg>
                                            </span>
                                            <p class="body-small">
                                                Your cart:
                                            </p>
                                        </a>
                                    </li>
                                    <li class="d-flex align-items-center d-xl-none">
                                        <a href="#mobileMenu" class="mobile-button" data-bs-toggle="offcanvas"
                                            aria-controls="mobileMenu">
                                            <span></span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </header>
        <!-- /Header -->





        @yield('main-content')






        <!-- Footer -->
        <footer class="tf-footer">
            <div class="ft-body-wrap">
                <div class="ft-body-inner">
                    <div class="container">
                        <div class="ft-inner flex-wrap flex-xl-nowrap">
                            <div class="ft-logo">
                                <a href="{{ route('website') }}" class="logo-site">
                                    <img src="{{ asset('frontend-assets/images/logo/white-logo.png') }}"
                                        alt="Logo">
                                </a>
                                <div class="method-payment">
                                    <p>We accept:</p>
                                    <ul class="method-list">
                                        <li><img src="{{ asset('frontend-assets/images/payment/visa.svg') }}"
                                                alt="Payment"></li>
                                        <li><img src="{{ asset('frontend-assets/images/payment/paypal.svg') }}"
                                                alt="Payment"></li>
                                        <li><img src="{{ asset('frontend-assets/images/payment/discover.svg') }}"
                                                alt="Payment"></li>
                                        <li><img src="{{ asset('frontend-assets/images/payment/master.svg') }}"
                                                alt="Payment"></li>
                                    </ul>
                                </div>
                            </div>
                            <ul class="ft-link-wrap w-100 tf-grid-layout md-col-2 lg-col-4">
                                <li class="footer-col-block">
                                    <h6 class="ft-heading footer-heading-mobile fw-semibold">Get help</h6>
                                    <div class="tf-collapse-content">
                                        <ul class="ft-menu-list">
                                            <li><a href="{{ route('t&c') }}" class="link">Terms & Conditions</a></li>
                                            <li><a href="{{ route('privacy') }}" class="link">Privacy Policy</a></li>
                                            <li><a href="{{ route('refund-cancellation-policy') }}" class="link">Refunds & Cancellation Policy</a></li>
                                            <li><a href="{{ route('return-policy') }}" class="link">Return Policy</a></li>
                                            <li><a href="{{ route('shipping-info') }}" class="link">Shipping Policy</a></li>
                                        </ul>
                                    </div>
                                </li>
                                <li class="footer-col-block">
                                    <h6 class="ft-heading footer-heading-mobile fw-semibold">Popular categories</h6>
                                    <div class="tf-collapse-content">
                                        <ul class="ft-menu-list">
                                            {{-- @forelse($categories as $category)
                                                <li><a href="{{ route('shop', ['category' => $category->slug]) }}" class="link">{{ $category->name }}</a></li>
                                            @empty
                                                <li><a href="{{ route('shop') }}" class="link">No categories available</a></li>
                                            @endforelse --}}
                                            <li><a href="{{ route('shop') }}" class="link">Laptops & Notebooks</a></li>
                                            <li><a href="{{ route('shop') }}" class="link">Desktops & All-in-One PCs</a></li>
                                            <li><a href="{{ route('shop') }}" class="link">Computer Components</a></li>
                                            {{-- <li><a href="{{ route('shop') }}" class="link">Monitors</a></li>  --}}
                                            {{-- <li><a href="{{ route('shop') }}" class="link">Peripherals & Accessories</a></li>  --}}
                                            <li><a href="{{ route('shop') }}" class="link">Storage Devices</a></li>
                                            <li><a href="{{ route('shop') }}" class="link">Networking Devices</a></li>
                                            {{-- <li><a href="{{ route('shop') }}" class="link">Software</a></li>  --}}
                                        </ul>
                                    </div>
                                </li>
                                <li class="footer-col-block">
                                    <h6 class="ft-heading footer-heading-mobile fw-semibold">Quick Links</h6>
                                    <div class="tf-collapse-content">
                                        <ul class="ft-menu-list">
                                            <li><a href="{{ route('my-account') }}" class="link">My Account</a>
                                            </li>
                                            <li><a href="{{ route('onsite-amc') }}" class="link">Onsite AMC</a></li>
                                            <li><a href="{{ route('remote-amc') }}" class="link">Remote AMC</a></li>
                                            <li><a href="{{ route('track-your-order') }}" class="link">Track your
                                                    Order</a>
                                            </li>
                                            <li><a href="{{ route('contact') }}" class="link">Contact US</a></li>
                                            <li><a href="{{ route('faq') }}" class="link">FAQs</a></li>
                                        </ul>
                                    </div>
                                </li>
                                <li class="footer-col-block type-sp-2">
                                    <h6 class="ft-heading footer-heading-mobile fw-semibold">Contact</h6>
                                    <div class="tf-collapse-content">
                                        <ul class="ft-menu-list ft-contact-list">
                                            <li>
                                                <span class="icon">
                                                    <i class="icon-location"></i>
                                                </span>
                                                <a href="#" class="link">
                                                    Gala No.5, Sheetal Swapna Industrial Estate,
                                                    Sativali Road, Bhoidapada, Vasai East,
                                                    Palghar - 401208.
                                                </a>
                                            </li>
                                            <li>
                                                <span class="icon">
                                                    <i class="icon-phone"></i>
                                                </span>
                                                <a href="#" class="link">
                                                    <span class="">
                                                        +91 9607 78 8836
                                                    </span>
                                                </a>
                                            </li>
                                            <li>
                                                <span class="icon">
                                                    <i class="icon-direction"></i>
                                                </span>
                                                <a href="#" class="link">
                                                    <span class="">
                                                        info@srbcomputers.com
                                                    </span>
                                                </a>
                                            </li>
                                        </ul>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div class="container">
                        <div class="ft-bottom">
                            <ul class="social-list">
                                <li><a href="https://www.facebook.com/"><i class="icon-facebook"></i></a></li>
                                <li><a href="https://x.com/"><i class="icon-x"></i></a></li>
                                <li><a href="https://www.instagram.com/"><i class="icon-instagram"></i></a></li>
                                <li><a href="https://www.linkedin.com/"><i class="icon-linkin"></i></a></li>
                                <li><a href="https://web.whatsapp.com/"><i class="icon-whatapp"></i></a></li>
                            </ul>
                            <p class="nocopy caption text-center">
                                <span class="fw-medium">SRB Computers </span>© <script>document.write(new Date().getFullYear());</script>. All right reserved - Designed by
                                <a href="https://technofra.com/" style="color: #fff" target="_blank">Technofra</a>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </footer>
        <!-- /Footer -->
    </div>

    <!-- Mobile Menu -->
    <div class="offcanvas offcanvas-start canvas-mb" id="mobileMenu">
        <span class="icon-close btn-close-mb link" data-bs-dismiss="offcanvas"></span>
        <div class="logo-site">
            <a href="{{ route('website') }}">
                <img class="lazyload" decoding="async" srcset="frontend-assets/images/logo/header-logo.png"
                    sizes="(max-width: 328px) 100vw, 328px" width="578" height="128"
                    src="frontend-assets/images/logo/header-logo.png" alt="">
            </a>
        </div>
        <div class="mb-canvas-content">
            <div class="mb-body">
                <div class="flat-animate-tab">
                    <div class="flat-title-tab-nav-mobile">
                        <ul class="menu-tab-line" role="tablist">
                            <li class="nav-tab-item" role="presentation">
                                <a href="#main-menu" class="tab-link link fw-semibold active"
                                    data-bs-toggle="tab">Menu</a>
                            </li>
                            <li class="br-line type-vertical bg-line h23"></li>
                            <li class="nav-tab-item" role="presentation">
                                <a href="#category" class="tab-link link fw-semibold"
                                    data-bs-toggle="tab">Categories</a>
                            </li>
                        </ul>
                    </div>
                    <div class="tab-content">
                        <div class="tab-pane active show" id="main-menu" role="tabpanel">
                            <div class="mb-content-top">
                                <form class="form-search">
                                    <fieldset>
                                        <input class="" type="text" placeholder="Search for anything"
                                            name="text" tabindex="2" value="" aria-required="true"
                                            required="">
                                    </fieldset>
                                    <button type="submit" class="button-submit">
                                        <i class="icon-search"></i>
                                    </button>
                                </form>
                                <ul class="nav-ul-mb" id="wrapper-menu-navigation">
                                    <li class="nav-mb-item">
                                        <a href="{{ route('website') }}" class="collapsed mb-menu-link">
                                            <span>Home</span>
                                            <!-- <span class="btn-open-sub"></span> -->
                                        </a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="collapsed mb-menu-link">
                                            <span>Shop</span>
                                            <!-- <span class="btn-open-sub"></span> -->
                                        </a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('about') }}" class="collapsed mb-menu-link">
                                            <span>About US</span>
                                            <!-- <span class="btn-open-sub"></span> -->
                                        </a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('amc') }}" class="collapsed mb-menu-link">
                                            <span>AMC</span>
                                            <!-- <i class="icon icon-arrow-down"></i> -->
                                        </a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('contact') }}" class="collapsed mb-menu-link">
                                            <span>Contact US</span>
                                            <!-- <span class="btn-open-sub"></span> -->
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            <div class="mb-other-content">
                                <ul class="mb-info">
                                    <li>
                                        <p>
                                            Address:
                                            <a target="_blank"
                                                href="https://www.google.com/maps?q=8500LoremStreetChicago,IL55030Dolorsitamet">
                                                <span class="fw-medium">
                                                    Gala No.5, Sheetal Swapna Industrial Estate, Sativali Road,
                                                    Bhoidapada, Vasai East, Palghar - 401208.
                                                </span>
                                            </a>
                                        </p>
                                    </li>
                                    <li>
                                        <p>
                                            Phone:
                                            <a href="tel:+88001234567">
                                                <span class="fw-medium">+91 9607 78 8836 </span>
                                            </a>
                                        </p>
                                    </li>
                                    <li>
                                        <p>
                                            Email:
                                            <a href="mailto:info@srbcomputers.com">
                                                <span class="fw-medium">info@srbcomputers.com</span>
                                            </a>
                                        </p>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <div class="tab-pane" id="category" role="tabpanel">
                            <div class="mb-content-top">
                                <ul class="nav-ul-mb">
                                    <li class="nav-mb-item">
                                        <a href="#drd-categories-appearl" class="collapsed mb-menu-link"
                                            data-bs-toggle="collapse" aria-expanded="true"
                                            aria-controls="drd-categories-appearl">
                                            <span>Laptops & Notebooks</span>
                                            <!-- <span class="btn-open-sub"></span> -->
                                        </a>
                                        <!-- <div id="drd-categories-appearl" class="collapse">
                                        <ul class="sub-nav-menu">
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">New arrival</a>
                                            </li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Steall the
                                                    deals</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Best Sellers</a>
                                            </li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Men</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Woman</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Season
                                                    collection</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">This Week's
                                                    Highlights</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Home wear</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Underwear</a></li>
                                            <li><a href="{{ route('shop') }}" class="sub-nav-link">Travel clothes</a>
                                            </li>
                                        </ul>
                                    </div> -->
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Desktops &
                                                All-in-One
                                                PCs</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Computer
                                                Components</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Monitors</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Peripherals &
                                                Accessories</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Storage
                                                Devices</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Networking
                                                Devices</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Printers &
                                                Scanners</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Software</span></a>
                                    </li>
                                    <li class="nav-mb-item">
                                        <a href="{{ route('shop') }}" class="mb-menu-link"><span>Gaming
                                                Gear</span></a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- <div class="mb-bottom">
            <div class="bottom-bar-language bar-lang">
                <div class="tf-curs">
                    <select class="image-select center style-default type-cur">
                        <option selected>USD | United States</option>
                        <option>EUR | France</option>
                        <option>EUR | Germany</option>
                        <option>VND | Vietnam</option>
                    </select>
                </div>
                <div class="tf-lans">
                    <select class="image-select center style-default type-lan">
                        <option>English</option>
                        <option>العربية</option>
                        <option>简体中文</option>
                        <option>اردو</option>
                    </select>
                </div>
            </div>
        </div> -->
        </div>
    </div>
    <!-- /Mobile Menu -->

    <!-- Login -->
    <div class="modal modalCentered fade modal-log" id="log">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <span class="icon icon-close btn-hide-popup" data-bs-dismiss="modal"></span>
                <div class="modal-log-wrap list-file-delete">
                    <h5 class="title fw-semibold text-center">Log In</h5>
                    <p class="text-center text-muted mb-3">AMC customers can use their registered email and password here.</p>
                    
                    <!-- Login Tabs -->
                    <ul class="nav nav-tabs justify-content-center mb-4" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="login-email-tab" data-bs-toggle="tab" data-bs-target="#login-email" type="button" role="tab">
                                <i class="fa-solid fa-envelope"></i> Email
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="login-social-tab" data-bs-toggle="tab" data-bs-target="#login-social" type="button" role="tab">
                                <i class="fa-solid fa-globe"></i> Social
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="login-phone-tab" data-bs-toggle="tab" data-bs-target="#login-phone" type="button" role="tab">
                                <i class="fa-solid fa-phone"></i> Phone
                            </button>
                        </li>
                    </ul>
                    
                    <div class="tab-content">
                        <!-- Tab 1: Login with Email and Password -->
                        <div class="tab-pane fade show active" id="login-email" role="tabpanel">
                            <form class="form-log" action="{{ route('frontend.login') }}" method="POST">
                                @csrf
                                @if($errors->any())
                                    <div class="alert alert-danger mb-3">
                                        <ul class="mb-0 ps-3">
                                            @foreach($errors->all() as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                                @if(session('error'))
                                    <div class="alert alert-danger mb-3">{{ session('error') }}</div>
                                @endif
                                <div class="form-content">
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Email Id
                                        </label>
                                        <input type="email" name="email" placeholder="Your email" autocomplete="off"
                                            required>
                                    </fieldset>
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Password
                                        </label>
                                        <input type="password" placeholder="Enter your password" autocomplete="off"
                                            name="password" required>
                                    </fieldset>
                                    <a href="#" class="link text-end body-text-3" onclick="showForgotPasswordModal(); return false;">
                                        Forgot password ?
                                    </a>
                                </div>
                                <button type="submit" class="tf-btn w-100 text-white">
                                    Login
                                </button>
                            </form>
                        </div>
                        
                        <!-- Tab 2: Login with Google or Facebook -->
                        <div class="tab-pane fade" id="login-social" role="tabpanel">
                            <div class="text-center mb-4">
                                <p class="body-text-3 text-main-2">Login with your social account</p>
                            </div>
                            <div class="d-flex flex-column gap-3">
                                <a href="{{ route('auth.redirect', ['provider' => 'google', 'source' => 'customer']) }}" class="tf-btn btn-line w-100 d-flex align-items-center justify-content-center gap-2">
                                    <img width="20" height="20" src="https://img.icons8.com/color/48/google-logo.png" alt="google-logo" />
                                    <span class="body-md-2 fw-semibold">Continue with Google</span>
                                </a>
                                <a href="{{ route('auth.redirect', ['provider' => 'facebook', 'source' => 'customer']) }}" class="tf-btn btn-line w-100 d-flex align-items-center justify-content-center gap-2">
                                    <img width="20" height="20" src="https://img.icons8.com/color/48/facebook-new.png" alt="facebook-new" />
                                    <span class="body-md-2 fw-semibold">Continue with Facebook</span>
                                </a>
                            </div>
                        </div>
                        
                        <!-- Tab 3: Login with Phone and OTP -->
                        <div class="tab-pane fade" id="login-phone" role="tabpanel">
                            <form class="form-log" action="{{ route('frontend.login.verify-otp') }}" method="POST" id="phone-login-form">
                                @csrf
                                <div class="form-content">
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Phone Number
                                        </label>
                                        <input type="tel" name="phone" placeholder="Enter 10 digit phone number" autocomplete="off"
                                            required id="login-phone-input" maxlength="10" pattern="\d{10}" title="Please enter exactly 10 digits">
                                    </fieldset>
                                    <div id="otp-section" style="display: none;">
                                        <fieldset>
                                            <label class="fw-semibold body-md-2">
                                                OTP
                                            </label>
                                            <input type="text" name="otp" placeholder="Enter OTP" autocomplete="off">
                                        </fieldset>
                                    </div>
                                </div>
                                <button type="button" class="tf-btn w-100 text-white" id="send-otp-btn" onclick="sendLoginOTP()">
                                    Send OTP
                                </button>
                                <button type="submit" class="tf-btn w-100 text-white mt-2" id="login-with-otp-btn" style="display: none;">
                                    Login with OTP
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <p class="body-text-3 text-center mt-3">
                        Don't you have an account?
                        <a href="#register" data-bs-toggle="modal" class="text-primary">
                            Register
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    <!-- /Login -->

    <!-- Forgot Password Modal -->
    <div class="modal modalCentered fade modal-log" id="forgotPasswordModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <span class="icon icon-close btn-hide-popup" data-bs-dismiss="modal"></span>
                <div class="modal-log-wrap list-file-delete">
                    <h5 class="title fw-semibold text-center">Forgot Password</h5>
                    <p class="body-text-3 text-center text-muted mb-4">Enter your email address and we'll send you a link to reset your password.</p>
                    
                    <!-- Success Message -->
                    <div id="forgot-password-success" class="alert alert-success" style="display: none;"></div>
                    
                    <!-- Error Message -->
                    <div id="forgot-password-error" class="alert alert-danger" style="display: none;"></div>
                    
                    <form id="forgot-password-form">
                        @csrf
                        <input type="hidden" name="user_type" value="customer">
                        <div class="form-content">
                            <fieldset>
                                <label class="fw-semibold body-md-2">
                                    Email Id
                                </label>
                                <input type="email" name="email" id="forgot-password-email" placeholder="Your email" autocomplete="off"
                                    required>
                            </fieldset>
                        </div>
                        <button type="submit" class="tf-btn w-100 text-white" id="forgot-password-btn">
                            Send Reset Link
                        </button>
                    </form>
                    
                    <p class="body-text-3 text-center mt-3">
                        Remember your password?
                        <a href="#" onclick="showLoginModal(); $('#forgotPasswordModal').modal('hide'); return false;" class="text-primary">
                            Login
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    <!-- /Forgot Password -->

    <!-- Register -->
    <div class="modal modalCentered fade modal-log" id="register">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <span class="icon icon-close btn-hide-popup" data-bs-dismiss="modal"></span>
                <div class="modal-log-wrap list-file-delete">
                    <h5 class="title fw-semibold text-center">Sign Up</h5>
                    
                    <!-- Register Tabs -->
                    <ul class="nav nav-tabs justify-content-center mb-4" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="register-manual-tab" data-bs-toggle="tab" data-bs-target="#register-manual" type="button" role="tab">
                                <i class="fa-solid fa-user"></i> Manual
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="register-social-tab" data-bs-toggle="tab" data-bs-target="#register-social" type="button" role="tab">
                                <i class="fa-solid fa-globe"></i> Google
                            </button>
                        </li>
                    </ul>
                    
                    <div class="tab-content">
                        <!-- Tab 1: Register with Manual (First Name, Last Name, etc.) -->
                        <div class="tab-pane fade show active" id="register-manual" role="tabpanel">
                            <form class="form-log" action="{{ route('frontend.register') }}" method="POST">
                                @csrf
                                <div class="form-content">
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            First Name
                                        </label>
                                        <input type="text" name="first_name" placeholder="Enter First Name"
                                            autocomplete="off" required>
                                    </fieldset>
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Last Name
                                        </label>
                                        <input type="text" name="last_name" placeholder="Enter Last Name"
                                            autocomplete="off" required>
                                    </fieldset>
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Phone Number
                                        </label>
                                        <input type="tel" name="phone" placeholder="Enter Phone Number"
                                            autocomplete="off" required>
                                    </fieldset>
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Email Id
                                        </label>
                                        <input type="email" name="email" placeholder="Enter Your email"
                                            autocomplete="off" required>
                                    </fieldset>
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Password
                                        </label>
                                        <input type="password" name="password" placeholder="Enter Your Password"
                                            autocomplete="off" required>
                                    </fieldset>
                                    <fieldset>
                                        <label class="fw-semibold body-md-2">
                                            Confirm Password
                                        </label>
                                        <input type="password" name="password_confirmation"
                                            placeholder="Confirm Your Password" autocomplete="off" required>
                                    </fieldset>
                                </div>
                                <button type="submit" class="tf-btn w-100 text-white">
                                    Sign Up
                                </button>
                            </form>
                        </div>
                        
                        <!-- Tab 2: Register with Google or Facebook -->
                        <div class="tab-pane fade" id="register-social" role="tabpanel">
                            <div class="text-center mb-4">
                                <p class="body-text-3 text-main-2">Register with your social account</p>
                            </div>
                            <div class="d-flex flex-column gap-3">
                                <a href="{{ route('auth.redirect', ['provider' => 'google', 'source' => 'customer']) }}" class="tf-btn btn-line w-100 d-flex align-items-center justify-content-center gap-2">
                                    <img width="20" height="20" src="https://img.icons8.com/color/48/google-logo.png" alt="google-logo" />
                                    <span class="body-md-2 fw-semibold">Continue with Google</span>
                                </a>
                                <a href="{{ route('auth.redirect', ['provider' => 'facebook', 'source' => 'customer']) }}" class="tf-btn btn-line w-100 d-flex align-items-center justify-content-center gap-2">
                                    <img width="20" height="20" src="https://img.icons8.com/color/48/facebook-new.png" alt="facebook-new" />
                                    <span class="body-md-2 fw-semibold">Continue with Facebook</span>
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <p class="body-text-3 text-center mt-3">
                        Already have an account?
                        <a href="#log" data-bs-toggle="modal" class="text-primary">
                            Login
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    <!-- /Register -->

    <!-- Shoping Cart -->
    <div class="offcanvas offcanvas-end popup-style popup-shopping-cart" id="shoppingCart">
        <div class="popup-wrapper">
            <div class="popup-header">
                <h5 class="title fw-semibold">Shopping cart</h5>
                <span class="icon-close icon-close-popup link" data-bs-dismiss="offcanvas"></span>
            </div>
            <div class="minicart-empty text-center" id="cart-empty-state">
                <svg width="100" height="100" viewBox="0 0 100 100" fill="none"
                    xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M80.6344 72.6641H33.3641C32.8541 72.6646 32.3525 72.5345 31.907 72.2864C31.4615 72.0383 31.0869 71.6803 30.8188 71.2465C30.5507 70.8127 30.398 70.3176 30.3753 69.8081C30.3526 69.2987 30.4606 68.7919 30.6891 68.336L33.4656 62.7844C33.6401 62.4347 33.678 62.0325 33.5719 61.6563L22.0563 21.361C21.7786 20.4019 21.1977 19.5587 20.4005 18.9575C19.6033 18.3564 18.6328 18.0298 17.6344 18.0266H7.78282C7.36822 18.0266 6.97059 18.1913 6.67742 18.4845C6.38425 18.7777 6.21954 19.1753 6.21954 19.5899C6.21954 20.0045 6.38425 20.4021 6.67742 20.6953C6.97059 20.9885 7.36822 21.1532 7.78282 21.1532H17.6359C17.9554 21.1542 18.2658 21.2587 18.5208 21.4511C18.7758 21.6436 18.9615 21.9135 19.05 22.2204L30.3984 61.9313L27.8922 66.9391C27.4257 67.8717 27.2054 68.9081 27.2523 69.9497C27.2991 70.9914 27.6115 72.0038 28.1598 72.8908C28.7081 73.7777 29.4741 74.5098 30.3849 75.0173C31.2958 75.5249 32.3213 75.7911 33.3641 75.7907H80.6344C81.0488 75.7907 81.4462 75.6261 81.7392 75.333C82.0323 75.04 82.1969 74.6426 82.1969 74.2282C82.1969 73.8138 82.0323 73.4163 81.7392 73.1233C81.4462 72.8303 81.0488 72.6641 80.6344 72.6641Z"
                        fill="#73787D"></path>
                    <path
                        d="M93.175 25.3828C92.8884 24.9852 92.5114 24.6615 92.0751 24.4382C91.6388 24.2149 91.1557 24.0984 90.6656 24.0984H27.7266C27.3122 24.0984 26.9147 24.263 26.6217 24.556C26.3287 24.8491 26.1641 25.2465 26.1641 25.6609C26.1641 26.0753 26.3287 26.4727 26.6217 26.7657C26.9147 27.0588 27.3122 27.2234 27.7266 27.2234L90.625 27.1718L85.5781 42.3125H32.9312C32.5168 42.3125 32.1194 42.4771 31.8264 42.7701C31.5334 43.0631 31.3687 43.4606 31.3687 43.875C31.3687 44.2894 31.5334 44.6868 31.8264 44.9798C32.1194 45.2728 32.5168 45.4375 32.9312 45.4375H84.5359L79.5078 60.5234H38.1375C37.7229 60.5234 37.3253 60.6881 37.0321 60.9813C36.7389 61.2744 36.5742 61.6721 36.5742 62.0867C36.5742 62.5013 36.7389 62.8989 37.0321 63.1921C37.3253 63.4852 37.7229 63.6499 38.1375 63.6499H80.6344C80.9624 63.65 81.2822 63.5468 81.5484 63.355C81.8145 63.1632 82.0135 62.8925 82.1172 62.5812L93.5875 28.1671C93.7438 27.7037 93.7879 27.2099 93.7162 26.7261C93.6445 26.2423 93.459 25.7809 93.175 25.3828ZM32.0672 78.7343C21.9781 79.0562 21.9797 93.6843 32.0672 94.0031C42.1562 93.6828 42.1531 79.0515 32.0672 78.7343ZM32.0672 90.8765C30.8716 90.8765 29.7251 90.4016 28.8797 89.5562C28.0343 88.7108 27.5594 87.5642 27.5594 86.3687C27.5594 85.1732 28.0343 84.0266 28.8797 83.1812C29.7251 82.3358 30.8716 81.8609 32.0672 81.8609C33.2627 81.8609 34.4093 82.3358 35.2547 83.1812C36.1001 84.0266 36.575 85.1732 36.575 86.3687C36.575 87.5642 36.1001 88.7108 35.2547 89.5562C34.4093 90.4016 33.2627 90.8765 32.0672 90.8765ZM74.5625 78.7343C64.4734 79.0546 64.475 93.6843 74.5625 94.0031C84.6531 93.6828 84.65 79.0531 74.5625 78.7343ZM74.5625 90.8765C73.367 90.8765 72.2204 90.4016 71.375 89.5562C70.5296 88.7108 70.0547 87.5642 70.0547 86.3687C70.0547 85.1732 70.5296 84.0266 71.375 83.1812C72.2204 82.3358 73.367 81.8609 74.5625 81.8609C75.758 81.8609 76.9046 82.3358 77.75 83.1812C78.5954 84.0266 79.0703 85.1732 79.0703 86.3687C79.0703 87.5642 78.5954 88.7108 77.75 89.5562C76.9046 90.4016 75.758 90.8765 74.5625 90.8765Z"
                        fill="#73787D"></path>
                    <path
                        d="M57.8016 15.375C58.216 15.375 58.6134 15.2103 58.9064 14.9173C59.1995 14.6243 59.3641 14.2269 59.3641 13.8125V7.55933C59.3641 7.14492 59.1995 6.7475 58.9064 6.45447C58.6134 6.16145 58.216 5.99683 57.8016 5.99683C57.3872 5.99683 56.9897 6.16145 56.6967 6.45447C56.4037 6.7475 56.2391 7.14492 56.2391 7.55933V13.8125C56.2391 14.2269 56.4037 14.6243 56.6967 14.9173C56.9897 15.2103 57.3872 15.375 57.8016 15.375ZM43.4328 20.4109C43.578 20.5561 43.7503 20.6712 43.94 20.7498C44.1297 20.8284 44.333 20.8688 44.5383 20.8688C44.7436 20.8688 44.9469 20.8284 45.1366 20.7498C45.3262 20.6712 45.4986 20.5561 45.6438 20.4109C45.7889 20.2657 45.9041 20.0934 45.9827 19.9037C46.0612 19.714 46.1017 19.5107 46.1017 19.3054C46.1017 19.1001 46.0612 18.8968 45.9827 18.7071C45.9041 18.5175 45.7889 18.3451 45.6438 18.2L41.2219 13.7796C40.9287 13.4867 40.5311 13.3221 40.1166 13.3223C39.7022 13.3224 39.3047 13.4872 39.0117 13.7804C38.7188 14.0736 38.5542 14.4712 38.5544 14.8857C38.5545 15.3001 38.7193 15.6976 39.0125 15.9906L43.4328 20.4109ZM71.0656 20.8687C71.2708 20.8689 71.4741 20.8286 71.6637 20.75C71.8532 20.6714 72.0254 20.5562 72.1703 20.4109L76.5922 15.989C76.8852 15.6958 77.0497 15.2983 77.0495 14.8838C77.0494 14.4693 76.8846 14.0718 76.5914 13.7789C76.2982 13.4859 75.9007 13.3214 75.4862 13.3215C75.0717 13.3217 74.6742 13.4865 74.3813 13.7796L69.9594 18.2015C69.746 18.4221 69.6018 18.7002 69.5445 19.0017C69.4872 19.3032 69.5194 19.6148 69.6369 19.8983C69.7545 20.1817 69.9524 20.4246 70.2062 20.597C70.4601 20.7695 70.7588 20.8639 71.0656 20.8687Z"
                        fill="#73787D"></path>
                </svg>
                <h6>
                    Your cart is curently empty <br>
                    Let up help you find the perfect item
                </h6>
                <a href="{{ route('shop') }}" class="tf-btn btn-gray w-100">
                    <span class="text-white">Show All Shop</span>
                </a>
            </div>
            <ul class="popup-body product-list-wrap" id="cart-items-container">
                <!-- Dynamic cart items will be loaded here -->
            </ul>

            <div class="popup-footer" id="cart-footer">
                <p class="cart-total fw-semibold">
                    <span>Subtotal:</span>
                    <span class="price-amount product-title text-primary" id="cart-subtotal">₹0</span>
                </p>
                <div class="box-btn">
                    <a href="{{ route('shop-cart') }}" class="tf-btn btn-gray">
                        <span class="text-white">View Cart</span>
                    </a>
                    <a href="{{ route('checkout') }}" class="tf-btn"><span class="text-white">Check Out</span></a>
                </div>
                <div class="delivery-progress">
                    <div class="progress" role="progressbar" aria-label="Basic example" aria-valuenow="0"
                        aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width: 80%;"></div>
                    </div>
                    <p class="body-text-3">
                        <i class="icon-delivery-2 fs-24"></i>
                        Free shipping on all orders over <span class="fw-bold">₹250</span>
                    </p>
                </div>
            </div>
        </div>
    </div>
    <!-- /Shoping Cart -->

  

    <!-- Product Compare -->
    <div class="offcanvas offcanvas-bottom offcanvas-compare" id="compare">
        <div class="offcanvas-content">
            <div class="header">
                <span class="icon-close icon-close-popup link" data-bs-dismiss="offcanvas"></span>
            </div>
            <div class="wrap">
                <div class="container">
                    <div class="tf-compare-list">
                        <h5 class="title fw-semibold">
                            Compare <span id="compare-count-text">(0)</span><br class="d-none d-md-block">
                            Products
                        </h5>
                        <div class="mini-compare-empty w-100 text-center" id="compare-empty-state">
                            <h6>
                                Your compare is currently empty
                            </h6>
                        </div>
                        <div class="tf-compare-wrap" id="compare-products-list">
                            <!-- Dynamic compare products will be loaded here -->
                        </div>


                        </div>
                        <div class="tf-compare-buttons">
                            <div class="tf-compare-btn">
                                <a href="{{ route('compare') }}" class="tf-btn btn-gray btn-large-3" id="compare-products-btn" style="display: none;">
                                    <span class="text-white">Compare Products</span>
                                </a>
                                <div class="tf-btn tf-compapre-button-clear-all clear-file-delete link btn-large-3" id="clear-compare-btn" style="display: none;">
                                    <span class="text-white">Clear All Products</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- /Product Compare -->

    <!-- Toolbar -->
    <div class="tf-toolbar-bottom d-xl-none">
        <div class="toolbar-item">
            <a href="{{ route('website') }}">
                <span class="toolbar-icon">
                    <svg width="20" height="20" viewBox="0 0 22 23" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M6.5 1H2.5C1.5 1 1 1.5 1 2.5V6.5C1 7.5 1.5 8 2.5 8H6.5C7.5 8 8 7.5 8 6.5V2.5C8 1.5 7.5 1 6.5 1ZM7 6.5C7 6.75 6.75 7 6.5 7H2.5C2.25 7 2 6.75 2 6.5V2.5C2 2.25 2.25 2 2.5 2H6.5C6.75 2 7 2.25 7 2.5V6.5Z"
                            fill="black"></path>
                        <path
                            d="M17.5 1H13.5C12.5 1 12 1.5 12 2.5V6.5C12 7.5 12.5 8 13.5 8H17.5C18.5 8 19 7.5 19 6.5V2.5C19 1.5 18.5 1 17.5 1ZM18 6.5C18 6.75 17.75 7 17.5 7H13.5C13.25 7 13 6.75 13 6.5V2.5C13 2.25 13.25 2 13.5 2H17.5C17.75 2 18 2.25 18 2.5V6.5Z"
                            fill="black"></path>
                        <path
                            d="M6.5 12H2.5C1.5 12 1 12.5 1 13.5V17.5C1 18.5 1.5 19 2.5 19H6.5C7.5 19 8 18.5 8 17.5V13.5C8 12.5 7.5 12 6.5 12ZM7 17.5C7 17.75 6.75 18 6.5 18H2.5C2.25 18 2 17.75 2 17.5V13.5C2 13.25 2.25 13 2.5 13H6.5C6.75 13 7 13.25 7 13.5V17.5Z"
                            fill="black"></path>
                        <path
                            d="M17.5 12H13.5C12.5 12 12 12.5 12 13.5V17.5C12 18.5 12.5 19 13.5 19H17.5C18.5 19 19 18.5 19 17.5V13.5C19 12.5 18.5 12 17.5 12ZM18 17.5C18 17.75 17.75 18 17.5 18H13.5C13.25 18 13 17.75 13 17.5V13.5C13 13.25 13.25 13 13.5 13H17.5C17.75 13 18 13.25 18 13.5V17.5Z"
                            fill="black"></path>
                    </svg>

                </span>
                <span class="toolbar-label">Home</span>
            </a>
        </div>
        <div class="toolbar-item">
            <a href="#log" data-bs-toggle="modal">
                <span class="toolbar-icon">
                    <svg width="20" height="20" viewBox="0 0 22 23" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M10.9998 11.5283C5.20222 11.5283 0.485352 16.2452 0.485352 22.0428C0.485352 22.2952 0.69017 22.5 0.942518 22.5C1.19487 22.5 1.39968 22.2952 1.39968 22.0428C1.39968 16.749 5.70606 12.4426 10.9999 12.4426C16.2937 12.4426 20.6001 16.749 20.6001 22.0428C20.6001 22.2952 20.8049 22.5 21.0572 22.5C21.3096 22.5 21.5144 22.2952 21.5144 22.0428C21.5144 16.2443 16.7975 11.5283 10.9998 11.5283Z"
                            fill="#333E48" stroke="#333E48" stroke-width="0.3"></path>
                        <path
                            d="M10.9999 0.5C8.22767 0.5 5.97119 2.75557 5.97119 5.52866C5.97119 8.30174 8.22771 10.5573 10.9999 10.5573C13.772 10.5573 16.0285 8.30174 16.0285 5.52866C16.0285 2.75557 13.772 0.5 10.9999 0.5ZM10.9999 9.64303C8.73146 9.64303 6.88548 7.79705 6.88548 5.52866C6.88548 3.26027 8.73146 1.41429 10.9999 1.41429C13.2682 1.41429 15.1142 3.26027 15.1142 5.52866C15.1142 7.79705 13.2682 9.64303 10.9999 9.64303Z"
                            fill="#333E48" stroke="#333E48" stroke-width="0.3"></path>
                    </svg>

                </span>
                <span class="toolbar-label">Account</span>
            </a>
        </div>
        <div class="toolbar-item">
            <a href="#search" data-bs-toggle="offcanvas">
                <span class="toolbar-icon">
                    <svg width="20" height="20" viewBox="0 0 18 19" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd"
                            d="M17.795 17.8101L13.5309 13.5225C14.9671 12.072 15.7894 10.1219 15.8267 8.07859C15.864 6.03526 15.1132 4.05635 13.7309 2.55423C12.3486 1.05211 10.4414 0.142631 8.40671 0.0154012C6.37204 -0.111829 4.36687 0.552966 2.80908 1.87124C1.25129 3.18952 0.261042 5.05958 0.0447082 7.09172C-0.171625 9.12385 0.402641 11.1613 1.64783 12.7795C2.89302 14.3976 4.71308 15.4716 6.72871 15.7777C8.74435 16.0838 10.8001 15.5983 12.4674 14.4225L16.8162 18.7977C16.8809 18.8622 16.9576 18.9132 17.042 18.9479C17.1264 18.9826 17.2167 19.0003 17.3079 19C17.3991 18.9997 17.4893 18.9814 17.5735 18.9461C17.6576 18.9109 17.734 18.8593 17.7982 18.7945C17.8625 18.7296 17.9134 18.6527 17.948 18.5682C17.9826 18.4836 18.0003 18.393 18 18.3016C17.9997 18.2102 17.9814 18.1197 17.9463 18.0354C17.9111 17.951 17.8597 17.8745 17.795 17.8101ZM1.49742 7.97499C1.50151 6.69476 1.88395 5.44444 2.59643 4.38196C3.30892 3.31948 4.31949 2.49252 5.50052 2.00544C6.68156 1.51836 7.98009 1.39299 9.23213 1.64527C10.4842 1.89754 11.6336 2.51614 12.5351 3.42285C13.4367 4.32957 14.0501 5.48378 14.2977 6.73971C14.5454 7.99565 14.4162 9.29694 13.9265 10.4793C13.4369 11.6617 12.6087 12.6722 11.5466 13.383C10.4844 14.0939 9.23598 14.4733 7.95891 14.4733C7.10897 14.4721 6.26759 14.303 5.48285 13.9757C4.6981 13.6485 3.98535 13.1694 3.38531 12.566C2.78528 11.9625 2.30971 11.2465 1.98578 10.4588C1.66185 9.67104 1.49591 8.82703 1.49742 7.97499Z"
                            fill="#333E48" />
                    </svg>
                </span>
                <span class="toolbar-label">Search</span>
            </a>
        </div>
        <div class="toolbar-item">
            <a href="{{ route('wishlist') }}">
                <span class="toolbar-icon">
                    <svg width="20" height="20" viewBox="0 0 24 26" stroke-width="0.3" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M17.1949 2.23732C15.1929 2.22573 13.2896 3.17827 12 4.83729C10.7184 3.16693 8.80988 2.21168 6.80503 2.23732C3.0467 2.23732 0 5.53791 0 9.60943C0 16.5867 11.2405 23.3993 11.6962 23.6626C11.8801 23.7957 12.1199 23.7957 12.3038 23.6626C12.7595 23.3993 24 16.6854 24 9.60943C24 5.53791 20.9532 2.23732 17.1949 2.23732ZM12 22.3461C10.238 21.2272 1.21519 15.2702 1.21519 9.60943C1.21519 6.26499 3.71785 3.55371 6.80508 3.55371C8.69561 3.52682 10.4648 4.55986 11.4836 6.28534C11.6904 6.59433 12.0893 6.66318 12.3746 6.43905C12.4291 6.39621 12.477 6.34437 12.5164 6.28534C14.206 3.48618 17.6702 2.70077 20.2541 4.53107C21.8358 5.65155 22.7879 7.56199 22.7848 9.60937C22.7848 15.336 13.762 21.2601 12 22.3461Z"
                            fill="#333E48"></path>
                    </svg>
                    <span class="toolbar-count">04</span>
                </span>
                <span class="toolbar-label">Wishlist</span>
            </a>
        </div>
        <div class="toolbar-item">
            <a href="#shoppingCart" data-bs-toggle="offcanvas">
                <span class="toolbar-icon">
                    <svg width="20" height="20" viewBox="0 0 26 26" stroke-width="0.3" fill="none"
                        xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M8.55865 19.1096C6.8483 19.1096 5.46191 20.496 5.46191 22.2064C5.46191 23.9165 6.8483 25.3029 8.55865 25.3029C10.2688 25.3029 11.6552 23.9165 11.6552 22.2064C11.6534 20.4969 10.2681 19.1114 8.55865 19.1096ZM8.55865 24.1644C7.47712 24.1644 6.60037 23.2877 6.60037 22.2064C6.60037 21.1248 7.47712 20.2481 8.55865 20.2481C9.63996 20.2481 10.5167 21.1248 10.5167 22.2064C10.5167 23.2877 9.63996 24.1644 8.55865 24.1644Z"
                            fill="#333E48"></path>
                        <path
                            d="M25.436 6.1144H5.33643L4.92663 3.82036C4.67403 2.40819 3.56715 1.30353 2.15453 1.05382L0.668757 0.792113C0.359017 0.736969 0.0635073 0.943536 0.00836329 1.25305C-0.0465584 1.56279 0.159787 1.8583 0.469527 1.91345L1.96086 2.17516C2.90187 2.34193 3.63853 3.07859 3.80529 4.01959L5.82027 15.387C6.05819 16.7472 7.24001 17.7393 8.62083 17.738H20.5746C21.8305 17.7418 22.9396 16.9197 23.3014 15.7172L25.9767 6.84861C26.0263 6.67562 25.995 6.48929 25.8913 6.34209C25.7831 6.19956 25.6147 6.11551 25.436 6.1144ZM22.214 15.3813C21.9992 16.1035 21.3337 16.5975 20.5804 16.5938H8.62661C7.79745 16.596 7.08769 15.9994 6.94739 15.182L5.54144 7.24707H24.6731L22.214 15.3813Z"
                            fill="#333E48"></path>
                        <path
                            d="M20.512 19.1096C18.8017 19.1096 17.4153 20.496 17.4153 22.2064C17.4153 23.9165 18.8017 25.3029 20.512 25.3029C22.2221 25.3029 23.6085 23.9165 23.6085 22.2064C23.6068 20.4969 22.2215 19.1114 20.512 19.1096ZM20.512 24.1644C19.4305 24.1644 18.5537 23.2877 18.5537 22.2064C18.5537 21.1248 19.4305 20.2481 20.512 20.2481C21.5933 20.2481 22.4701 21.1248 22.4701 22.2064C22.4701 23.2877 21.5933 24.1644 20.512 24.1644Z"
                            fill="#333E48"></path>
                    </svg>
                    <span class="toolbar-count">10</span>
                </span>
                <span class="toolbar-label">Cart</span>
            </a>
        </div>
    </div>
    <!-- /Toolbar -->

    <!-- Search -->
    <div class="offcanvas offcanvas-top offcanvas-search" id="search">
        <div class="offcanvas-content">
            <div class="popup-header">
                <button class="icon-close icon-close-popup link" data-bs-dismiss="offcanvas"
                    aria-label="Close"></button>
            </div>
            <div class="container">
                <div class="row justify-content-center">
                    <div class="col-lg-8">
                        <div class="looking-for-wrap">
                            <h3 class="heading fw-semibold text-center">What are you looking for?</h3>
                            <form class="form-search">
                                <fieldset>
                                    <input class="" type="text" placeholder="Search for anything"
                                        name="text" tabindex="2" value="" aria-required="true"
                                        required="">
                                </fieldset>
                                <button type="submit" class="button-submit">
                                    <i class="icon-search"></i>
                                </button>
                            </form>
                            <div class="popular-searches justify-content-md-center">
                                <span class="text fw-semibold body-text-3">Popular searches:</span>
                                <ul>
                                    <li><a class="link body-text-3 fw-medium"
                                            href="{{ route('shop') }}">Featured</a></li>
                                    <li><a class="link body-text-3 fw-medium"
                                            href="{{ route('shop') }}">Trendy</a></li>
                                    <li><a class="link body-text-3 fw-medium" href="{{ route('shop') }}">New</a>
                                    </li>
                                    <li><a class="link body-text-3 fw-medium" href="{{ route('shop') }}">Sale</a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-10">
                        <div class="popup-feature">
                            <h5 class="fw-semibold mb-30">Featured Product</h5>

                            <div class="box-btn-slide-2 sw-nav-effect">
                                <div class="swiper tf-sw-products" data-preview="4" data-tablet="4"
                                    data-mobile-sm="3" data-mobile="2" data-space-lg="30" data-space-md="20"
                                    data-space="15" data-pagination="2" data-pagination-sm="3"
                                    data-pagination-md="4" data-pagination-lg="4">
                                    <div class="swiper-wrapper">
                                        <!-- item 1 -->
                                        <div class="swiper-slide">
                                            <div class="card-product style-img-border wow fadeInLeft"
                                                data-wow-delay="0s">
                                                <div class="card-product-wrapper">
                                                    <a href="{{ route('product-detail') }}" class="product-img">
                                                        <img class="img-product lazyload"
                                                            src="images/new-products/2-1-1.png"
                                                            data-src="images/new-products/2-1-1.png"
                                                            alt="image-product">
                                                        <img class="img-hover lazyload"
                                                            src="images/new-products/2-1-2.png"
                                                            data-src="images/new-products/2-1-2.png"
                                                            alt="image-product">
                                                    </a>
                                                    <div class="box-sale-wrap pst-default z-5">
                                                        <p class="small-text">Sale</p>
                                                        <p class="title-sidebar-2">10%</p>
                                                    </div>
                                                    <ul class="list-product-btn">
                                                        <li>
                                                            <a href="#shoppingCart" data-bs-toggle="offcanvas"
                                                                class="box-icon add-to-cart btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-cart2"></i>
                                                                <span class="tooltip">Add to Cart</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block wishlist">
                                                            <a href="#;"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-heart2"></i>
                                                                <span class="tooltip">Add to Wishlist</span>
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <a href="#quickView" data-bs-toggle="modal"
                                                                class="box-icon quickview btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-view"></i>
                                                                <span class="tooltip">Quick View</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block">
                                                            <a href="#compare" data-bs-toggle="offcanvas"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-compare1"></i>
                                                                <span class="tooltip">Compare</span>
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </div>
                                                <div class="card-product-info">
                                                    <div class="box-title">
                                                        <div class="d-flex flex-column">
                                                            <p class="caption text-main-2 font-2">CCTV</p>
                                                            <a href="{{ route('product-detail') }}"
                                                                class="name-product body-md-2 fw-semibold text-secondary link">
                                                                Qubo Smart Cam 360 1296p WiFi CCTV
                                                            </a>
                                                        </div>
                                                        <p class="price-wrap fw-medium">
                                                            <span
                                                                class="new-price price-text fw-medium text-primary mb-0">₹61.000</span>
                                                            <span
                                                                class="old-price body-md-2 text-main-2 fw-normal">₹92.899</span>
                                                        </p>
                                                    </div>
                                                    <div class="box-infor-detail">
                                                        <div class="product-progress-sale">
                                                            <div class="progress-sold progress" role="progressbar"
                                                                aria-valuemin="0" aria-valuemax="100">
                                                                <div class="progress-bar bg-primary"
                                                                    style="width: 43%">
                                                                </div>
                                                            </div>
                                                            <div class="box-quantity d-flex justify-content-between">
                                                                <p class="text-avaiable caption">
                                                                    Sold:
                                                                    <span class="fw-bold">43</span>
                                                                </p>
                                                                <p class="text-avaiable caption">
                                                                    Available:
                                                                    <span class="fw-bold">99</span>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- item 2 -->
                                        <div class="swiper-slide">
                                            <div class="card-product style-img-border wow fadeInLeft"
                                                data-wow-delay="0.1s">
                                                <div class="card-product-wrapper">
                                                    <a href="{{ route('product-detail') }}" class="product-img">
                                                        <img class="img-product lazyload"
                                                            src="images/new-products/2-4-1.png"
                                                            data-src="images/new-products/2-4-1.png"
                                                            alt="image-product">
                                                        <img class="img-hover lazyload"
                                                            src="images/new-products/2-4-2.png"
                                                            data-src="images/new-products/2-4-2.png"
                                                            alt="image-product">
                                                    </a>
                                                    <div class="box-sale-wrap pst-default z-5">
                                                        <p class="small-text">Sale</p>
                                                        <p class="title-sidebar-2">25%</p>
                                                    </div>
                                                    <ul class="list-product-btn">
                                                        <li>
                                                            <a href="#shoppingCart" data-bs-toggle="offcanvas"
                                                                class="box-icon add-to-cart btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-cart2"></i>
                                                                <span class="tooltip">Add to Cart</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block wishlist">
                                                            <a href="#;"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-heart2"></i>
                                                                <span class="tooltip">Add to Wishlist</span>
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <a href="#quickView" data-bs-toggle="modal"
                                                                class="box-icon quickview btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-view"></i>
                                                                <span class="tooltip">Quick View</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block">
                                                            <a href="#compare" data-bs-toggle="offcanvas"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-compare1"></i>
                                                                <span class="tooltip">Compare</span>
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </div>
                                                <div class="card-product-info">
                                                    <div class="box-title">
                                                        <div class="d-flex flex-column">
                                                            <p class="caption text-main-2 font-2">Laptop</p>
                                                            <a href="{{ route('product-detail') }}"
                                                                class="name-product body-md-2 fw-semibold text-secondary link">
                                                                HP Victus Intel Core i5 13th Gen 13420H - (16 GB/512 GB)
                                                            </a>
                                                        </div>
                                                        <p class="price-wrap fw-medium">
                                                            <span
                                                                class="new-price price-text fw-medium text-primary mb-0">₹56.500</span>
                                                            <span
                                                                class="old-price body-md-2 text-main-2 fw-normal">₹87.000</span>
                                                        </p>
                                                    </div>
                                                    <div class="box-infor-detail">
                                                        <div class="product-progress-sale">
                                                            <div class="progress-sold progress" role="progressbar"
                                                                aria-valuemin="0" aria-valuemax="100">
                                                                <div class="progress-bar bg-primary"
                                                                    style="width: 50%">
                                                                </div>
                                                            </div>
                                                            <div class="box-quantity d-flex justify-content-between">
                                                                <p class="text-avaiable caption">
                                                                    Sold:
                                                                    <span class="fw-bold">56</span>
                                                                </p>
                                                                <p class="text-avaiable caption">
                                                                    Available:
                                                                    <span class="fw-bold">198</span>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- item 3 -->
                                        <div class="swiper-slide">
                                            <div class="card-product style-img-border wow fadeInLeft"
                                                data-wow-delay="0.2s">
                                                <div class="card-product-wrapper">
                                                    <a href="{{ route('product-detail') }}" class="product-img">
                                                        <img class="img-product lazyload"
                                                            src="images/new-products/2-3-1.png"
                                                            data-src="images/new-products/2-3-1.png"
                                                            alt="image-product">
                                                        <img class="img-hover lazyload"
                                                            src="images/new-products/2-3-2.png"
                                                            data-src="images/new-products/2-3-2.png"
                                                            alt="image-product">
                                                    </a>
                                                    <div class="box-sale-wrap pst-default z-5">
                                                        <p class="small-text">Sale</p>
                                                        <p class="title-sidebar-2">18%</p>
                                                    </div>
                                                    <ul class="list-product-btn">
                                                        <li>
                                                            <a href="#shoppingCart" data-bs-toggle="offcanvas"
                                                                class="box-icon add-to-cart btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-cart2"></i>
                                                                <span class="tooltip">Add to Cart</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block wishlist">
                                                            <a href="#;"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-heart2"></i>
                                                                <span class="tooltip">Add to Wishlist</span>
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <a href="#quickView" data-bs-toggle="modal"
                                                                class="box-icon quickview btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-view"></i>
                                                                <span class="tooltip">Quick View</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block">
                                                            <a href="#compare" data-bs-toggle="offcanvas"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-compare1"></i>
                                                                <span class="tooltip">Compare</span>
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </div>
                                                <div class="card-product-info">
                                                    <div class="box-title">
                                                        <div class="d-flex flex-column">
                                                            <p class="caption text-main-2 font-2">Bio-metric</p>
                                                            <a href="{{ route('product-detail') }}"
                                                                class="name-product body-md-2 fw-semibold text-secondary link">
                                                                RICH POLO Biometric Time & Attendance (Fingerprint)
                                                            </a>
                                                        </div>
                                                        <p class="price-wrap fw-medium">
                                                            <span
                                                                class="new-price price-text fw-medium text-primary mb-0">₹28.000</span>
                                                            <span
                                                                class="old-price body-md-2 text-main-2 fw-normal">₹50.000</span>
                                                        </p>
                                                    </div>
                                                    <div class="box-infor-detail">
                                                        <div class="product-progress-sale">
                                                            <div class="progress-sold progress" role="progressbar"
                                                                aria-valuemin="0" aria-valuemax="100">
                                                                <div class="progress-bar bg-primary"
                                                                    style="width: 80%">
                                                                </div>
                                                            </div>
                                                            <div class="box-quantity d-flex justify-content-between">
                                                                <p class="text-avaiable caption">
                                                                    Sold:
                                                                    <span class="fw-bold">11</span>
                                                                </p>
                                                                <p class="text-avaiable caption">
                                                                    Available:
                                                                    <span class="fw-bold">58</span>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- item 4 -->
                                        <div class="swiper-slide">
                                            <div class="card-product style-img-border wow fadeInLeft"
                                                data-wow-delay="0.3s">
                                                <div class="card-product-wrapper">
                                                    <a href="{{ route('product-detail') }}" class="product-img">
                                                        <img class="img-product lazyload"
                                                            src="images/new-products/2-2-2.png"
                                                            data-src="images/new-products/2-2-2.png"
                                                            alt="image-product">
                                                        <img class="img-hover lazyload"
                                                            src="images/new-products/2-2-2.png"
                                                            data-src="images/new-products/2-2-2.png"
                                                            alt="image-product">
                                                    </a>
                                                    <div class="box-sale-wrap pst-default z-5">
                                                        <p class="small-text">Sale</p>
                                                        <p class="title-sidebar-2">5%</p>
                                                    </div>
                                                    <ul class="list-product-btn">
                                                        <li>
                                                            <a href="#shoppingCart" data-bs-toggle="offcanvas"
                                                                class="box-icon add-to-cart btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-cart2"></i>
                                                                <span class="tooltip">Add to Cart</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block wishlist">
                                                            <a href="#;"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-heart2"></i>
                                                                <span class="tooltip">Add to Wishlist</span>
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <a href="#quickView" data-bs-toggle="modal"
                                                                class="box-icon quickview btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-view"></i>
                                                                <span class="tooltip">Quick View</span>
                                                            </a>
                                                        </li>
                                                        <li class="d-none d-sm-block">
                                                            <a href="#compare" data-bs-toggle="offcanvas"
                                                                class="box-icon btn-icon-action hover-tooltip tooltip-left">
                                                                <i class="icon icon-compare1"></i>
                                                                <span class="tooltip">Compare</span>
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </div>
                                                <div class="card-product-info">
                                                    <div class="box-title">
                                                        <div class="d-flex flex-column">
                                                            <p class="caption text-main-2 font-2">Printer</p>
                                                            <a href="{{ route('product-detail') }}"
                                                                class="name-product body-md-2 fw-semibold text-secondary link">
                                                                HP MFP 1188W Multi-function WiFi Monochrome Laser
                                                                Printer
                                                            </a>
                                                        </div>
                                                        <p class="price-wrap fw-medium">
                                                            <span
                                                                class="new-price price-text fw-medium text-primary mb-0">₹34.200</span>
                                                            <span
                                                                class="old-price body-md-2 text-main-2 fw-normal">₹45.990</span>
                                                        </p>
                                                    </div>
                                                    <div class="box-infor-detail">
                                                        <div class="product-progress-sale">
                                                            <div class="progress-sold progress" role="progressbar"
                                                                aria-valuemin="0" aria-valuemax="100">
                                                                <div class="progress-bar bg-primary"
                                                                    style="width: 43%">
                                                                </div>
                                                            </div>
                                                            <div class="box-quantity d-flex justify-content-between">
                                                                <p class="text-avaiable caption">
                                                                    Sold:
                                                                    <span class="fw-bold">92</span>
                                                                </p>
                                                                <p class="text-avaiable caption">
                                                                    Available:
                                                                    <span class="fw-bold">188</span>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="sw-dot-default sw-pagination-products justify-content-center">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- /Search -->

    <!-- Javascript -->
    <script src="{{ asset('frontend-assets/js/bootstrap.min.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/jquery.min.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/carousel.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/bootstrap-select.min.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/lazysize.min.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/count-down.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/wow.min.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/multiple-modal.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/infinityslide.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/simpleParallaxVanilla.umd.js') }}"></script>
    <script src="{{ asset('frontend-assets/js/main.js') }}"></script>
    {{-- <script src="{{ asset('frontend-assets/js/product-actions.js') }}"></script> --}}

    <script src="{{ asset('js/drift.min.js') }}"></script>
    <script type="module" src="{{ asset('js/zoom.js') }}"></script>



    {{-- <script>
    document.addEventListener('contextmenu', function(e) {
        e.preventDefault();
    });

    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key.toLowerCase() === 'u') {
            e.preventDefault();
        }

        if (e.ctrlKey && e.shiftKey && e.key.toLowerCase() === 'i') {
            e.preventDefault();
        }

        if (e.ctrlKey && e.shiftKey && e.key.toLowerCase() === 'j') {
            e.preventDefault();
        }

        if (e.ctrlKey && e.key.toLowerCase() === 's') {
            e.preventDefault();
        }

        if (e.key === 'F12') {
            e.preventDefault();
        }
    });
</script> --}}

    <script>
        // CSRF token setup for AJAX requests
        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            }
        });

        // Handle category selection in search dropdown
        $(document).ready(function() {
            // Handle click on category items in select-options dropdown
            $(document).on('click', '.select-options .link', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var url = $(this).data('url');
                if (url) {
                    window.location.href = url;
                }
            });

            // Make select-options visible on hover/focus of the select-category container
            $('#select-category-dropdown').on('mouseenter', function() {
                $(this).find('.select-options').css('display', 'block');
            });
            
            $('#select-category-dropdown').on('mouseleave', function() {
                $(this).find('.select-options').css('display', 'none');
            });

            // Also handle select change
            $('#product_cat').on('change', function() {
                var slug = $(this).val();
                if (slug) {
                    window.location.href = '{{ route("shop") }}/' + slug;
                } else {
                    window.location.href = '{{ route("shop") }}';
                }
            });
        });

        // Global function to show notifications
        function showNotification(message, type) {
            // Create notification element
            const notification = $(`
                <div class="notification notification-${type}" style="
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: ${type === 'success' ? '#28a745' : type === 'warning' ? '#ffc107' : '#dc3545'};
                    color: white;
                    padding: 15px 20px;
                    border-radius: 5px;
                    z-index: 9999;
                    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
                    max-width: 300px;
                    word-wrap: break-word;
                ">
                    ${message}
                </div>
            `);

            // Add to body
            $('body').append(notification);

            // Auto remove after 3 seconds
            setTimeout(function() {
                notification.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 3000);
        }

        // Global function to show login modal
        function showLoginModal() {
            // Open the existing login modal from the master layout
            $('#log').modal('show');
        }

        // Global function to show forgot password modal
        function showForgotPasswordModal() {
            // Hide any previous messages
            $('#forgot-password-success').hide();
            $('#forgot-password-error').hide();
            $('#forgot-password-email').val('');
            
            // Open the forgot password modal
            $('#forgotPasswordModal').modal('show');
        }

        // Handle forgot password form submission
        $(document).on('submit', '#forgot-password-form', function(e) {
            e.preventDefault();
            
            const email = $('#forgot-password-email').val();
            const btn = $('#forgot-password-btn');
            const originalText = btn.text();
            
            // Hide previous messages
            $('#forgot-password-success').hide();
            $('#forgot-password-error').hide();
            
            // Show loading state
            btn.prop('disabled', true).text('Sending...');
            
            $.ajax({
                url: '{{ route("password.api.send-reset-link") }}',
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    email: email,
                    user_type: 'customer'
                },
                success: function(response) {
                    btn.prop('disabled', false).text(originalText);
                    
                    if (response.success) {
                        $('#forgot-password-success').text(response.message).show();
                        $('#forgot-password-email').val('');
                        
                        // Close modal after 3 seconds
                        setTimeout(function() {
                            $('#forgotPasswordModal').modal('hide');
                        }, 3000);
                    } else {
                        $('#forgot-password-error').text(response.message).show();
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).text(originalText);
                    
                    let errorMessage = 'Something went wrong. Please try again.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    }
                    $('#forgot-password-error').text(errorMessage).show();
                }
            });
        });

        // Check for flash message to open login modal
        @if(Session::has('open_login_modal'))
            $(document).ready(function() {
                showLoginModal();
            });
        @endif

        // Global function to update cart sidebar
        function updateCartSidebar() {
            $.ajax({
                url: '{{ route("cart.data") }}',
                method: 'GET',
                success: function(response) {
                    if (response.success) {
                        updateCartSidebarContent(response);
                    }
                }
            });
        }

        // Global function to update cart count
        function updateCartCount() {
            $.ajax({
                url: '{{ route("cart.count") }}',
                method: 'GET',
                success: function(response) {
                    // Update cart counter in header
                    $('.icon-cart').siblings('.count-box').text(response.cart_count);
                    // $('.cart-count-box').text(response.cart_count);

                    // Show/hide counter based on count
                    if (response.cart_count > 0) {
                       $('.icon-cart').siblings('.count-box').show();
                    } else {
                       $('.icon-cart').siblings('.count-box').hide();
                    }
                },
                error: function() {
                    console.log('Error updating cart count');
                }
            });
        }

        // Global function to update wishlist count
        function updateWishlistCount() {
            $.ajax({
                url: '{{ route("wishlist.count") }}',
                method: 'GET',
                success: function(response) {
                    // Update wishlist counter in header
                    $('.icon-hearth').siblings('.count-box').text(response.count);

                    // Show/hide counter based on count
                    if (response.count > 0) {
                        $('.icon-hearth').siblings('.count-box').show();
                    } else {
                        $('.icon-hearth').siblings('.count-box').hide();
                    }
                },
                error: function() {
                    console.log('Error updating wishlist count');
                }
            });
        }

        // Function to update cart sidebar content
        function updateCartSidebarContent(response) {
            const cartContainer = $('#cart-items-container');
            const cartEmpty = $('#cart-empty-state');
            const cartFooter = $('#cart-footer');
            const cartSubtotal = $('#cart-subtotal');

            if (response.cart_items && response.cart_items.length > 0) {
                // Hide empty state and show cart items
                cartEmpty.hide();
                cartContainer.show();
                cartFooter.show();

                // Clear existing items
                cartContainer.empty();

                // Add cart items
                response.cart_items.forEach(function(item) {
                    const cartItemHtml = `
                        <li class="file-delete" data-cart-id="${item.id}">
                            <div class="card-product style-row row-small-2 align-items-center">
                                <div class="card-product-wrapper">
                                    <a href="#" class="product-img">
                                        <img class="img-product lazyload"
                                            src="${item.product_image || '{{ asset('frontend-assets/images/new-products/default.png') }}'}"
                                            alt="${item.product_name}">
                                    </a>
                                </div>
                                <div class="card-product-info">
                                    <div class="box-title">
                                        <a href="#" class="name-product body-md-2 fw-semibold text-secondary link">
                                            ${item.product_name}
                                        </a>
                                        <p class="price-wrap fw-medium">
                                            <span class="new-price price-text fw-medium">₹${item.price}</span>
                                        </p>
                                        <p class="body-md-2">X${item.quantity}</p>
                                    </div>
                                </div>
                                <span class="icon-close remove link cart-remove-btn" data-cart-id="${item.id}"></span>
                            </div>
                        </li>
                    `;
                    cartContainer.append(cartItemHtml);
                });

                // Update subtotal
                cartSubtotal.text('₹' + response.cart_total);
            } else {
                // Show empty state
                cartEmpty.show();
                cartContainer.hide();
                cartFooter.hide();
            }
        }

        // Handle cart item removal
        $(document).on('click', '.cart-remove-btn', function(e) {
            e.preventDefault();

            const cartId = $(this).data('cart-id');
            const $cartItem = $(this).closest('.file-delete');

            $.ajax({
                url: '{{ route("cart.remove", ":id") }}'.replace(':id', cartId),
                method: 'DELETE',
                success: function(response) {
                    if (response.success) {
                        // Remove item from DOM
                        $cartItem.fadeOut(300, function() {
                            $(this).remove();
                        });

                        // Update cart count and sidebar
                        updateCartCount();
                        updateCartSidebar();

                        // Show notification
                        if (typeof showNotification === 'function') {
                            showNotification(response.message, 'success');
                        }
                    }
                },
                error: function() {
                    if (typeof showNotification === 'function') {
                        showNotification('Error removing item from cart', 'error');
                    }
                }
            });
        });

        // Global function to update compare count
        function updateCompareCount() {
            $.ajax({
                url: '{{ route("compare.count") }}',
                method: 'GET',
                success: function(response) {
                    $('#compare-count').text(response.compare_count);
                    $('#compare-count-text').text('(' + response.compare_count + ')');
                    if (response.compare_count > 0) {
                        $('#compare-count-text').show();
                    } else {
                        $('#compare-count-text').hide();
                    }
                }
            });
        }

        // Function to update compare sidebar
        function updateCompareSidebar() {
            $.ajax({
                url: '{{ route('compare.data') }}',
                method: 'GET',
                success: function(response) {
                    if (response.success) {
                        updateCompareSidebarContent(response);
                    }
                }
            });
        }

        // Function to update compare sidebar content
        function updateCompareSidebarContent(response) {
            const $compareList = $('#compare-products-list');
            const $emptyState = $('#compare-empty-state');
            const $compareBtn = $('#compare-products-btn');
            const $clearBtn = $('#clear-compare-btn');

            if (response.products.length === 0) {
                $emptyState.show();
                $compareList.empty();
                $compareBtn.hide();
                $clearBtn.hide();
            } else {
                $emptyState.hide();
                $compareBtn.show();
                $clearBtn.show();

                let html = '';
                response.products.forEach(function(product) {
                    const imageUrl = product.image ? '{{ asset("") }}' + product.image : '{{ asset("frontend-assets/images/placeholder-product.png") }}';
                    html += `
                        <div class="tf-compare-item">
                            <span class="icon-close remove compare-remove-btn" data-product-id="${product.id}"></span>
                            <a href="/product-detail/${product.id}" class="image">
                                <img class="lazyload" src="${imageUrl}" data-src="${imageUrl}" alt="${product.name}">
                            </a>
                            <div class="content">
                                <a class="text-line-clamp-2 body-md-2 fw-semibold text-secondary link" href="/product-detail/${product.id}">
                                    ${product.name}
                                </a>
                                <p class="price-wrap fw-medium">
                                    <span class="new-price price-text fw-medium">₹${parseFloat(product.price).toFixed(2)}</span>
                                </p>
                            </div>
                        </div>
                    `;
                });
                $compareList.html(html);
            }
        }

        // Compare button handler is now in product-actions.js

        // Remove from compare
        $(document).on('click', '.compare-remove-btn', function(e) {
            e.preventDefault();
            const productId = $(this).data('product-id');

            $.ajax({
                url: '{{ route("compare.remove", ":id") }}'.replace(':id', productId),
                method: 'DELETE',
                success: function(response) {
                    if (response.success) {
                        updateCompareCount();
                        updateCompareSidebar();
                        $(`.compare-btn[data-product-id="${productId}"]`).removeClass('in-compare');
                        $(`.compare-btn[data-product-id="${productId}"] .tooltip`).text('Compare');

                        if (typeof showNotification === 'function') {
                            showNotification(response.message, 'success');
                        }
                    }
                }
            });
        });

        // Clear all compare
        $(document).on('click', '#clear-compare-btn', function(e) {
            e.preventDefault();

            $.ajax({
                url: '{{ route("compare.clear") }}',
                method: 'POST',
                success: function(response) {
                    if (response.success) {
                        updateCompareCount();
                        updateCompareSidebar();
                        $('.compare-btn').removeClass('in-compare');
                        $('.compare-btn .tooltip').text('Compare');

                        if (typeof showNotification === 'function') {
                            showNotification(response.message, 'success');
                        }
                    }
                }
            });
        });

        // Function to update compare button states
        function updateCompareButtonStates() {
            $('.compare-btn').each(function() {
                const productId = $(this).data('product-id');
                const $button = $(this);

                $.ajax({
                    url: '{{ route("compare.check-status") }}',
                    method: 'POST',
                    data: {
                        ecommerce_product_id: productId
                    },
                    success: function(response) {
                        if (response.in_compare) {
                            $button.addClass('in-compare');
                            $button.find('.tooltip').text('In Compare');
                        } else {
                            $button.removeClass('in-compare');
                            $button.find('.tooltip').text('Compare');
                        }
                    }
                });
            });
        }

        // Load cart, wishlist and compare data on page load
        $(document).ready(function() {
            // Update cart count and sidebar
            updateCartCount();
            updateWishlistCount();
            updateCompareCount();

            if (typeof updateCartSidebar === 'function') {
                updateCartSidebar();
            }
            updateCompareSidebar();

            // Button states are now handled by product-actions.js
        });
    </script>

    @yield('script')
    <!-- Phone OTP Login JavaScript -->
    <script>
        function sendLoginOTP() {
            const phoneInput = document.getElementById('login-phone-input');
            const phone = phoneInput.value.replace(/\D/g, '');
            
            if (!phone || phone.length !== 10) {
                alert('Please enter exactly 10 digit phone number');
                return;
            }
            
            phoneInput.value = phone;
            
            // Submit the form to send OTP
            const form = document.getElementById('phone-login-form');
            const formData = new FormData(form);
            
            fetch('{{ route('frontend.login.send-otp') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('otp-section').style.display = 'block';
                    document.getElementById('send-otp-btn').style.display = 'none';
                    document.getElementById('login-with-otp-btn').style.display = 'block';
                    alert('OTP sent successfully!');
                } else {
                    alert(data.message || 'Failed to send OTP');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while sending OTP');
            });
        }
        
        // Reset phone login form when modal is closed
        document.getElementById('log').addEventListener('hidden.bs.modal', function () {
            document.getElementById('otp-section').style.display = 'none';
            document.getElementById('send-otp-btn').style.display = 'block';
            document.getElementById('login-with-otp-btn').style.display = 'none';
            document.getElementById('login-phone-input').value = '';
        });
    </script>

    <!-- Search Suggestions JavaScript -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('header-search-input');
            const suggestionsDropdown = document.getElementById('search-suggestions');
            let searchTimeout = null;

            if (searchInput) {
                searchInput.addEventListener('input', function(e) {
                    const query = e.target.value.trim();
                    
                    // Clear previous timeout
                    if (searchTimeout) {
                        clearTimeout(searchTimeout);
                    }

                    // Hide dropdown if query is empty
                    if (query.length < 2) {
                        suggestionsDropdown.classList.remove('show');
                        suggestionsDropdown.innerHTML = '';
                        return;
                    }

                    // Debounce the search request
                    searchTimeout = setTimeout(function() {
                        fetchSearchResults(query);
                    }, 300);
                });

                // Hide dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!searchInput.contains(e.target) && !suggestionsDropdown.contains(e.target)) {
                        suggestionsDropdown.classList.remove('show');
                    }
                });

                // Show dropdown when focusing on search input with content
                searchInput.addEventListener('focus', function() {
                    if (searchInput.value.trim().length >= 2 && suggestionsDropdown.children.length > 0) {
                        suggestionsDropdown.classList.add('show');
                    }
                });
            }

            function fetchSearchResults(query) {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                
                fetch('{{ route("api.search.products") }}?q=' + encodeURIComponent(query), {
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                })
                .then(response => response.json())
                .then(data => {
                    displaySuggestions(data);
                })
                .catch(error => {
                    console.error('Search error:', error);
                });
            }

            function displaySuggestions(products) {
                if (!products || products.length === 0) {
                    suggestionsDropdown.innerHTML = '<div class="search-no-results">No products found</div>';
                    suggestionsDropdown.classList.add('show');
                    return;
                }

                let html = '';
                products.forEach(function(product) {
                    html += `
                        <a href="${product.url}" class="search-suggestion-item">
                            <img src="${product.image}" alt="${product.name}" class="search-suggestion-image">
                            <div class="search-suggestion-info">
                                <div class="search-suggestion-name">${product.name}</div>
                                <div class="search-suggestion-brand">${product.brand ? product.brand : ''} ${product.category ? ' | ' + product.category : ''}</div>
                            </div>
                            <div class="search-suggestion-price">₹${parseFloat(product.price).toLocaleString('en-IN')}</div>
                        </a>
                    `;
                });

                suggestionsDropdown.innerHTML = html;
                suggestionsDropdown.classList.add('show');
            }
        });
    </script>
</body>



</html>

