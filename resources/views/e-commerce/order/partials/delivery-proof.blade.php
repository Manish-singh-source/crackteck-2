{{-- Round 5 rows 135-137, 141-143: proof of delivery and failed attempts. Expects $order. --}}
@php
    $attempts = \Illuminate\Support\Facades\DB::table('order_delivery_attempts as a')->leftJoin('staff as s', 's.id', '=', 'a.staff_id')
        ->where('a.order_id', $order->id)->orderByDesc('a.attempted_at')->get(['a.*', 's.first_name', 's.last_name']);
    $reasons = \App\Services\DeliveryAttemptService::REASONS;
    $attemptBadge = ['rescheduled' => 'bg-info-subtle text-info', 'return_requested' => 'bg-warning-subtle text-warning', 'return_approved' => 'bg-secondary-subtle text-secondary', 'return_rejected' => 'bg-danger-subtle text-danger', 'open' => 'bg-light text-dark'];
    $photos = $order->delivery_photos ?? [];
@endphp
<div class="card" id="delivery-proof-card">
    <div class="card-header border-bottom-dashed d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">Proof of Delivery</h5>
        @if ($order->status === 'delivered')
            @canroute('delivery.proof')<a href="{{ route('delivery.proof', $order->id) }}" target="_blank" class="small"><i class="mdi mdi-printer"></i> Print</a>@endcanroute
        @endif
    </div>
    <div class="card-body small">
        @if ($order->status === 'delivered' || $photos || $order->delivery_signature)
            <div class="mb-1"><span class="text-muted">Confirmed by:</span>
                @if ($order->delivery_confirmation === 'otp')<span class="badge bg-success-subtle text-success">Customer OTP</span> {{ $order->otp_verified_at?->format('d M Y, h:i A') }}
                @elseif ($order->status === 'delivered')<span class="badge bg-warning-subtle text-warning">Office (no OTP)</span>
                @else — @endif
            </div>
            <div class="mb-1"><span class="text-muted">Received by:</span> {{ $order->received_by_name ?: '—' }}</div>
            <div class="mb-2"><span class="text-muted">Signature:</span>
                @if ($order->delivery_signature)<br><img src="{{ \App\Support\ApiMediaUrl::make($order->delivery_signature) }}" alt="Customer signature" style="max-width:220px;max-height:90px" class="border rounded bg-white">
                @else {{ $order->requires_signature ? 'Required, not captured' : 'Not captured' }} @endif
            </div>
            <div class="d-flex flex-wrap gap-1">
                @forelse ($photos as $p)
                    <a href="{{ \App\Support\ApiMediaUrl::make($p) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($p) }}" alt="Delivery photo" style="width:64px;height:64px;object-fit:cover" class="rounded border"></a>
                @empty
                    <span class="text-muted">No delivery photo.</span>
                @endforelse
            </div>
        @else
            <p class="text-muted mb-0">Captured in the delivery app at handover: customer OTP, photo of the package, signature and receiver's name.</p>
        @endif

        @if ($attempts->isNotEmpty())
            <hr>
            <div class="fw-semibold mb-1">Failed attempts ({{ $attempts->count() }})</div>
            @foreach ($attempts as $a)
                <div class="border rounded p-2 mb-1">
                    <div class="d-flex justify-content-between"><span>{{ \Carbon\Carbon::parse($a->attempted_at)->format('d M, h:i A') }} · {{ trim($a->first_name.' '.$a->last_name) ?: 'Office' }}</span>
                        <span class="badge {{ $attemptBadge[$a->status] ?? 'bg-light' }}">{{ ucwords(str_replace('_', ' ', $a->status)) }}</span></div>
                    <div>{{ $reasons[$a->reason] ?? $a->reason }}{{ $a->notes ? ' – '.$a->notes : '' }}</div>
                    @if ($a->rescheduled_to)<div class="text-info">Rescheduled to {{ \Carbon\Carbon::parse($a->rescheduled_to)->format('d M Y') }}</div>@endif
                    @foreach (json_decode((string) $a->photos, true) ?: [] as $p)<a href="{{ \App\Support\ApiMediaUrl::make($p) }}" target="_blank"><img src="{{ \App\Support\ApiMediaUrl::make($p) }}" style="width:44px;height:44px;object-fit:cover" class="rounded border me-1"></a>@endforeach
                    @if ($a->review_note)<div class="text-muted">Review: {{ $a->review_note }}</div>@endif
                    @if ($a->status === 'return_requested')
                        @canroute('delivery.attempt-review')
                            <form method="POST" action="{{ route('delivery.attempt-review', $a->id) }}" class="d-flex gap-1 mt-1">@csrf
                                <input name="review_note" class="form-control form-control-sm" maxlength="500" placeholder="Note (required to reject)">
                                <button name="decision" value="approve" class="btn btn-sm btn-success text-nowrap">Approve return</button>
                                <button name="decision" value="reject" class="btn btn-sm btn-outline-danger">Reject</button>
                            </form>
                        @endcanroute
                    @endif
                </div>
            @endforeach
        @endif

        @if ($order->status === 'product_taken')
            @canroute('delivery.attempt')
                <details class="mt-2" @if ($errors->hasAny(['reason', 'next_step', 'rescheduled_to', 'order'])) open @endif>
                    <summary class="text-danger" style="cursor:pointer">Record failed delivery attempt</summary>
                    @if ($errors->hasAny(['reason', 'action', 'rescheduled_to', 'order', 'notes']))<div class="alert alert-danger py-1 mt-1">{{ $errors->first('order') ?: $errors->first('reason') ?: $errors->first('rescheduled_to') ?: $errors->first('notes') }}</div>@endif
                    <form method="POST" action="{{ route('delivery.attempt', $order->id) }}" class="mt-2">@csrf
                        <select name="reason" class="form-select form-select-sm mb-1" required>@foreach ($reasons as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                        <input name="notes" class="form-control form-control-sm mb-1" maxlength="1000" placeholder="Details">
                        <div class="d-flex gap-2 mb-1">
                            <label><input type="radio" name="next_step" value="reschedule" checked> Reschedule</label>
                            <label><input type="radio" name="next_step" value="return"> Return to warehouse (needs approval)</label>
                        </div>
                        <input type="date" name="rescheduled_to" class="form-control form-control-sm mb-1" min="{{ today()->addDay()->toDateString() }}" max="{{ today()->addDays(30)->toDateString() }}">
                        <button class="btn btn-sm btn-outline-danger w-100">Save attempt</button>
                    </form>
                </details>
            @endcanroute
        @endif
    </div>
</div>
