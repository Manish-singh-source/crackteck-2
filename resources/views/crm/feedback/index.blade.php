@extends('crm.layouts.master')

@section('content')
@use('App\Models\Feedback', 'F')
@php
    $total = (int) ($stats->total ?? 0);
    $pct = fn ($n) => $total ? round($n * 100 / $total) : 0;
    $stars = fn ($r) => str_repeat('★', (int) $r).str_repeat('☆', 5 - (int) $r);
    $reviewColors = ['new' => 'danger', 'reviewed' => 'info', 'actioned' => 'success'];
    $name = fn ($p) => $p ? trim($p->first_name.' '.$p->last_name) : 'Unknown';
@endphp
<div class="content">
    <div class="container-fluid">
        <div class="py-3 d-flex align-items-sm-center flex-sm-row flex-column gap-2">
            <div class="flex-grow-1">
                <h4 class="fs-18 fw-semibold m-0">Customer Feedback</h4>
            </div>
            <div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addFeedbackModal"><i class="las la-plus"></i> Record Feedback</button>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif

        {{-- Summary --}}
        <div class="row g-3 mb-3">
            <div class="col-md-6 col-xl-3">
                <div class="card mb-0 h-100"><div class="card-body">
                    <div class="text-muted small">Average Rating</div>
                    <div class="fs-22 fw-bold">{{ $total ? number_format((float) $stats->avg_rating, 1) : '—' }} <span class="text-warning fs-16">★</span></div>
                    <div class="small text-muted">from {{ $total }} feedback</div>
                </div></div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card mb-0 h-100"><div class="card-body">
                    <div class="text-muted small mb-2">Sentiment</div>
                    <div class="progress mb-2" style="height: 10px;">
                        <div class="progress-bar bg-success" style="width: {{ $pct($stats->positive) }}%" title="Positive"></div>
                        <div class="progress-bar bg-warning" style="width: {{ $pct($stats->neutral) }}%" title="Neutral"></div>
                        <div class="progress-bar bg-danger" style="width: {{ $pct($stats->negative) }}%" title="Negative"></div>
                    </div>
                    <div class="small d-flex justify-content-between">
                        <a href="{{ route('customer-feedback.index', ['sentiment' => 'positive']) }}" class="text-success">{{ $pct($stats->positive) }}% positive</a>
                        <a href="{{ route('customer-feedback.index', ['sentiment' => 'neutral']) }}" class="text-warning">{{ $pct($stats->neutral) }}% neutral</a>
                        <a href="{{ route('customer-feedback.index', ['sentiment' => 'negative']) }}" class="text-danger">{{ $pct($stats->negative) }}% negative</a>
                    </div>
                </div></div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card mb-0 h-100"><div class="card-body py-2">
                    @for ($r = 5; $r >= 1; $r--)
                        @php($n = (int) ($distribution[$r] ?? 0))
                        <a href="{{ route('customer-feedback.index', ['rating' => $r]) }}" class="d-flex align-items-center gap-2 small text-decoration-none text-body">
                            <span style="width: 22px;">{{ $r }}★</span>
                            <div class="progress flex-grow-1" style="height: 6px;"><div class="progress-bar bg-warning" style="width: {{ $pct($n) }}%"></div></div>
                            <span class="text-muted" style="width: 28px; text-align: right;">{{ $n }}</span>
                        </a>
                    @endfor
                </div></div>
            </div>
            <div class="col-md-6 col-xl-3">
                <a href="{{ route('customer-feedback.index', ['review_status' => 'new']) }}" class="text-decoration-none">
                    <div class="card mb-0 h-100"><div class="card-body">
                        <div class="text-muted small">Awaiting Review</div>
                        <div class="fs-22 fw-bold text-danger">{{ (int) $stats->pending_review }}</div>
                        <div class="small text-muted">new feedback not yet reviewed</div>
                    </div></div>
                </a>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end mb-3">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Search</label>
                        <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Customer, phone or comment">
                    </div>
                    <div class="col-6 col-md-1">
                        <label class="form-label small mb-1">Rating</label>
                        <select name="rating" class="form-select">
                            <option value="">All</option>
                            @for ($r = 5; $r >= 1; $r--)<option value="{{ $r }}" @selected(($filters['rating'] ?? '') == $r)>{{ $r }}★</option>@endfor
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Review Status</label>
                        <select name="review_status" class="form-select">
                            <option value="">All</option>
                            @foreach (F::REVIEW_STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['review_status'] ?? '') === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Service Type</label>
                        <select name="service_type" class="form-select">
                            <option value="">All</option>
                            @foreach ($serviceTypes as $t)<option value="{{ $t }}" @selected(($filters['service_type'] ?? '') === $t)>{{ ucwords(str_replace('_', ' ', $t)) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-1">
                        <label class="form-label small mb-1">From</label>
                        <input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="col-6 col-md-1">
                        <label class="form-label small mb-1">To</label>
                        <input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}">
                    </div>
                    <input type="hidden" name="sentiment" value="{{ $filters['sentiment'] ?? '' }}">
                    <div class="col-md-2 d-flex gap-1">
                        <button class="btn btn-primary flex-grow-1"><i class="las la-filter"></i> Filter</button>
                        @if (array_filter($filters))<a href="{{ route('customer-feedback.index') }}" class="btn btn-light" title="Clear"><i class="las la-times"></i></a>@endif
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Rating</th>
                                <th>Comments</th>
                                <th>Service</th>
                                <th>Source</th>
                                <th>Review</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($feedbacks as $f)
                                <tr class="{{ $f->rating <= 2 && $f->review_status === 'new' ? 'table-danger' : '' }}">
                                    <td class="small text-nowrap">{{ $f->created_at?->format('d M Y') }}<div class="text-muted">{{ $f->created_at?->format('h:i A') }}</div></td>
                                    <td>{{ $name($f->customer) }}<div class="small text-muted">{{ $f->customer->phone ?? '' }}</div></td>
                                    <td class="text-nowrap"><span class="text-{{ $f->rating >= 4 ? 'success' : ($f->rating == 3 ? 'warning' : 'danger') }}" title="{{ $f->rating }}/5">{{ $stars($f->rating) }}</span></td>
                                    <td style="max-width: 300px;">{{ $f->comments ?: '—' }}
                                        @if ($f->admin_notes)<div class="small text-muted mt-1"><i class="las la-sticky-note"></i> {{ \Illuminate\Support\Str::limit($f->admin_notes, 80) }}</div>@endif
                                    </td>
                                    <td class="small">
                                        @if ($f->serviceRequest)
                                            #{{ $f->serviceRequest->request_id }}<div class="text-muted">{{ ucwords(str_replace('_', ' ', (string) $f->service_type)) }}</div>
                                        @else
                                            {{ $f->service_type ? ucwords(str_replace('_', ' ', $f->service_type)) : '—' }}
                                        @endif
                                    </td>
                                    <td class="small">{{ $f->source === 'web' ? 'Recorded by staff' : 'Mobile app' }}</td>
                                    <td>
                                        <span class="badge bg-{{ $reviewColors[$f->review_status] ?? 'secondary' }}">{{ F::REVIEW_STATUSES[$f->review_status] ?? $f->review_status }}</span>
                                        @if ($f->complaints_count)<div class="small mt-1"><a href="{{ route('complaints.index', ['search' => $f->customer->phone ?? '']) }}">{{ $f->complaints_count }} complaint(s)</a></div>@endif
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <button type="button" class="btn btn-sm btn-light review-btn"
                                            data-url="{{ route('customer-feedback.review', $f) }}"
                                            data-customer="{{ $name($f->customer) }}"
                                            data-rating="{{ $stars($f->rating) }}"
                                            data-comments="{{ $f->comments }}"
                                            data-status="{{ $f->review_status }}"
                                            data-notes="{{ $f->admin_notes }}"
                                            title="Review"><i class="las la-clipboard-check"></i></button>
                                        <a href="{{ route('complaints.create', ['feedback_id' => $f->id]) }}" class="btn btn-sm btn-light {{ $f->rating <= 2 ? 'text-danger' : '' }}" title="Raise complaint from this feedback"><i class="las la-exclamation-triangle"></i></a>
                                        <form method="POST" action="{{ route('customer-feedback.destroy', $f) }}" class="d-inline" onsubmit="return confirm('Delete this feedback?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-light text-danger" title="Delete"><i class="las la-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">No feedback found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $feedbacks->links() }}</div>
            </div>
        </div>
    </div>
