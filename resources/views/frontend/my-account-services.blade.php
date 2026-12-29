@extends('frontend/layout/master')

@section('main-content')
    <!-- Breakcrumbs -->
    <div class="tf-sp-1 pb-0">
        <div class="container">
            <ul class="breakcrumbs">
                <li>
                    <a href="{{ route('website') }}" class="body-small link">
                        Home
                    </a>
                </li>
                <li class="d-flex align-items-center">
                    <i class="icon icon-arrow-right"></i>
                </li>
                <li>
                    <a href="{{ route('my-account') }}" class="body-small link">
                        Account
                    </a>
                </li>
                <li class="d-flex align-items-center">
                    <i class="icon icon-arrow-right"></i>
                </li>
                <li>
                    <span class="body-small">My Services</span>
                </li>
            </ul>
        </div>
    </div>
    <!-- /Breakcrumbs -->

    <section class="tf-sp-2">
        <div class="container">
            <div class="row">
                <div class="col-lg-3 d-none d-lg-block">
                    <div class="wrap-sidebar-account">
                        <ul class="my-account-nav content-append">
                            <li><a href="{{ route('my-account') }}" class="my-account-nav-item">Dashboard</a></li>
                            <li><a href="{{ route('my-account-orders') }}" class="my-account-nav-item">Order</a></li>
                            <li><a href="{{ route('my-account-address') }}" class="my-account-nav-item">Address</a></li>
                            <li><a href="{{ route('my-account-edit') }}" class="my-account-nav-item">Account Details</a></li>
                            <li><a href="{{ route('my-account-password') }}" class="my-account-nav-item">Change Password</a></li>
                            <li><span class="my-account-nav-item active">My Services</span></li>
                            <li><a href="{{ route('my-account-amc') }}" class="my-account-nav-item">AMC</a></li>
                            <li><a href="{{ route('my-account-warranty') }}" class="my-account-nav-item">Warranty</a></li>
                            <li><a href="{{ route('my-account-quotations') }}" class="my-account-nav-item">Quotations</a></li>
                            <li><a href="{{ route('my-account-ticket') }}" class="my-account-nav-item">Support Ticket</a></li>
                            <li><a href="{{ route('wishlist') }}" class="my-account-nav-item">Wishlist</a></li>
                            @if (Auth::guard('customer_web')->check())
                                <form method="POST" action="{{ route('frontend.logout') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary w-100">Logout</button>
                                </form>
                            @endif
                        </ul>
                    </div>
                </div>
                <div class="col-lg-9 col-12">
                    @include('frontend.partials.my-account-mobile-nav', ['activeTab' => 'services'])
                    <div class="my-account-content account-dashboard">
                        <h4 class="fw-semibold mb-3">My Services</h4>

                        @include('frontend.partials.my-account-service-tabs', ['tabRoute' => 'my-account-services'])

                        @include('frontend.partials.my-account-service-requests')
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- /My Account -->
@endsection
