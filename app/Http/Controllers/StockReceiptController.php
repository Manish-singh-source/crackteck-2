<?php

namespace App\Http\Controllers;

use App\Models\InventoryUpdateLog;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockReceipt;
use App\Models\VendorPurchaseOrder;
use App\Models\WarehouseRack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase stock entry (goods receipt) against a vendor purchase bill:
 * stock goes up, serials are generated for serial-tracked products,
 * and the units are put away into a rack.
 */
class StockReceiptController extends Controller
{
    public function store(Request $request, $billId)
    {
        $bill = VendorPurchaseOrder::findOrFail($billId);
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:10000',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.warehouse_rack_id' => 'nullable|exists:warehouse_racks,id',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'notes' => 'nullable|string|max:1000',
        ], ['items.required' => 'Add at least one product line.']);

        try {
            $warehouseId = isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : \App\Services\BranchStockService::defaultWarehouseId();
            // Stock and new serials are booked into the receiving warehouse (branch-wise stock).
            $receipt = \App\Services\BranchStockService::using($warehouseId, fn () => DB::transaction(function () use ($bill, $data, $warehouseId) {
                $receipt = StockReceipt::create([
                    'receipt_number' => StockReceipt::nextNumber(),
                    'vendor_purchase_order_id' => $bill->id,
                    'received_at' => now(),
                    'received_by' => auth('staff_web')->id(),
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $line) {
                    $product = Product::whereKey($line['product_id'])->lockForUpdate()->first();
                    $qty = (int) $line['quantity'];
                    $cost = isset($line['unit_cost']) && $line['unit_cost'] !== '' ? (float) $line['unit_cost'] : (float) $product->cost_price;

                    $rack = null;
                    if (! empty($line['warehouse_rack_id'])) {
                        $rack = WarehouseRack::whereKey($line['warehouse_rack_id'])->lockForUpdate()->first();
                        if ($rack->warehouse_id && $warehouseId && (int) $rack->warehouse_id !== $warehouseId) {
                            throw ValidationException::withMessages(['items' => "Rack {$rack->label()} is not in the warehouse receiving the stock."]);
                        }
                        if ((int) $rack->quantity > 0 && $rack->freeSpace() < $qty) {
                            throw ValidationException::withMessages(['items' => "Rack {$rack->label()} has space for {$rack->freeSpace()} more unit(s); {$qty} received for {$product->product_name}."]);
                        }
                        $rack->increment('filled_quantity', $qty);
                    }

                    // Serial-tracked products get one serial per unit received.
                    $serials = [];
                    if (ProductSerial::where('product_id', $product->id)->exists()) {
                        for ($i = 0; $i < $qty; $i++) {
                            $auto = ProductSerial::generateAutoSerial($product->sku);
                            ProductSerial::create([
                                'product_id' => $product->id,
                                'auto_generated_serial' => $auto,
                                'cost_price' => $cost,
                                'selling_price' => $product->selling_price,
                                'discount_price' => $product->discount_price,
                                'tax' => $product->tax,
                                'final_price' => $product->final_price,
                                'barcode_url' => ProductSerial::generateBarcode($auto),
                                'main_product_image' => $product->main_product_image,
                                'status' => 'active',
                            ]);
                            $serials[] = $auto;
                        }
                    }

                    $old = (int) $product->stock_quantity;
                    $new = $old + $qty;
                    $product->update(array_filter([
                        'stock_quantity' => $new,
                        'stock_status' => Product::stockStatusFor($new),
                        'warehouse_rack_id' => $rack?->id ?? $product->warehouse_rack_id,
                        'vendor_purchase_order_id' => $product->vendor_purchase_order_id ?: $bill->id,
                    ], fn ($v) => $v !== null));

                    $receipt->items()->create([
                        'product_id' => $product->id,
                        'quantity' => $qty,
                        'unit_cost' => $cost,
                        'warehouse_rack_id' => $rack?->id,
                        'serials' => $serials ?: null,
                    ]);

                    InventoryUpdateLog::create([
                        'product_id' => $product->id,
                        'order_number' => $receipt->receipt_number,
                        'old_quantity' => $old,
                        'ordered_quantity' => $qty,
                        'new_quantity' => $new,
                        'update_type' => 'purchase_receipt',
                        'notes' => "Received against bill {$bill->invoice_number} into ".(\App\Models\Warehouse::whereKey($warehouseId)->value('name') ?? 'warehouse').($rack ? ', '.$rack->label() : ''),
                    ]);
                }

                return $receipt;
            }), 'GRN against vendor bill '.$bill->invoice_number);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('vendor.view', $bill->id)
            ->with('success', "Stock received ({$receipt->receipt_number}): ".$receipt->items()->sum('quantity').' unit(s) added.');
    }
}
