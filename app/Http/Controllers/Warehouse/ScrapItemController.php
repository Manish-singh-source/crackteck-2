<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\ScrapItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ScrapItemController extends Controller
{
    //

    public function index()
    {
        $scrapItems = ScrapItem::with(['product.brand', 'product.parentCategorie', 'productSerial', 'warrantyClaim.warranty'])
            ->orderBy('created_at', 'desc')
            ->get();

        // quantity_scrapped is a string column; each row is normally 1 unit
        $units = fn ($items) => $items->sum(fn ($i) => max(1, (int) $i->quantity_scrapped));
        $fromWarranty = $scrapItems->whereNotNull('warranty_claim_id');
        $totals = [
            'all' => $units($scrapItems),
            'warranty' => $units($fromWarranty),
            'stock' => $units($scrapItems->whereNull('warranty_claim_id')),
            'this_month' => $units($scrapItems->filter(fn ($i) => $i->scrapped_at && \Illuminate\Support\Carbon::parse($i->scrapped_at)->isCurrentMonth())),
        ];

        return view('/warehouse/scrap-items/index', compact('scrapItems', 'totals'));
    }

    public function addToScrap(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'serial_ids' => 'required|string',
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $serialIds = array_map('trim', explode(',', $request->serial_ids));
            $scrappedCount = 0;
            $errors = [];

            foreach ($serialIds as $serialId) {
                if (empty($serialId)) {
                    continue;
                }

                // Find the product serial
                $productSerial = ProductSerial::with('product')
                    ->where('auto_generated_serial', $serialId)
                    ->orWhere('manual_serial', $serialId)
                    ->lockForUpdate()
                    ->first();

                if (! $productSerial) {
                    $errors[] = "Serial ID '{$serialId}' not found or already inactive";

                    continue;
                }

                if ($productSerial->status === 'scrap') {
                    $errors[] = "Serial ID '{$serialId}' is already scrapped";

                    continue;
                }

                // A sold unit already left stock when it was sold.
                $wasInStock = $productSerial->status === 'active';
                $product = $productSerial;
                if (! $product) {
                    $errors[] = "Product not found for serial ID '{$serialId}'";

                    continue;
                }

                // Create scrap item record

                ScrapItem::create([
                    'product_id' => $product->product_id,
                    'product_serial_id' => $product->id,
                    'serial_number' => $productSerial->manual_serial ?: $productSerial->auto_generated_serial,
                    'product_name' => $product->product?->product_name,
                    'product_sku' => $product->product?->sku,
                    'quantity_scrapped' => 1,
                    'reason_for_scrap' => $request->reason,
                    'scrap_notes' => $request->notes ?? null,
                    'photos' => $request->photos ?? [],
                    'scrapped_by' => auth('staff_web')->id(),
                    'scrapped_at' => now(),
                ]);

                // Update product serial status
                $productSerial->update(['status' => 'scrap']);

                // Decrease product quantity
                // update() so stock_status follows and the low-stock alert fires
                if ($wasInStock && $product->product && $product->product->stock_quantity > 0) {
                    $left = (int) $product->product->stock_quantity - 1;
                    $product->product->update(['stock_quantity' => $left, 'stock_status' => \App\Models\Product::stockStatusFor($left)]);
                }

                $scrappedCount++;
            }

            DB::commit();

            if ($scrappedCount > 0) {
                $message = $scrappedCount.' item(s) scrapped successfully';
                if (! empty($errors)) {
                    $message .= '. Some items had errors: '.implode(', ', $errors);
                }

                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'scrapped_count' => $scrappedCount,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'No items were scrapped. Errors: '.implode(', ', $errors),
                ], 400);
            }
        } catch (\Exception $e) {
            DB::rollback();

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while scrapping items: '.$e->getMessage(),
            ], 500);
        }
    }

    public function removeFromScrap($id)
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:scrap_items,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'Validation failed');
        }
        try {
            DB::beginTransaction();

            $scrapItem = ScrapItem::find($id);

            // A unit scrapped from a warranty claim was already replaced for the customer;
            // putting it back into stock would count it twice.
            if ($scrapItem && $scrapItem->warranty_claim_id) {
                DB::rollback();

                return redirect()->back()->with('error', 'This unit was scrapped from a warranty claim and replaced. It cannot be restored to stock.');
            }

            if ($scrapItem) {
                // Update product serial status
                $scrapItem->productSerial?->update(['status' => 'active']);

                // Increase product quantity
                if ($scrapItem->product) {
                    $quantity = (int) $scrapItem->product->stock_quantity + 1;
                    $scrapItem->product->update(['stock_quantity' => $quantity, 'stock_status' => \App\Models\Product::stockStatusFor($quantity)]);
                }

                // Delete the scrap item record
                $scrapItem->delete();
            }

            DB::commit();

            return redirect()->back()->with('success', 'Item removed from scrap successfully');
        } catch (\Exception $e) {
            DB::rollback();

            return redirect()->back()->with('error', 'An error occurred while removing item from scrap: '.$e->getMessage());
        }
    }
}
