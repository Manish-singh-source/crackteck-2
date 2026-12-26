<?php

namespace App\Services\Warehouse;

use App\Models\AccountRecord;
use App\Models\InventoryUpdateLog;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockReceipt;
use App\Models\VendorPurchaseOrder;
use App\Services\BranchStockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goods receipt against a purchase order or a vendor bill (direct purchase). A draft changes nothing;
 * submitting adds the accepted units to the warehouse and puts the damaged ones in damaged stock.
 */
class GrnService
{
    /** What was ordered and what is still to come. @return Collection<int,array{product_id:int,ordered:int,accepted:int,pending:int,rate:float}> keyed by product */
    public function lines(PurchaseOrder|VendorPurchaseOrder $source): Collection
    {
        $isPo = $source instanceof PurchaseOrder;
        // An invoice of a purchase order can only bring what is still open on that order.
        $order = ! $isPo && $source->purchase_order_id && $source->order ? $this->lines($source->order) : null;
        $done = DB::table('stock_receipt_items as i')->join('stock_receipts as r', 'r.id', '=', 'i.stock_receipt_id')->where('r.status', 'submitted')
            ->where($isPo ? 'r.purchase_order_id' : 'r.vendor_purchase_order_id', $source->id)->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity) q')->pluck('q', 'product_id');

