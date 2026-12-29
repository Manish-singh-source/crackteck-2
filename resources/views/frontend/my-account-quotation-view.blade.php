@extends('frontend/layout/master')

@section('main-content')
    <!-- Breakcrumbs -->
    <div class="tf-sp-1 pb-0">
        <div class="container">
            <ul class="breakcrumbs">
                <li><a href="{{ route('website') }}" class="body-small link">Home</a></li>
                <li class="d-flex align-items-center"><i class="icon icon-arrow-right"></i></li>
                <li><a href="{{ route('my-account') }}" class="body-small link">Account</a></li>
                <li class="d-flex align-items-center"><i class="icon icon-arrow-right"></i></li>
                <li><a href="{{ route('my-account-quotations') }}" class="body-small link">Quotations</a></li>
                <li class="d-flex align-items-center"><i class="icon icon-arrow-right"></i></li>
                <li><span class="body-small">{{ $quotation->quote_number }}</span></li>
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
                            <li><a href="{{ route('my-account-orders') }}" class="my-account-nav-item">Orders</a></li>
                            <li><a href="{{ route('my-account-address') }}" class="my-account-nav-item">Address</a></li>
                            <li><a href="{{ route('my-account-edit') }}" class="my-account-nav-item">Account Details</a></li>
                            <li><a href="{{ route('my-account-password') }}" class="my-account-nav-item">Change Password</a></li>
                            <li><a href="{{ route('my-account-services') }}" class="my-account-nav-item">My Services</a></li>
                            <li><a href="{{ route('my-account-amc') }}" class="my-account-nav-item">AMC</a></li>
                            <li><a href="{{ route('my-account-warranty') }}" class="my-account-nav-item">Warranty</a></li>
                            <li><a href="{{ route('my-account-quotations') }}" class="my-account-nav-item active">Quotations</a></li>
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
                    @include('frontend.partials.my-account-mobile-nav', ['activeTab' => 'quotations'])
                    <div class="my-account-content account-dashboard">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-20">
                            <div>
                                <h4 class="fw-semibold mb-1">Quotation {{ $quotation->quote_number }}</h4>
                                <small class="text-muted">
                                    Lead: {{ $quotation->leadDetails?->lead_number ?? ('#' . $quotation->lead_id) }}
                                    &nbsp;|&nbsp; Quote Date: {{ $quotation->quote_date ? \Carbon\Carbon::parse($quotation->quote_date)->format('d M Y') : 'N/A' }}
                                    &nbsp;|&nbsp; Expires: {{ $quotation->expiry_date ? \Carbon\Carbon::parse($quotation->expiry_date)->format('d M Y') : 'N/A' }}
                                </small>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('my-account-quotations.pdf', $quotation->id) }}" class="btn btn-sm btn-outline-danger">Download PDF</a>
                                <a href="{{ route('my-account-quotations') }}" class="btn btn-sm btn-outline-secondary">Back to Quotations</a>
                            </div>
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
                        @if (isset($errors) && $errors->any())
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        @endif

                        {{-- Status & Approve/Reject Action Card --}}
                        @php
                            $statusClass = match ($quotation->status) {
                                'sent'      => 'bg-warning text-dark',
                                'accepted'  => 'bg-success',
                                'rejected'  => 'bg-danger',
                                'converted' => 'bg-primary',
                                default     => 'bg-secondary',
                            };
                            $statusLabel = match ($quotation->status) {
                                'sent'     => 'Pending Your Approval',
                                'accepted' => 'Approved',
                                default    => ucfirst($quotation->status),
                            };
                            $amcDetail = $quotation->amcDetail->first();
                        @endphp
                        <div class="card mb-4">
                            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                                <div>
                                    <span class="text-muted me-2">Current Status:</span>
                                    <span class="badge {{ $statusClass }} fs-6">{{ $statusLabel }}</span>
                                    @if ($quotation->accepted_at)
                                        <div class="text-muted small mt-1">Approved on {{ \Carbon\Carbon::parse($quotation->accepted_at)->format('d M Y, h:i A') }}</div>
                                    @endif
                                </div>
                                @if ($quotation->status === 'sent')
                                    <div class="d-flex flex-wrap gap-2 w-100 w-sm-auto">
                                        <form action="{{ route('my-account-quotations.approve', $quotation->id) }}" method="POST"
                                            onsubmit="return confirm('Approve quotation {{ $quotation->quote_number }}?')">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm">
                                                Approve Quotation
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectDetailModal">
                                            Reject Quotation
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- AMC Plan Summary --}}
                        @if ($amcDetail)
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h6 class="mb-0 fw-semibold">AMC Plan Details</h6>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-4"><strong>Plan:</strong> {{ $amcDetail->amcPlan->plan_name ?? 'N/A' }}</div>
                                        <div class="col-md-4"><strong>Duration:</strong> {{ $amcDetail->plan_duration }} Month(s)</div>
                                        <div class="col-md-4"><strong>Plan Total:</strong> ₹{{ number_format($amcDetail->total_amount ?? 0, 2) }}</div>
                                        <div class="col-md-4"><strong>Start Date:</strong> {{ $amcDetail->plan_start_date ? \Carbon\Carbon::parse($amcDetail->plan_start_date)->format('d M Y') : 'N/A' }}</div>
                                        <div class="col-md-4"><strong>End Date:</strong> {{ $amcDetail->plan_end_date ? \Carbon\Carbon::parse($amcDetail->plan_end_date)->format('d M Y') : 'N/A' }}</div>
                                        <div class="col-md-4"><strong>Priority:</strong> {{ $amcDetail->priority_level ?? 'N/A' }}</div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- Itemized Products / Devices --}}
                        <div class="card mb-4">
                            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <h6 class="mb-0 fw-semibold">Quoted Devices / Products</h6>
                                @if ($quotation->products->whereNotNull('barcode_value')->isNotEmpty())
                                    <div class="d-flex flex-wrap gap-2">
                                        <a href="{{ route('my-account-quotations.barcodes.pdf', $quotation->id) }}" class="btn btn-sm btn-outline-danger">
                                            Download All Barcodes (PDF)
                                        </a>
                                        <a href="{{ route('my-account-quotations.barcodes.word', $quotation->id) }}" class="btn btn-sm btn-outline-primary">
                                            Download All Barcodes (Word)
                                        </a>
                                    </div>
                                @endif
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-striped align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Item / Model</th>
                                                <th>Type</th>
                                                <th>Serial No.</th>
                                                <th>Warranty</th>
                                                <th>Qty</th>
                                                <th>Unit Price</th>
                                                <th>Tax %</th>
                                                <th>Line Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($quotation->products as $idx => $product)
                                                <tr>
                                                    <td>{{ $idx + 1 }}</td>
                                                    <td>
                                                        <strong>{{ $product->name ?? 'N/A' }}</strong>
                                                        @if ($product->brand || $product->model_no)
                                                            <br><small class="text-muted">{{ trim(($product->brand ?? '') . ' ' . ($product->model_no ?? '')) }}</small>
                                                        @endif
                                                        @if ($product->existing_issues)
                                                            <br><small class="text-danger">Issues: {{ $product->existing_issues }}</small>
                                                        @endif
                                                        @if ($product->barcode_value)
                                                            <br>
                                                            <div class="mt-1">
                                                                @if ($product->barcode_image_url)
                                                                    <img src="{{ asset($product->barcode_image_url) }}" alt="{{ $product->barcode_value }}" style="height: 28px; width: auto;" class="d-block mb-1">
                                                                @endif
                                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                                    <small class="text-success">Barcode: <code>{{ $product->barcode_value }}</code></small>
                                                                    <a href="{{ route('my-account-quotations.product.barcode.download', [$quotation->id, $product->id]) }}"
                                                                       class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 11px;">
                                                                        Download Barcode
                                                                    </a>
                                                                </div>
                                                            </div>
                                                        @endif
                                                    </td>
                                                    <td>{{ $product->type ?? ($product->device_type ?? 'N/A') }}</td>
                                                    <td><code>{{ $product->serial_number ?? '—' }}</code></td>
                                                    <td>{{ ucwords(str_replace('_', ' ', $product->warranty_status ?? 'unknown')) }}</td>
                                                    <td>{{ $product->quantity }}</td>
                                                    <td>₹{{ number_format($product->unit_price ?? 0, 2) }}</td>
                                                    <td>{{ number_format($product->tax_rate ?? 0, 2) }}%</td>
                                                    <td class="fw-semibold">₹{{ number_format($product->line_total ?? 0, 2) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="9" class="text-center text-muted py-3">No items listed.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="card-footer">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        @if ($quotation->notes)
                                            <div class="small text-muted"><strong>Notes:</strong> {{ $quotation->notes }}</div>
                                        @endif
                                        @if ($quotation->terms_conditions)
                                            <div class="small text-muted mt-1"><strong>Terms:</strong> {{ $quotation->terms_conditions }}</div>
                                        @endif
                                    </div>
                                    <div class="col-md-6 text-start text-md-end">
                                        <div>Subtotal: <strong>₹{{ number_format($quotation->subtotal ?? 0, 2) }}</strong></div>
                                        <div>Discount: <strong class="text-danger">- ₹{{ number_format($quotation->discount_amount ?? 0, 2) }}</strong></div>
                                        <div>Tax: <strong>₹{{ number_format($quotation->tax_amount ?? 0, 2) }}</strong></div>
                                        <div class="fs-5 mt-1">Grand Total: <strong class="text-success">₹{{ number_format($quotation->total_amount ?? 0, 2) }}</strong></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Messages & Communication --}}
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0 fw-semibold">Messages with Our Team</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3" style="max-height: 320px; overflow-y: auto;">
                                    @forelse ($quotation->messages as $msg)
                                        <div class="p-3 mb-2 rounded border {{ $msg->sender_type === 'customer' ? 'bg-light border-primary' : 'bg-white' }}">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="fw-semibold">
                                                    {{ $msg->sender_name ?? ($msg->sender_type === 'customer' ? 'You' : 'Support Team') }}
                                                    <span class="badge {{ $msg->sender_type === 'customer' ? 'bg-primary' : 'bg-secondary' }} ms-1">
                                                        {{ $msg->sender_type === 'customer' ? 'Customer' : 'Team' }}
                                                    </span>
                                                </span>
                                                <small class="text-muted">{{ $msg->created_at ? $msg->created_at->format('d M Y, h:i A') : '' }}</small>
                                            </div>
                                            <div>{{ $msg->message }}</div>
                                        </div>
                                    @empty
                                        <p class="text-muted mb-0">No messages yet. Send a message below if you have any questions or changes.</p>
                                    @endforelse
                                </div>

                                <form action="{{ route('my-account-quotations.message', $quotation->id) }}" method="POST">
                                    @csrf
                                    <div class="mb-2">
                                        <label for="detail_message" class="form-label fw-semibold">Send a Message</label>
                                        <textarea name="message" id="detail_message" class="form-control" rows="3" required placeholder="Write your message here..."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Send Message</button>
                                </form>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Reject Modal --}}
    @if ($quotation->status === 'sent')
        <div class="modal fade" id="rejectDetailModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form action="{{ route('my-account-quotations.reject', $quotation->id) }}" method="POST">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Reject Quotation {{ $quotation->quote_number }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <label for="detail_reject_reason" class="form-label">Reason (Optional)</label>
                            <textarea name="reason" id="detail_reject_reason" class="form-control" rows="3" placeholder="Let us know why you are rejecting or what needs to be adjusted..."></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Confirm Reject</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
