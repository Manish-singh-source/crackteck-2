<?php

namespace App\Services\Warehouse;

use App\Models\EngineerStockLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ReturnOrder;
use App\Models\ServiceRequest;
use App\Models\StockReturn;
use App\Models\WarrantyClaim;
use App\Services\BranchStockService;
use App\Services\StaffAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goods coming back from customers. They wait in quarantine, outside available stock, until someone inspects them:
 * good units are restocked, the others go to repair, warranty claim or scrap approval. The serial number never changes.
 */
class StockReturns
{
    /** Return entered at the warehouse. $d: return_date, reason, remarks, photos, engineer_id. */
    public function receive(Product $product, int $warehouseId, int $quantity, ?string $code, ?string $reference, array $d): StockReturn
    {
        $return = DB::transaction(function () use ($product, $warehouseId, $quantity, $code, $reference, $d) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            [$invoice, $order, $request] = [null, null, null];
            if ($reference = trim((string) $reference)) {
                $invoice = Invoice::where('invoice_number', $reference)->first();
                $order = $invoice ? null : Order::where('order_number', $reference)->first();
                $request = $invoice || $order ? null : ServiceRequest::where('request_id', $reference)->first();
                if (! $invoice && ! $order && ! $request) {
                    $this->fail("No invoice, order or service request with number {$reference}.");
                }
            }
            $serial = null;
            if ($product->isSerialized()) {
                if ($quantity !== 1 || ! $code) {
                    $this->fail('Scan the serial number. Every serialized unit is returned on its own.');
                }
                $serial = ProductSerial::where('product_id', $product->id)->code($code)->lockForUpdate()->first() ?? $this->fail("Serial {$code} is not a unit of {$product->product_name}.");
                if (! in_array($serial->status, [...ProductSerial::WITH_CUSTOMER, 'used'], true)) {
                    $this->fail("Serial {$code} is ".mb_strtolower(ProductSerial::STATUSES[$serial->status][0]).', not with a customer.');
                }
                $sale = InvoiceStock::saleOf($serial);
                if (($invoice && $sale['invoice']?->id !== $invoice->id) || ($order && $sale['order']?->id !== $order->id)) {
                    $this->fail("Serial {$code} was not sold on {$reference}.");
                }
                $invoice ??= $sale['invoice'];
                $order ??= $invoice ? null : $sale['order'];
            } else {
                $sold = $invoice ? (in_array($invoice->fulfilment, ['delivered', 'legacy'], true) ? (int) $invoice->items()->where('product_id', $product->id)->sum('quantity') : 0)
                    : ($order ? ($order->status === 'cancelled' ? 0 : (int) $order->orderItems()->where('product_id', $product->id)->sum('quantity'))
                    : ($request ? $this->usedOnCase($request->id, $product->id) : $this->fail('Enter the invoice, order or service request the goods came from.')));
                $back = (int) StockReturn::where('product_id', $product->id)->where($invoice ? 'invoice_id' : ($order ? 'order_id' : 'service_request_id'), ($invoice ?? $order ?? $request)->id)->sum('quantity');
                if ($quantity > $sold - $back) {
                    $this->fail('Only '.max(0, $sold - $back)." of {$product->product_name} can still come back from {$reference}.");
                }
            }

            return $this->quarantine($product, $serial, $quantity, $warehouseId, $d + ['invoice_id' => $invoice?->id, 'order_id' => $order?->id, 'service_request_id' => $request?->id, 'customer_id' => $invoice?->customer_id ?? $order?->customer_id ?? $request?->customer_id]);
        });
        StaffAlert::send('Return to inspect', "{$return->return_number}: {$return->product?->product_name} × {$return->quantity}.", 'stock_return', 'stock-returns.show', [$return->id]);

