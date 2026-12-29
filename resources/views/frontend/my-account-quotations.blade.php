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
                <li><span class="body-small">Quotations</span></li>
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
                            <li><span class="my-account-nav-item active">Quotations</span></li>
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
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h4 class="fw-semibold mb-0">My Quotations</h4>
                            <span class="badge bg-light text-dark border">{{ $quotations->count() }} Quotation(s)</span>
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

                        @if ($quotations->isEmpty())
                            <div class="alert alert-info">
                                No quotations have been sent to your account yet.
                            </div>
                        @else
                            {{-- Desktop / Tablet Table --}}
                            <div class="d-none d-md-block table-responsive border rounded">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-nowrap">Quotation No.</th>
                                            <th class="text-nowrap">Quote Date</th>
                                            <th class="text-nowrap">Expiry Date</th>
                                            <th class="text-nowrap">Items</th>
                                            <th class="text-nowrap">Amount</th>
                                            <th class="text-nowrap">Status</th>
                                            <th class="text-end text-nowrap">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($quotations as $quotation)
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
                                                <td class="text-nowrap">{{ $quotation->expiry_date ? \Carbon\Carbon::parse($quotation->expiry_date)->format('d M Y') : 'N/A' }}</td>
                                                <td class="text-nowrap">{{ $quotation->products->count() }} Item(s)</td>
                                                <td class="fw-semibold text-nowrap">₹{{ number_format($displayAmount, 2) }}</td>
                                                <td class="text-nowrap">
                                                    <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
                                                </td>
                                                <td class="text-end">
                                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                        <a href="{{ route('my-account-quotations.view', $quotation->id) }}"
                                                            class="btn btn-sm btn-outline-primary text-nowrap">
                                                            View
                                                        </a>
                                                        <a href="{{ route('my-account-quotations.pdf', $quotation->id) }}"
                                                            class="btn btn-sm btn-outline-danger text-nowrap">
                                                            Download PDF
                                                        </a>
                                                        @if ($quotation->status === 'sent')
                                                            <form action="{{ route('my-account-quotations.approve', $quotation->id) }}" method="POST" class="d-inline"
                                                                onsubmit="return confirm('Approve quotation {{ $quotation->quote_number }}?')">
                                                                @csrf
                                                                <button type="submit" class="btn btn-sm btn-success text-nowrap">Approve</button>
                                                            </form>
                                                            <button type="button" class="btn btn-sm btn-danger text-nowrap btn-open-reject"
                                                                data-id="{{ $quotation->id }}"
                                                                data-number="{{ $quotation->quote_number }}">
                                                                Reject
                                                            </button>
                                                        @endif
                                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap btn-open-message"
                                                            data-id="{{ $quotation->id }}"
                                                            data-number="{{ $quotation->quote_number }}">
                                                            Message ({{ $quotation->messages->count() }})
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            {{-- Mobile Card Layout --}}
                            <div class="d-md-none d-flex flex-column gap-3">
                                @foreach ($quotations as $quotation)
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
                                    <div class="card border shadow-sm">
                                        <div class="card-header bg-light d-flex justify-content-between align-items-center gap-2">
                                            <span class="fw-semibold">{{ $quotation->quote_number }}</span>
                                            <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-2 small mb-3">
                                                <div class="col-6">
                                                    <div class="text-muted">Quote Date</div>
                                                    <div class="fw-medium">{{ $quotation->quote_date ? \Carbon\Carbon::parse($quotation->quote_date)->format('d M Y') : 'N/A' }}</div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-muted">Expiry Date</div>
                                                    <div class="fw-medium">{{ $quotation->expiry_date ? \Carbon\Carbon::parse($quotation->expiry_date)->format('d M Y') : 'N/A' }}</div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-muted">Items</div>
                                                    <div class="fw-medium">{{ $quotation->products->count() }} Item(s)</div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-muted">Amount</div>
                                                    <div class="fw-semibold text-success">₹{{ number_format($displayAmount, 2) }}</div>
                                                </div>
                                            </div>

                                            <div class="d-grid gap-2">
                                                <div class="d-flex gap-2">
                                                    <a href="{{ route('my-account-quotations.view', $quotation->id) }}"
                                                        class="btn btn-sm btn-outline-primary flex-fill">
                                                        View Details
                                                    </a>
                                                    <a href="{{ route('my-account-quotations.pdf', $quotation->id) }}"
                                                        class="btn btn-sm btn-outline-danger flex-fill">
                                                        Download PDF
                                                    </a>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-outline-secondary w-100 btn-open-message"
                                                    data-id="{{ $quotation->id }}"
                                                    data-number="{{ $quotation->quote_number }}">
                                                    Message ({{ $quotation->messages->count() }})
                                                </button>
                                                @if ($quotation->status === 'sent')
                                                    <div class="d-flex gap-2">
                                                        <form action="{{ route('my-account-quotations.approve', $quotation->id) }}" method="POST" class="flex-fill"
                                                            onsubmit="return confirm('Approve quotation {{ $quotation->quote_number }}?')">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-success w-100">Approve</button>
                                                        </form>
                                                        <button type="button" class="btn btn-sm btn-danger flex-fill btn-open-reject"
                                                            data-id="{{ $quotation->id }}"
                                                            data-number="{{ $quotation->quote_number }}">
                                                            Reject
                                                        </button>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Reject Quotation Modal --}}
    <div class="modal fade" id="rejectQuotationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="rejectQuotationForm" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Reject Quotation <span id="rejectQuoteNumber"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label for="reject_reason" class="form-label">Reason (Optional)</label>
                        <textarea name="reason" id="reject_reason" class="form-control" rows="3" placeholder="Let us know why you are rejecting or what needs to be changed..."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Confirm Reject</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Send Message Modal --}}
    <div class="modal fade" id="messageQuotationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="messageQuotationForm" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Send Message — <span id="messageQuoteNumber"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label for="quotation_message_text" class="form-label">Your Message <span class="text-danger">*</span></label>
                        <textarea name="message" id="quotation_message_text" class="form-control" rows="4" required placeholder="Type your question or feedback about this quotation..."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const rejectBase = "{{ url('website/my-account-quotations') }}";

            document.querySelectorAll('.btn-open-reject').forEach(btn => {
                btn.addEventListener('click', function() {
                    document.getElementById('rejectQuoteNumber').textContent = this.dataset.number;
                    document.getElementById('rejectQuotationForm').action = rejectBase + '/' + this.dataset.id + '/reject';
                    document.getElementById('reject_reason').value = '';
                    new bootstrap.Modal(document.getElementById('rejectQuotationModal')).show();
                });
            });

            document.querySelectorAll('.btn-open-message').forEach(btn => {
                btn.addEventListener('click', function() {
                    document.getElementById('messageQuoteNumber').textContent = this.dataset.number;
                    document.getElementById('messageQuotationForm').action = rejectBase + '/' + this.dataset.id + '/message';
                    document.getElementById('quotation_message_text').value = '';
                    new bootstrap.Modal(document.getElementById('messageQuotationModal')).show();
                });
            });
        });
    </script>
@endsection
