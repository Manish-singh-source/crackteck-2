{{-- A cancelled order whose goods are not in stock again yet. Expects $order. --}}
@if ($order->status === 'cancelled' && \App\Services\OrderStock::isHeld($order))
@canroute('delivery.goods-back')
<form method="POST" action="{{ route('delivery.goods-back', $order->id) }}" class="mt-1" onsubmit="return confirm('Are the goods of this order back in the warehouse? They will be added to stock.')">@csrf
    <button class="btn btn-sm btn-outline-success py-0">Goods are back in the warehouse</button>
</form>
@endcanroute
@endif