        return $return;
    }

    private function usedOnCase(int $requestId, int $productId): int
    {
        return (int) EngineerStockLog::where('type', 'consume')->where('service_request_id', $requestId)->whereHas('stock', fn ($q) => $q->where('product_id', $productId))->sum('quantity');
    }

    /** Put units into quarantine. They are not part of warehouse stock. */
    public function quarantine(Product $product, ?ProductSerial $serial, int $quantity, int $warehouseId, array $d): StockReturn
    {
        $return = StockReturn::create(array_filter($d, fn ($v) => $v !== null && $v !== []) + [
            'return_number' => DocNumber::next('stock_returns', 'return_number', 'SRT'), 'product_id' => $product->id, 'product_serial_id' => $serial?->id, 'quantity' => $serial ? 1 : $quantity, 'warehouse_id' => $warehouseId,
            'return_date' => today(), 'reason' => 'Returned by customer', 'received_by' => auth('staff_web')->id() ?? auth('staff_api')->id(), 'status' => 'pending',
        ]);
        $serial?->update(['status' => 'returned', 'warehouse_id' => $warehouseId, 'engineer_stock_id' => null]);
        BranchStockService::note($product->id, $warehouseId, $return->quantity, 'return_received', $return, "{$return->return_number}: waiting for inspection");

        return $return;
    }

    /** Credit note entered in Accounts: the goods go to quarantine, unless the warehouse already took them in. */
    public function fromSalesReturn(\App\Models\SalesReturn $sales, \App\Models\InvoiceItem $item, int $quantity, bool $good): void
    {
        $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
        foreach (StockReturn::where('invoice_id', $item->invoice_id)->where('product_id', $product->id)->whereNull('sales_return_id')->orderBy('id')->lockForUpdate()->get() as $r) {
            if ($quantity >= $r->quantity) {
                $r->update(['sales_return_id' => $sales->id]);
                $quantity -= $r->quantity;
            }
        }
        if ($quantity <= 0) {
            return;
        }
        $data = ['invoice_id' => $item->invoice_id, 'sales_return_id' => $sales->id, 'customer_id' => $sales->customer_id, 'return_date' => $sales->return_date, 'reason' => $sales->reason ?: 'Sales return '.$sales->return_number, 'remarks' => $good ? null : 'Reported damaged on the sales return'];
        $warehouse = (int) ($item->warehouse_id ?: BranchStockService::defaultWarehouseId());
        $units = ProductSerial::whereIn('id', InvoiceStock::serialIds($item) ?: [0])->whereIn('status', ProductSerial::WITH_CUSTOMER)->lockForUpdate()->get();
        if ($units->isEmpty()) {
            $this->quarantine($product, null, $quantity, $warehouse, $data);

            return;
        }
        if ($units->count() !== $quantity) {
            $this->fail("{$product->product_name}: only some units come back. Receive them first under Warehouse, Returns, by scanning their serial numbers; then record this return.");
        }
        $units->each(fn ($s) => $this->quarantine($product, $s, 1, $warehouse, $data));
    }

    /** A website return reached the warehouse. */
    public function fromReturnOrder(ReturnOrder $ro): void
    {
        if (StockReturn::where('return_order_id', $ro->id)->exists()) {
            return;
        }
        $order = Order::with('orderItems.product')->where('order_number', $ro->order_number)->first();
        $items = $order ? $order->orderItems->when($ro->order_item_id, fn ($c) => $c->where('id', $ro->order_item_id))->when(! $ro->order_item_id && $ro->product_id, fn ($c) => $c->where('product_id', $ro->product_id))->where('item_status', '!=', 'cancelled') : collect();
        DB::transaction(function () use ($ro, $order, $items) {
            foreach ($items as $item) {
                if (! $item->product) {
                    continue;
                }
                $data = ['order_id' => $order->id, 'return_order_id' => $ro->id, 'customer_id' => $order->customer_id, 'reason' => mb_substr($ro->return_reason ?: 'Website return '.$ro->return_order_number, 0, 500), 'remarks' => $ro->return_description ? mb_substr($ro->return_description, 0, 1000) : null];
                $units = $item->pickedSerials()->whereIn('status', ['dispatched', ...ProductSerial::WITH_CUSTOMER]);
                $quantity = max(1, (int) $item->quantity);
                $warehouse = (int) ($units->first()?->warehouse_id ?: $item->product->warehouse_id ?: BranchStockService::defaultWarehouseId());
                $units->each(fn ($s) => $this->quarantine($item->product, $s, 1, $warehouse, $data));
                if (! $item->product->isSerialized() || $units->isEmpty()) {
                    $this->quarantine($item->product, null, $quantity, $warehouse, $data);
                }
            }
        });
    }

    /** $result: restocked, repair, warranty_claim or scrap. */
    public function inspect(StockReturn $return, string $result, string $notes, array $photos, ?int $rackId): StockReturn
    {
        return DB::transaction(function () use ($return, $result, $notes, $photos, $rackId) {
            $return = StockReturn::with(['product', 'serial'])->whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($return->status !== 'pending') {
                $this->fail("{$return->return_number} is already inspected.");
            }
            $damaged = null;
            // Closed first, so the units are not counted in quarantine twice.
            $return->update(['status' => $result, 'inspection_notes' => $notes, 'inspection_photos' => $photos ?: null, 'inspected_by' => auth('staff_web')->id(), 'inspected_at' => now(), 'warehouse_rack_id' => $result === 'restocked' ? $rackId : null]);
            if ($result === 'restocked') {
                Racks::check($rackId, $return->quantity, $return->warehouse_id, $return->product);
                BranchStockService::change($return->product_id, $return->warehouse_id, $return->quantity, 'sales_return', $return, "{$return->return_number}: inspected, good");
                if ($return->serial) {
                    $return->serial->update(['status' => 'active', 'warehouse_id' => $return->warehouse_id, 'warehouse_rack_id' => $rackId]);
                    app(\App\Services\WarrantyService::class)->endForReturnedUnit($return->serial, $return->return_number);
                }
                if ($rackId && ! $return->serial) {
                    Racks::store($return->product_id, $return->warehouse_id, $rackId);
                }
            } else {
                $service = app(DamagedStockService::class);
                $damaged = $service->record($return->product, $return->warehouse_id, $return->quantity, array_filter([$return->serial]), ['source' => 'return', 'source_ref' => $return->return_number, 'reason' => mb_substr($notes, 0, 255), 'photos' => array_merge($return->photos ?? [], $photos) ?: null])[0];
                $claim = $result === 'warranty_claim' ? $this->warrantyClaim($return, $notes) : null;
                $service->move($damaged, ['repair' => 'repair', 'warranty_claim' => 'warranty_claim', 'scrap' => 'scrap_requested'][$result], $notes, $claim?->claim_number);
                $damaged->refresh()->update(['warranty_claim_id' => $claim?->id]);
                $return->update(['damaged_stock_id' => $damaged->id]);
            }

            return $return;
        });
    }

    /** The claim on the customer's warranty, when the unit has one. */
    private function warrantyClaim(StockReturn $return, string $notes): ?WarrantyClaim
    {
        $warranty = $return->serial?->customerWarranty;
        if (! $warranty) {
            return null;
        }

        return $warranty->claims()->whereIn('status', ['received', 'in_repair'])->first() ?? WarrantyClaim::create(['warranty_id' => $warranty->id, 'old_serial_number' => $warranty->serial_number, 'received_date' => $return->return_date, 'issue_description' => $notes, 'within_warranty' => $warranty->end_date?->gte($return->return_date) ?? false, 'status' => 'received', 'created_by' => auth('staff_web')->id()]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['return' => $message]);
    }
}
