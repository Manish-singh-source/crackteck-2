@extends('crm.layouts.master')

@section('content')
@php
    $badge = ['pending' => 'bg-warning text-dark', 'admin_approved' => 'bg-info', 'assigned_delivery_man' => 'bg-primary', 'order_accepted' => 'bg-primary', 'product_taken' => 'bg-dark', 'delivered' => 'bg-success', 'cancelled' => 'bg-danger', 'returned' => 'bg-secondary'];
    $codBadge = ['awaiting' => ['bg-warning text-dark', 'To collect'], 'collected' => ['bg-info', 'With staff'], 'settled' => ['bg-success', 'Settled']];
    $tabs = ['active' => 'In progress', 'late' => 'Late'] + collect($stages)->only(['pending', 'admin_approved', 'assigned_delivery_man', 'order_accepted', 'product_taken', 'delivered', 'cancelled'])->all() + ['cod' => 'COD & cash'];
@endphp
<div class="content"><div class="container-fluid">
    <div class="py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4 class="fs-18 fw-semibold m-0">Delivery Board</h4>
            <small class="text-muted">Approve, assign, track and close e-commerce deliveries, and settle cash on delivery.</small>
        </div>
        <div class="d-flex gap-2">
            @canroute('cash-received.index')<a href="{{ route('cash-received.index') }}" class="btn btn-sm btn-outline-secondary">Cash received (accounts)</a>@endcanroute
            @canroute('delivery-man.index')<a href="{{ route('delivery-man.index') }}" class="btn btn-sm btn-outline-secondary">Delivery staff</a>@endcanroute
        </div>
    </div>

    @if (session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

    <form class="card card-body py-2 mb-3" method="GET">
        <input type="hidden" name="stage" value="{{ $stage }}">
        <div class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label mb-0 small">Search</label><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Order number, customer name or phone"></div>
            <div class="col-md-3"><label class="form-label mb-0 small">Delivery person</label>
                <select name="staff_id" class="form-select form-select-sm"><option value="">Anyone</option>
                    @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(request('staff_id') == $s->id)>{{ $s->first_name }} {{ $s->last_name }} ({{ $s->staff_role === 'engineer' ? 'Engineer' : 'Delivery' }}{{ $s->status !== 'active' ? ', '.$s->status : '' }})</option>@endforeach
                </select></div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary">Filter</button> <a href="{{ route('delivery.order', ['stage' => $stage]) }}" class="btn btn-sm btn-light">Clear</a></div>
        </div>
    </form>

    <ul class="nav nav-tabs mb-0">
        @foreach ($tabs as $key => $label)
            <li class="nav-item"><a class="nav-link py-2 {{ $stage === $key ? 'active' : '' }} {{ $key === 'late' && ($counts['late'] ?? 0) > 0 ? 'text-danger' : '' }}" href="{{ route('delivery.order', array_filter(['stage' => $key, 'q' => request('q'), 'staff_id' => request('staff_id')])) }}">{{ $label }} <span class="badge bg-light text-dark">{{ (int) ($counts[$key] ?? 0) }}</span></a></li>
        @endforeach
    </ul>

    @if ($stage === 'cod')
        <div class="card mb-0 rounded-0 border-top-0">
            <div class="card-body">
                <h6 class="fw-semibold mb-2">Cash with staff</h6>
                @if ($cashInHand->isEmpty())
                    <p class="text-muted small mb-0">No cash collections recorded yet.</p>
                @else
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Staff</th><th class="text-end">In hand (not settled)</th><th>Collections</th><th>Oldest unsettled</th><th class="text-end">Settled to date</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($cashInHand as $row)
                            <tr>
                                <td>{{ $row->staff?->first_name }} {{ $row->staff?->last_name }}</td>
                                <td class="text-end fw-semibold {{ $row->in_hand > 0 ? 'text-danger' : '' }}">₹{{ number_format($row->in_hand, 2) }}</td>
                                <td>{{ $row->in_hand_count }}</td>
                                <td>@if ($row->oldest){{ \Carbon\Carbon::parse($row->oldest)->format('d M Y') }} <span class="text-muted small">({{ (int) \Carbon\Carbon::parse($row->oldest)->diffInDays(now()) }} days)</span>@else — @endif</td>
                                <td class="text-end">₹{{ number_format($row->settled, 2) }}</td>
                                <td class="text-end">
                                    @if ($row->in_hand > 0)
                                        @canroute('delivery.cod-settle')
                                        <form method="POST" action="{{ route('delivery.cod-settle') }}" class="d-inline" onsubmit="return confirm('Confirm accounts received ₹{{ number_format($row->in_hand, 2) }} in cash from {{ $row->staff?->first_name }}?')">
                                            @csrf <input type="hidden" name="staff_id" value="{{ $row->staff_id }}">
                                            <button class="btn btn-sm btn-success">Settle ₹{{ number_format($row->in_hand, 2) }}</button>
                                        </form>
                                        @endcanroute
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    @endif

    <div class="card {{ $stage === 'cod' ? 'mt-3' : 'rounded-top-0 border-top-0' }}">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Order</th><th>Customer</th><th>Deliver to</th><th class="text-end">Amount</th><th>Stage</th><th>Delivery person</th><th>Expected</th>
                        @if ($stage === 'cod')<th>COD</th>@endif<th style="min-width:270px">Update</th></tr>
                </thead>
                <tbody>
                @forelse ($orders as $order)
                    @php
                        $cod = $delivery->codPayment($order);
                        $late = $order->expected_delivery_date && $order->expected_delivery_date->lt(today()) && ! in_array($order->status, ['delivered', 'cancelled', 'returned']);
                        $moves = $delivery->transitions($order);
                    @endphp
                    <tr>
                        <td><a href="{{ route('order.view', $order->id) }}" class="fw-semibold">{{ $order->order_number }}</a>
                            <div class="small text-muted">{{ $order->created_at->format('d M Y') }} · {{ $order->order_items_count }} item(s)</div></td>
                        <td>{{ $order->customer?->first_name }} {{ $order->customer?->last_name }}<div class="small text-muted">{{ $order->customer?->phone }}</div></td>
                        <td class="small">{{ $order->shippingAddress?->city }}{{ $order->shippingAddress?->pincode ? ' - '.$order->shippingAddress->pincode : '' }}</td>
                        <td class="text-end">₹{{ number_format((float) $order->total_amount, 2) }}<div class="small {{ $cod ? 'text-warning' : 'text-muted' }}">{{ $cod ? 'COD' : 'Prepaid' }}</div></td>
                        <td><span class="badge {{ $badge[$order->status] ?? 'bg-secondary' }}">{{ $stages[$order->status] ?? $order->status }}</span>
                            <div class="small text-muted">{{ $order->updated_at->diffForHumans() }}</div></td>
                        <td>@if ($order->assignedPerson && $order->status !== 'admin_approved'){{ $order->assignedPerson->first_name }} {{ $order->assignedPerson->last_name }}<div class="small text-muted">{{ $order->assigned_person_type === 'engineer' ? 'Engineer' : 'Delivery' }}</div>@endif
                            @if (in_array($order->status, $delivery::ASSIGNABLE, true))
                                @canroute('order.assign-person')
                                @php $change = $order->status !== 'admin_approved' && $order->assignedPerson; @endphp
                                <details class="small"><summary class="text-primary">{{ $change ? 'Change person' : 'Assign' }}</summary>
                                    <form method="POST" action="{{ route('order.assign-person', $order->id) }}" class="mt-1" style="min-width:190px">@csrf @method('PUT')
                                        <select name="person_id" class="form-select form-select-sm mb-1" required aria-label="Delivery person for {{ $order->order_number }}">
                                            <option value="">Choose…</option>
                                            @foreach ($staff as $s)@if ($s->status === 'active' && ! ($change && $s->id === (int) $order->assigned_person_id) && (! $order->installation_count || $s->staff_role === 'engineer'))<option value="{{ $s->id }}">{{ $s->first_name }} {{ $s->last_name }} ({{ $s->staff_role === 'engineer' ? 'Engineer' : 'Delivery' }})</option>@endif @endforeach
                                        </select>
                                        <input name="note" maxlength="300" class="form-control form-control-sm mb-1" placeholder="{{ $change ? 'Reason for the change' : 'Note (optional)' }}" @required($change)>
                                        @if ($order->installation_count)<div class="text-muted mb-1">Needs installation: engineers only.</div>@endif
                                        <button class="btn btn-sm btn-primary py-0">{{ $change ? 'Change' : 'Assign' }}</button>
                                    </form>
                                </details>
                                @endcanroute
                            @elseif (! $order->assignedPerson)<span class="text-muted">—</span>@endif</td>
                        <td class="{{ $late ? 'text-danger fw-semibold' : '' }}">{{ $order->expected_delivery_date?->format('d M Y') ?? '—' }}@if ($late)<div class="small">Late</div>@endif</td>
                        @if ($stage === 'cod')
                            @php $state = $delivery->codState($order); $entry = $order->cashReceived->sortByDesc('id')->first(); @endphp
                            <td><span class="badge {{ $codBadge[$state][0] }}">{{ $codBadge[$state][1] }}</span> ₹{{ number_format((float) ($cod?->amount ?? 0), 2) }}
                                @if ($entry)<div class="small text-muted">by {{ $entry->staff?->first_name }} · {{ $entry->created_at->format('d M') }} · <a href="{{ route('cash-received.view', $entry->id) }}">entry</a></div>
                                @elseif ($order->status === 'delivered')
                                    @canroute('delivery.cod-collect')
                                    <form method="POST" action="{{ route('delivery.cod-collect', $order->id) }}" class="d-flex gap-1 mt-1">@csrf
                                        <input type="number" step="0.01" min="0" name="amount" value="{{ $cod?->amount }}" class="form-control form-control-sm" style="width:110px">
                                        <button class="btn btn-sm btn-outline-success text-nowrap">Cash collected</button></form>
                                    @endcanroute
                                @endif
                            </td>
                        @endif
                        <td>
                            @if ($moves || ! in_array($order->status, ['delivered', 'cancelled', 'returned']))
                                @canroute('delivery.order-status')
                                <form method="POST" action="{{ route('delivery.order-status', $order->id) }}" class="small">@csrf
                                    <div class="d-flex gap-1 mb-1">
                                        <select name="status" class="form-select form-select-sm">
                                            <option value="{{ $order->status }}">Keep: {{ $stages[$order->status] }}</option>
                                            @foreach ($moves as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                        </select>
                                        <input type="date" name="expected_delivery_date" class="form-control form-control-sm" style="width:135px" title="Expected delivery date" min="{{ today()->toDateString() }}" value="{{ $order->expected_delivery_date && $order->expected_delivery_date->gte(today()) ? $order->expected_delivery_date->toDateString() : '' }}">
                                    </div>
                                    <div class="d-flex gap-1"><input name="note" class="form-control form-control-sm" maxlength="500" placeholder="Note (needed to cancel / unassign / deliver)"><button class="btn btn-sm btn-primary">Save</button></div>
                                </form>
                                @endcanroute
                                @if ($order->status === 'order_accepted')<div class="small text-muted mt-1">Next: warehouse pickup on the <a href="{{ route('order.view', $order->id) }}">order page</a>.</div>@endif
                            @else
                                <span class="small text-muted">{{ $order->delivered_at ? 'Delivered '.$order->delivered_at->format('d M Y, h:i A') : 'Closed' }}</span>
                                @include('e-commerce.order.partials.goods-back')
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No orders in this view.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $orders->links() }}</div>
    </div>
</div></div>
@endsection