        return $source->items()->whereNotNull('product_id')->get()->groupBy('product_id')->map(function ($g, $pid) use ($done, $isPo, $order) {
            $ordered = (int) floor((float) $g->sum('quantity'));
            $accepted = (int) ($done[$pid] ?? 0);
            $pending = max(0, $ordered - $accepted);
            if ($order?->has($pid)) {
                $pending = min($pending, $order[$pid]['pending']);
            }

            return ['product_id' => (int) $pid, 'ordered' => $ordered, 'accepted' => $accepted, 'pending' => $pending, 'rate' => (float) ($isPo ? $g[0]->rate : $g[0]->unit_price)];
        });
    }

    /** Null when goods can be received, else why not. */
    public function blocker(PurchaseOrder|VendorPurchaseOrder $source): ?string
    {
        if ($source instanceof PurchaseOrder) {
            return in_array($source->status, ['submitted', 'partial'], true) ? null : "{$source->po_number} is ".strtolower(PurchaseOrder::STATUSES[$source->status][0]).'; goods cannot be received against it.';
        }
        if (in_array($source->po_status, ['rejected', 'cancelled'], true)) {
            return "Bill {$source->invoice_number} is {$source->po_status}; goods cannot be received against it.";
        }
        if ($source->po_status === 'pending' && AccountRecord::for('bill', $source->id)->state === 'draft') {
            return "Bill {$source->invoice_number} is still a draft. Submit it first.";
        }
        if ($source->purchase_order_id && $source->order && ! in_array($source->order->status, ['submitted', 'partial', 'received'], true)) {
            return "Bill {$source->invoice_number} belongs to {$source->order->po_number}, which is ".strtolower(PurchaseOrder::STATUSES[$source->order->status][0]).'.';
        }
        $lines = $this->lines($source);

        return $lines->isNotEmpty() && $lines->sum('pending') === 0 ? "Everything on bill {$source->invoice_number} is already received." : null;
    }

    public function save(PurchaseOrder|VendorPurchaseOrder $source, array $d, ?StockReceipt $draft, bool $submit): StockReceipt
    {
        return DB::transaction(function () use ($source, $d, $draft, $submit) {
            $source = $source::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if ($why = $this->blocker($source)) {
                $this->fail($why);
            }
            if ($draft && StockReceipt::whereKey($draft->id)->lockForUpdate()->value('status') !== 'draft') {
                $this->fail('This GRN is already submitted and cannot be changed.');
            }
            if ($source instanceof VendorPurchaseOrder && $source->purchase_order_id) {
                PurchaseOrder::whereKey($source->purchase_order_id)->lockForUpdate()->first();
            }
            $ordered = $this->lines($source);
            $receipt = $draft ?? new StockReceipt(['receipt_number' => DocNumber::next('stock_receipts', 'receipt_number', 'GRN')]);
            $receipt->fill([
                'purchase_order_id' => $source instanceof PurchaseOrder ? $source->id : $source->purchase_order_id, 'challan_number' => $d['challan_number'] ?? null, 'vendor_purchase_order_id' => $source instanceof VendorPurchaseOrder ? $source->id : null, 'vendor_id' => $source->vendor_id,
                'warehouse_id' => $d['warehouse_id'], 'status' => 'draft', 'received_at' => $d['received_date'], 'received_by' => auth('staff_web')->id(), 'notes' => $d['notes'] ?? null,
            ] + (! empty($d['attachment']) ? ['attachment' => $d['attachment']] : []))->save();
            $receipt->items()->delete();

            $lines = collect($d['items'])->filter(fn ($l) => (int) ($l['received_quantity'] ?? 0) > 0);
            if ($lines->isEmpty()) {
                $this->fail('Enter the received quantity of at least one product.');
            }
            if ($lines->pluck('product_id')->duplicates()->isNotEmpty()) {
                $this->fail('Enter each product once.');
            }
            foreach ($lines as $l) {
                $product = Product::findOrFail($l['product_id']);
                [$received, $accepted, $damaged] = [(int) $l['received_quantity'], (int) ($l['quantity'] ?? 0), (int) ($l['damaged_quantity'] ?? 0)];
                if ($accepted + $damaged !== $received) {
                    $this->fail("{$product->product_name}: accepted ({$accepted}) and damaged ({$damaged}) must add up to the received quantity ({$received}).");
                }
                $order = $ordered->get($product->id);
                if ($ordered->isNotEmpty() && ! $order) {
                    $this->fail("{$product->product_name} is not on this purchase.");
                }
                if ($order && $received > $order['pending']) {
                    $this->fail("{$product->product_name}: only {$order['pending']} still to be received, {$received} entered.");
                }
                $receipt->items()->create([
                    'product_id' => $product->id, 'ordered_quantity' => $order['ordered'] ?? null, 'received_quantity' => $received, 'quantity' => $accepted, 'damaged_quantity' => $damaged, 'short_quantity' => $order ? $order['pending'] - $received : 0,
                    'unit_cost' => $order['rate'] ?? $l['unit_cost'] ?? $product->cost_price, 'warehouse_rack_id' => $l['warehouse_rack_id'] ?? null, 'serials' => self::codes($l['serials'] ?? null) ?: null,
                    'damaged_serials' => self::codes($l['damaged_serials'] ?? null) ?: null, 'auto_serials' => ! empty($l['auto_serials']), 'damage_reason' => $l['damage_reason'] ?? null,
                ]);
            }
            if ($submit) {
                $this->post($receipt->fresh(), $source);
            }

            return $receipt;
        });
    }

    private function post(StockReceipt $receipt, PurchaseOrder|VendorPurchaseOrder $source): void
    {
        $date = $receipt->received_at->toDateString();
        foreach ($receipt->items()->with('product')->get() as $item) {
            $product = $item->product;
            $accepted = (int) $item->quantity;
            $damaged = (int) $item->damaged_quantity;
            Racks::check($item->warehouse_rack_id, $accepted, $receipt->warehouse_id, $product);

            $unit = ['vendor_id' => $receipt->vendor_id, 'stock_receipt_id' => $receipt->id, 'purchase_date' => $date, 'cost_price' => $item->unit_cost];
            if ($months = Product::warrantyTextToMonths($product->brand_warranty)) {
                $unit += ['warranty_start_date' => $date, 'warranty_end_date' => $receipt->received_at->copy()->addMonthsNoOverflow($months)->toDateString()];
            }
            $bad = [];
            if ($product->isSerialized()) {
                $codes = $item->serials ?? [];
                if ($product->manufacturer_serial_required && count($codes) < $accepted) {
                    $this->fail("{$product->product_name}: the manufacturer serial number of every accepted unit is required (".count($codes)." of {$accepted} entered).");
                }
                if ($item->auto_serials && count($codes) < $accepted) {
                    $codes = array_pad($codes, $accepted, null); // units without a manufacturer serial number
                }
                $badCodes = $item->damaged_serials ?? [];
                if (count($codes) !== $accepted) {
                    $this->fail("{$product->product_name}: enter the manufacturer serial number of all {$accepted} accepted units (got ".count($codes).'), or tick that the other units have none.');
                }
                if (count($badCodes) > $damaged) {
                    $this->fail("{$product->product_name}: more damaged serial numbers than damaged units.");
                }
                $typed = array_filter([...$codes, ...$badCodes]);
                if (count($typed) !== count(array_unique($typed))) {
                    $this->fail("{$product->product_name}: the same serial number is entered twice.");
                }
                Serials::assertNew($typed);
                $good = array_map(fn ($c) => Serials::create($product, $c, $receipt->warehouse_id, $unit + ['warehouse_rack_id' => $item->warehouse_rack_id]), $codes);
                $bad = array_map(fn ($c) => Serials::create($product, $c, $receipt->warehouse_id, $unit + ['status' => 'damaged']), $badCodes);
            }
            if ($accepted) {
                $old = (int) $product->stock_quantity;
                $product = BranchStockService::change($product->id, $receipt->warehouse_id, $accepted, 'grn', $receipt, "{$receipt->receipt_number} against {$receipt->reference()}");
                if ($item->warehouse_rack_id && ! $product->isSerialized()) {
                    Racks::store($product->id, $receipt->warehouse_id, $item->warehouse_rack_id);
                }
                $product->update(array_filter(['vendor_id' => $product->vendor_id ?: $receipt->vendor_id, 'vendor_purchase_order_id' => $product->vendor_purchase_order_id ?: $receipt->vendor_purchase_order_id]));
                InventoryUpdateLog::create(['product_id' => $product->id, 'order_number' => $receipt->receipt_number, 'old_quantity' => $old, 'ordered_quantity' => $accepted, 'new_quantity' => $old + $accepted, 'update_type' => 'purchase_receipt', 'notes' => "Received against {$receipt->reference()} into {$receipt->warehouse?->name}"]);
            }
            if ($damaged) {
                app(DamagedStockService::class)->record($product, $receipt->warehouse_id, $damaged, $bad, ['source' => 'grn', 'source_ref' => $receipt->receipt_number, 'vendor_id' => $receipt->vendor_id, 'damage_date' => $date, 'reason' => $item->damage_reason ?: 'Damaged or rejected on delivery']);
            }
        }
        $receipt->update(['status' => 'submitted']);
        if ($order = $source instanceof PurchaseOrder ? $source : $source->order) {
            $order->update(['status' => $this->lines($order)->sum('pending') > 0 ? 'partial' : 'received']);
        }
    }

    /** One box per unit (array) or a pasted list. @return string[] */
    private static function codes(array|string|null $serials): array
    {
        return Serials::parse(is_array($serials) ? implode("\n", array_filter($serials, 'is_string')) : $serials);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