</div>

{{-- Review modal --}}
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="reviewForm" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Review Feedback</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 p-2 bg-light rounded">
                    <div class="fw-semibold" id="r_customer"></div>
                    <div class="text-warning" id="r_rating"></div>
                    <div class="small" id="r_comments" style="white-space: pre-line;"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Review Status</label>
                    <select name="review_status" id="r_status" class="form-select">
                        @foreach (F::REVIEW_STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                    <div class="form-text">Reviewed = seen by the team. Actioned = follow-up done (e.g. called the customer).</div>
                </div>
                <div>
                    <label class="form-label">Internal Notes <span class="text-muted small">(not visible to the customer)</span></label>
                    <textarea name="admin_notes" id="r_notes" class="form-control" rows="3" maxlength="5000"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

{{-- Record feedback modal --}}
<div class="modal fade" id="addFeedbackModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('customer-feedback.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Record Customer Feedback</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" id="fb_customer" class="form-select" required>
                        <option value="">Select customer</option>
                        @foreach ($customers as $cu)
                            <option value="{{ $cu->id }}" @selected(old('customer_id') == $cu->id)>{{ trim($cu->first_name.' '.$cu->last_name) }}{{ $cu->phone ? ' · '.$cu->phone : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Service Request <span class="text-muted small">(optional)</span></label>
                    <select name="service_id" id="fb_service" class="form-select"><option value="">None</option></select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Rating <span class="text-danger">*</span></label>
                    <div class="d-flex gap-3">
                        @for ($r = 1; $r <= 5; $r++)
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="rating" id="rate{{ $r }}" value="{{ $r }}" required @checked(old('rating') == $r)>
                                <label class="form-check-label" for="rate{{ $r }}">{{ $r }}★</label>
                            </div>
                        @endfor
                    </div>
                </div>
                <div>
                    <label class="form-label">Comments</label>
                    <textarea name="comments" class="form-control" rows="3" maxlength="5000" placeholder="What the customer said">{{ old('comments') }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Feedback</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
(() => {
    const reviewModal = new bootstrap.Modal(document.getElementById('reviewModal'));
    document.querySelectorAll('.review-btn').forEach((btn) => btn.addEventListener('click', () => {
        document.getElementById('reviewForm').action = btn.dataset.url;
        document.getElementById('r_customer').textContent = btn.dataset.customer;
        document.getElementById('r_rating').textContent = btn.dataset.rating;
        document.getElementById('r_comments').textContent = btn.dataset.comments || 'No comments.';
        document.getElementById('r_status').value = btn.dataset.status === 'new' ? 'reviewed' : btn.dataset.status;
        document.getElementById('r_notes').value = btn.dataset.notes || '';
        reviewModal.show();
    }));

    const customer = document.getElementById('fb_customer');
    const service = document.getElementById('fb_service');
    const urlFor = (id) => @json(route('complaints.customer-services', ['customer' => '__ID__'])).replace('__ID__', id);
    customer.addEventListener('change', async () => {
        service.innerHTML = '<option value="">None</option>';
        if (!customer.value) return;
        try {
            const items = await (await fetch(urlFor(customer.value), { headers: { Accept: 'application/json' } })).json();
            items.forEach((s) => service.add(new Option(s.label, s.id)));
        } catch (e) { /* keep None */ }
    });

    @if ($errors->any() && old('rating'))
        new bootstrap.Modal(document.getElementById('addFeedbackModal')).show();
    @endif
})();
</script>
@endsection
