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
                    <span class="body-small">Account</span>
                </li>
            </ul>
        </div>
    </div>
    <!-- /Breakcrumbs -->
    <!-- My Account -->
    <section class="tf-sp-2">
        <div class="container">
            <div class="row">
                <div class="col-lg-3 d-none d-lg-block">
                    <div class="wrap-sidebar-account ">
                        <ul class="my-account-nav content-append">
                            <li><span class="my-account-nav-item active">Dashboard</span></li>
                            <li><a href="{{ route('my-account-orders') }}" class="my-account-nav-item">Orders</a></li>
                            <li><a href="{{ route('my-account-address') }}" class="my-account-nav-item">Address</a></li>
                            <li><a href="{{ route('my-account-edit') }}" class="my-account-nav-item">Account Details</a>
                            </li>
                            <li><a href="{{ route('my-account-password') }}" class="my-account-nav-item">Change Password</a></li>
                            <li><a href="{{ route('my-account-services') }}" class="my-account-nav-item">My Services</a></li>
                            <li><a href="{{ route('my-account-amc') }}" class="my-account-nav-item">AMC</a></li>
                            <li><a href="{{ route('my-account-warranty') }}" class="my-account-nav-item">Warranty</a></li>
                            <li><a href="{{ route('my-account-quotations') }}" class="my-account-nav-item">Quotations</a></li>
                            <li><a href="{{ route('my-account-ticket') }}" class="my-account-nav-item">Support Ticket</a></li>
                            {{-- <li><a href="{{ route('my-account-non-amc') }}" class="my-account-nav-item">NON AMC</a> --}}
                            </li>
                            <li><a href="{{ route('wishlist') }}" class="my-account-nav-item">Wishlist</a></li>
                            @if (Auth::guard('customer_web')->check())
                                <form method="POST" action="{{ route('frontend.logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-primary w-100">Logout</button>
                            </form>
                            @else
                                <form method="POST" action="{{ route('frontend.login') }}">
                                @csrf
                                <button type="submit" class="btn btn-primary w-100">Login</button>
                            </form>
                            @endif
                        </ul>
                    </div>
                </div>
                <div class="col-lg-9 col-12">
                    @include('frontend.partials.my-account-mobile-nav', ['activeTab' => 'dashboard'])
                    <div class="my-account-content account-dashboard">
                        <div class="mb_60">
                            <h3 class="fw-semibold mb-20">Hello {{ Auth::guard('customer_web')->user() ? Auth::guard('customer_web')->user()->first_name . ' ' . optional(auth('customer_web')->user())->last_name : 'Guest' }}</h3>
                            <p>
                                From your account dashboard you can view your
                                <a class="text-secondary link fw-medium" href="{{ route('my-account-orders') }}">
                                    recent orders
                                </a>
                                , review your
                                <a class="text-secondary link fw-medium" href="{{ route('my-account-quotations') }}">
                                    quotations
                                </a>
                                , manage your
                                <a class="text-secondary link fw-medium" href="{{ route('my-account-address') }}">
                                    shipping and billing address
                                </a>
                                , and
                                <a class="text-secondary link fw-medium" href="{{ route('my-account-edit') }}">
                                    edit your password and account details
                                </a>.
                            </p>
                        </div>

                        @if (session('success'))
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                {{ session('success') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif
                        @if (session('error'))
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                {{ session('error') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif

                        @isset($serviceRequests)
                            <div class="mb-4">
                                <h4 class="fw-semibold mb-3">My Service Requests</h4>
                                @include('frontend.partials.my-account-service-tabs', ['tabRoute' => 'my-account'])
                                @include('frontend.partials.my-account-service-requests', ['showFlash' => false])
                            </div>
                        @endisset

                        @if (Auth::guard('customer_web')->check())
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0 fw-semibold">Sent Quotations</h5>
                                    <a href="{{ route('my-account-quotations') }}" class="btn btn-sm btn-outline-primary">View All Quotations</a>
                                </div>
                                <div class="card-body">
                                    @if (isset($quotations) && $quotations->isNotEmpty())
                                        <div class="d-none d-md-block table-responsive">
                                            <table class="table table-hover align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th class="text-nowrap">Quotation No.</th>
                                                        <th class="text-nowrap">Date</th>
                                                        <th class="text-nowrap">Items</th>
                                                        <th class="text-nowrap">Total</th>
                                                        <th class="text-nowrap">Status</th>
                                                        <th class="text-end text-nowrap">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($quotations->take(5) as $quotation)
                                                        @php
                                                            $amcAmount = $quotation->amcDetail->first()?->total_amount;
                                                            $displayAmount = ($quotation->total_amount ?? 0) > 0 ? $quotation->total_amount : ($amcAmount ?? 0);
                                                            $statusClass = match ($quotation->status) {
                                                                'sent'      => 'bg-warning text-dark',
                                                                'accepted'  => 'bg-success',
                                                                'rejected'  => 'bg-danger',
                                                                'converted' => 'bg-primary',
                                                                default     => 'bg-secondary',
                                                            };
                                                            $statusLabel = match ($quotation->status) {
                                                                'sent'     => 'Pending Approval',
                                                                'accepted' => 'Approved',
                                                                default    => ucfirst($quotation->status),
                                                            };
                                                        @endphp
                                                        <tr>
                                                            <td class="fw-semibold text-nowrap">{{ $quotation->quote_number }}</td>
                                                            <td class="text-nowrap">{{ $quotation->quote_date ? \Carbon\Carbon::parse($quotation->quote_date)->format('d M Y') : 'N/A' }}</td>
                                                            <td class="text-nowrap">{{ $quotation->products->count() }} Item(s)</td>
                                                            <td class="fw-semibold text-nowrap">₹{{ number_format($displayAmount, 2) }}</td>
                                                            <td class="text-nowrap"><span class="badge {{ $statusClass }}">{{ $statusLabel }}</span></td>
                                                            <td class="text-end">
                                                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                                    <a href="{{ route('my-account-quotations.view', $quotation->id) }}" class="btn btn-sm btn-outline-primary text-nowrap">View / Message</a>
                                                                    <a href="{{ route('my-account-quotations.pdf', $quotation->id) }}" class="btn btn-sm btn-outline-danger text-nowrap">PDF</a>
                                                                    @if ($quotation->status === 'sent')
                                                                        <form action="{{ route('my-account-quotations.approve', $quotation->id) }}" method="POST" class="d-inline"
                                                                            onsubmit="return confirm('Approve quotation {{ $quotation->quote_number }}?')">
                                                                            @csrf
                                                                            <button type="submit" class="btn btn-sm btn-success text-nowrap">Approve</button>
                                                                        </form>
                                                                        <form action="{{ route('my-account-quotations.reject', $quotation->id) }}" method="POST" class="d-inline"
                                                                            onsubmit="return confirm('Reject quotation {{ $quotation->quote_number }}?')">
                                                                            @csrf
                                                                            <button type="submit" class="btn btn-sm btn-danger text-nowrap">Reject</button>
                                                                        </form>
                                                                    @endif
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="d-md-none d-flex flex-column gap-3">
                                            @foreach ($quotations->take(5) as $quotation)
                                                @php
                                                    $amcAmount = $quotation->amcDetail->first()?->total_amount;
                                                    $displayAmount = ($quotation->total_amount ?? 0) > 0 ? $quotation->total_amount : ($amcAmount ?? 0);
                                                    $statusClass = match ($quotation->status) {
                                                        'sent'      => 'bg-warning text-dark',
                                                        'accepted'  => 'bg-success',
                                                        'rejected'  => 'bg-danger',
                                                        'converted' => 'bg-primary',
                                                        default     => 'bg-secondary',
                                                    };
                                                    $statusLabel = match ($quotation->status) {
                                                        'sent'     => 'Pending Approval',
                                                        'accepted' => 'Approved',
                                                        default    => ucfirst($quotation->status),
                                                    };
                                                @endphp
                                                <div class="border rounded p-3">
                                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                                        <span class="fw-semibold">{{ $quotation->quote_number }}</span>
                                                        <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
                                                    </div>
                                                    <div class="d-flex justify-content-between small text-muted mb-2">
                                                        <span>{{ $quotation->quote_date ? \Carbon\Carbon::parse($quotation->quote_date)->format('d M Y') : 'N/A' }}</span>
                                                        <span>{{ $quotation->products->count() }} Item(s) • <strong class="text-dark">₹{{ number_format($displayAmount, 2) }}</strong></span>
                                                    </div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <a href="{{ route('my-account-quotations.view', $quotation->id) }}" class="btn btn-sm btn-outline-primary flex-fill">View / Message</a>
                                                        <a href="{{ route('my-account-quotations.pdf', $quotation->id) }}" class="btn btn-sm btn-outline-danger flex-fill">Download PDF</a>
                                                        @if ($quotation->status === 'sent')
                                                            <form action="{{ route('my-account-quotations.approve', $quotation->id) }}" method="POST" class="flex-fill"
                                                                onsubmit="return confirm('Approve quotation {{ $quotation->quote_number }}?')">
                                                                @csrf
                                                                <button type="submit" class="btn btn-sm btn-success w-100">Approve</button>
                                                            </form>
                                                            <form action="{{ route('my-account-quotations.reject', $quotation->id) }}" method="POST" class="flex-fill"
                                                                onsubmit="return confirm('Reject quotation {{ $quotation->quote_number }}?')">
                                                                @csrf
                                                                <button type="submit" class="btn btn-sm btn-danger w-100">Reject</button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="text-muted mb-0">No sent quotations found yet.</p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- /My Account -->
@endsection
