<?php

namespace App\Services\Warehouse;

use App\Models\InventoryUpdateLog;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockReceipt;
use App\Models\VendorPurchaseOrder;
use App\Models\WarehouseRack;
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
        $done = DB::table('stock_receipt_items as i')->join('stock_receipts as r', 'r.id', '=', 'i.stock_receipt_id')->where('r.status', 'submitted')
            ->where($isPo ? 'r.purchase_order_id' : 'r.vendor_purchase_order_id', $source->id)->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity) q')->pluck('q', 'product_id');

        return $source->items()->whereNotNull('product_id')->get()->groupBy('product_id')->map(function ($g, $pid) use ($done, $isPo) {
            $ordered = (int) floor((float) $g->sum('quantity'));
            $accepted = (int) ($done[$pid] ?? 0);

            return ['product_id' => (int) $pid, 'ordered' => $ordered, 'accepted' => $accepted, 'pending' => max(0, $ordered - $accepted), 'rate' => (float) ($isPo ? $g[0]->rate : $g[0]->unit_price)];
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
        if ($source->po_number && PurchaseOrder::where('po_number', $source->po_number)->exists()) {
            return "Bill {$source->invoice_number} belongs to purchase order {$source->po_number}. Receive the goods against that order, so they are not counted twice.";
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
            $ordered = $this->lines($source);
            $receipt = $draft ?? new StockReceipt(['receipt_number' => DocNumber::next('stock_receipts', 'receipt_number', 'GRN')]);
            $receipt->fill([
                'purchase_order_id' => $source instanceof PurchaseOrder ? $source->id : null, 'vendor_purchase_order_id' => $source instanceof VendorPurchaseOrder ? $source->id : null, 'vendor_id' => $source->vendor_id,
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
                    'product_id' => $product->id, 'ordered_quantity' => $order['ordered'] ?? null, 'received_quantity' => $received, 'quantity' => $accepted, 'damaged_quantity' => $damaged,
                    'unit_cost' => $order['rate'] ?? $l['unit_cost'] ?? $product->cost_price, 'warehouse_rack_id' => $l['warehouse_rack_id'] ?? null, 'serials' => Serials::parse($l['serials'] ?? null) ?: null,
                    'damaged_serials' => Serials::parse($l['damaged_serials'] ?? null) ?: null, 'auto_serials' => ! empty($l['auto_serials']), 'damage_reason' => $l['damage_reason'] ?? null,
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
            $this->putAway($item->warehouse_rack_id, $accepted, $receipt->warehouse_id, $product);

            $unit = ['vendor_id' => $receipt->vendor_id, 'stock_receipt_id' => $receipt->id, 'purchase_date' => $date, 'cost_price' => $item->unit_cost];
            if ($months = Product::warrantyTextToMonths($product->brand_warranty)) {
                $unit += ['warranty_start_date' => $date, 'warranty_end_date' => $receipt->received_at->copy()->addMonthsNoOverflow($months)->toDateString()];
            }
            $bad = [];
            if ($product->isSerialized()) {
                $codes = $item->auto_serials ? array_fill(0, $accepted, null) : ($item->serials ?? []);
                $badCodes = $item->damaged_serials ?? [];
                if (count($codes) !== $accepted) {
                    $this->fail("{$product->product_name}: enter {$accepted} serial number(s) for the accepted units (got ".count($codes).'), or tick "Generate serials".');
                }
                if (count($badCodes) > $damaged) {
                    $this->fail("{$product->product_name}: more damaged serial numbers than damaged units.");
                }
                $typed = array_filter([...$codes, ...$badCodes]);
                if (count($typed) !== count(array_unique($typed))) {
                    $this->fail("{$product->product_name}: the same serial number is entered twice.");
                }
                Serials::assertNew($typed);
                $good = array_map(fn ($c) => Serials::create($product, $c, $receipt->warehouse_id, $unit), $codes);
                $bad = array_map(fn ($c) => Serials::create($product, $c, $receipt->warehouse_id, $unit + ['status' => 'damaged']), $badCodes);
                $item->update(['serials' => array_map(fn ($s) => $s->final_serial, $good) ?: null]);
            }
            if ($accepted) {
                $old = (int) $product->stock_quantity;
                $product = BranchStockService::change($product->id, $receipt->warehouse_id, $accepted, 'grn', $receipt, "{$receipt->receipt_number} against {$receipt->reference()}");
                $product->update(array_filter(['warehouse_rack_id' => $item->warehouse_rack_id, 'vendor_id' => $product->vendor_id ?: $receipt->vendor_id, 'vendor_purchase_order_id' => $product->vendor_purchase_order_id ?: $receipt->vendor_purchase_order_id]));
                InventoryUpdateLog::create(['product_id' => $product->id, 'order_number' => $receipt->receipt_number, 'old_quantity' => $old, 'ordered_quantity' => $accepted, 'new_quantity' => $old + $accepted, 'update_type' => 'purchase_receipt', 'notes' => "Received against {$receipt->reference()} into {$receipt->warehouse?->name}"]);
            }
            if ($damaged) {
                app(DamagedStockService::class)->record($product, $receipt->warehouse_id, $damaged, $bad, ['source' => 'grn', 'source_ref' => $receipt->receipt_number, 'vendor_id' => $receipt->vendor_id, 'damage_date' => $date, 'reason' => $item->damage_reason ?: 'Damaged or rejected on delivery']);
            }
        }
        $receipt->update(['status' => 'submitted']);
        if ($source instanceof PurchaseOrder) {
            $source->update(['status' => $this->lines($source)->sum('pending') > 0 ? 'partial' : 'received']);
        }
    }

    private function putAway(?int $rackId, int $quantity, int $warehouseId, Product $product): void
    {
        if (! $rackId || ! $quantity) {
            return;
        }
        $rack = WarehouseRack::whereKey($rackId)->lockForUpdate()->firstOrFail();
        if ($rack->warehouse_id && (int) $rack->warehouse_id !== $warehouseId) {
            $this->fail("Rack {$rack->label()} is not in the warehouse receiving the stock.");
        }
        if ((int) $rack->quantity > 0 && $rack->freeSpace() < $quantity) {
            $this->fail("Rack {$rack->label()} has space for {$rack->freeSpace()} more unit(s); {$quantity} accepted for {$product->product_name}.");
        }
        $rack->increment('filled_quantity', $quantity);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
