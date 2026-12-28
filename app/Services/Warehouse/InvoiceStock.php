<?php

namespace App\Services\Warehouse;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Services\BranchStockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Goods of a sales invoice: exact units are reserved when it is generated and leave stock when it is dispatched. */
class InvoiceStock
{
    public static function serialIds(InvoiceItem $item): array
    {
        return array_map('intval', json_decode($item->serial_ids ?? '[]', true) ?: []);
    }

    /**
     * Reserve the goods of a generated invoice. Call inside a transaction, after its items are saved.
     *
     * @param  array<int,string[]>  $codes  item id => serial numbers
     */
    public function reserve(Invoice $invoice, array $codes): void
    {
        $items = $invoice->items()->whereNotNull('product_id')->with('product')->orderBy('id')->get();
        if ($items->isEmpty()) {
            return;
        }
        $invoice->update(['fulfilment' => 'reserved']);
        foreach ($items as $item) {
            $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
            $item->warehouse_id ??= BranchStockService::defaultWarehouseId();
            $item->save();
            // This invoice is already counted as reserved, so nothing below zero may be left.
            if (($left = StockFigures::available($product->id, $item->warehouse_id)) < 0) {
                $this->fail("{$product->product_name}: only ".max(0, $left + (int) $item->quantity)." available in {$item->warehouse?->name}, {$item->quantity} on the invoice.");
            }
            $serials = Serials::pickInStock($product, $codes[$item->id] ?? [], (int) $item->quantity, $item->warehouse_id);
            Serials::reserve($serials);
            $item->update(['serial_ids' => $serials->isEmpty() ? null : json_encode($serials->pluck('id')->all())]);
        }
    }

    /** The invoice is cancelled before the goods left. */
    public function release(Invoice $invoice): void
    {
        if ($invoice->fulfilment === 'dispatched') {
            $this->fail('The goods are out for delivery. Record them as not delivered first, then cancel the invoice.', 'reason');
        }
        if ($invoice->fulfilment === 'delivered') {
            $this->fail('The goods are delivered. Record a sales return instead of cancelling the invoice.', 'reason');
        }
        if ($invoice->fulfilment === 'reserved') {
            $invoice->deliveries()->where('status', 'assigned')->update(['status' => 'cancelled', 'close_reason' => 'Invoice cancelled']);
            $invoice->items->each(fn ($i) => Serials::release(self::serialIds($i)));
            $invoice->update(['fulfilment' => null]);
        }
    }

    /** The sale a unit belongs to. @return array{invoice:?Invoice,item:?InvoiceItem,order:?\App\Models\Order} */
    public static function saleOf(ProductSerial $serial): array
    {
        $item = InvoiceItem::whereJsonContains('serial_ids', $serial->id)->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['draft', 'cancelled']))->latest('id')->first();
        $orderItem = \App\Models\OrderItem::where(fn ($q) => $q->where('product_serial_id', $serial->id)->orWhereJsonContains('product_serial_ids', $serial->id))->latest('id')->first();
        // A unit that came back and was sold again belongs to the later sale.
        if ($item && $orderItem && $orderItem->updated_at?->gt($item->created_at)) {
            $item = null;
        }

        return ['invoice' => $item?->invoice, 'item' => $item, 'order' => $item ? null : ($orderItem ? \App\Models\Order::find($orderItem->order_id) : null)];
    }

    private function fail(string $message, string $field = 'items'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
