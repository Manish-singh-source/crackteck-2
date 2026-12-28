{{-- Delivery status update + tracking log. Expects $order. --}}
@php
    $deliverySvc = app(\App\Services\OrderDeliveryService::class);
    $moves = $deliverySvc->transitions($order);
    $stages = \App\Services\OrderDeliveryService::STAGES;
    $logs = $order->statusLogs()->with('staff')->get();
@endphp
<div class="card" id="delivery-status-card">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">Delivery Status</h5>
        @canroute('delivery.order')<a href="{{ route('delivery.order') }}" class="small">Delivery board</a>@endcanroute
    </div>
    <div class="card-body">
        @if ($errors->hasAny(['status', 'note', 'expected_delivery_date']))
            <div class="alert alert-danger py-2 small">{{ $errors->first('status') ?: $errors->first('note') ?: $errors->first('expected_delivery_date') }}</div>
        @endif

        @if (! in_array($order->status, ['delivered', 'cancelled', 'returned']))
            @canroute('delivery.order-status')
            <form method="POST" action="{{ route('delivery.order-status', $order->id) }}" class="mb-3">
                @csrf
                <div class="mb-2">
                    <label class="form-label mb-0 small">Move to</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="{{ $order->status }}">Keep: {{ $stages[$order->status] ?? $order->status }}</option>
                        @foreach ($moves as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    @if ($order->status === 'admin_approved')<div class="form-text">Assign a delivery person in the card below.</div>@endif
                    @if ($order->status === 'assigned_delivery_man')<div class="form-text">To give it to someone else, use the card below.</div>@endif
                    @if ($order->status === 'order_accepted')<div class="form-text">Next step: confirm the warehouse pickup below.</div>@endif
                    @if ($order->status === 'product_taken')<div class="form-text">The delivery person normally closes this with the customer's OTP in the app.</div>@endif
                </div>
                <div class="mb-2">
                    <label class="form-label mb-0 small">Expected delivery date</label>
                    <input type="date" name="expected_delivery_date" class="form-control form-control-sm" min="{{ today()->toDateString() }}" value="{{ old('expected_delivery_date', $order->expected_delivery_date && $order->expected_delivery_date->gte(today()) ? $order->expected_delivery_date->toDateString() : '') }}">
                </div>
                <div class="mb-2">
                    <label class="form-label mb-0 small">Note</label>
                    <input name="note" class="form-control form-control-sm" maxlength="500" value="{{ old('note') }}" placeholder="Needed to cancel, unassign or mark delivered">
                </div>
                <button class="btn btn-sm btn-primary w-100">Update delivery</button>
            </form>
            @endcanroute
        @endif

        @include('e-commerce.order.partials.goods-back')
        <h6 class="fw-semibold small text-uppercase text-muted">Tracking</h6>
        @if ($logs->isEmpty())
            <p class="small text-muted mb-0">No status changes logged yet.</p>
        @else
            <ul class="list-unstyled small mb-0 border-start ps-3">
                @foreach ($logs as $log)
                    <li class="mb-2 position-relative">
                        <span class="position-absolute rounded-circle bg-{{ $log->to_status === 'cancelled' ? 'danger' : ($log->to_status === 'delivered' ? 'success' : 'primary') }}" style="width:9px;height:9px;left:-21px;top:5px"></span>
                        <strong>{{ $log->from_status === $log->to_status ? 'Updated' : ($stages[$log->to_status] ?? $log->to_status) }}</strong>
                        <span class="text-muted">· {{ $log->created_at->format('d M Y, h:i A') }}</span>
                        <div class="text-muted">{{ $log->source === 'app' ? 'App' : ($log->source === 'web' ? 'Web panel' : 'System') }}{{ $log->staff ? ' · '.$log->staff->first_name.' '.$log->staff->last_name : '' }}</div>
                        @if ($log->note)<div>{{ $log->note }}</div>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
