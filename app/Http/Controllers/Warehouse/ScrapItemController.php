<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\DamagedStock;
use App\Models\ProductSerial;
use App\Models\ScrapItem;
use App\Services\BranchStockService;
use App\Services\Warehouse\DamagedStockService;
use App\Services\Warehouse\Serials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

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

    /** Units leave available stock at once and are scrapped after approval (Damaged Stock). */
    public function addToScrap(Request $request, DamagedStockService $damaged)
    {
        $validator = Validator::make($request->all(), ['serial_ids' => 'required|string', 'reason' => 'required|string|max:255']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }
        $sent = 0;
        $errors = [];
        foreach (Serials::parse($request->serial_ids) as $code) {
            try {
                DB::transaction(function () use ($code, $request, $damaged) {
                    $serial = ProductSerial::with('product')->code($code)->lockForUpdate()->first();
                    if (! $serial?->product) {
                        Serials::fail("Serial number '{$code}' was not found.");
                    }
                    if (! in_array($serial->status, ['active', 'sold', 'inactive'], true)) {
                        Serials::fail("Serial number '{$code}' is ".mb_strtolower(ProductSerial::STATUSES[$serial->status][0] ?? $serial->status).'.');
                    }
                    $data = ['reason' => $request->reason, 'remarks' => is_string($request->notes) ? $request->notes : null];
                    $warehouse = (int) ($serial->warehouse_id ?: BranchStockService::defaultWarehouseId());
                    // A sold unit already left stock when it was sold.
                    $records = $serial->status === 'active' ? $damaged->report($serial->product, $warehouse, 1, [$code], $data) : $damaged->record($serial->product, $warehouse, 1, [$serial], $data + ['source' => 'warehouse']);
                    $damaged->move($records[0], 'scrap_requested', $request->reason);
                });
                $sent++;
            } catch (ValidationException $e) {
                $errors[] = $e->validator->errors()->first();
            }
        }
        $problems = $errors ? ' '.implode(' ', $errors) : '';

        return $sent ? response()->json(['success' => true, 'message' => "{$sent} item(s) sent for scrap approval.{$problems}", 'scrapped_count' => $sent])
            : response()->json(['success' => false, 'message' => 'Nothing was sent for scrap.'.$problems], 400);
    }

    /** Put scrapped units back into the stock of the warehouse they came from. */
    public function removeFromScrap(Request $request, $id)
    {
        $reply = fn (bool $ok, string $message) => $request->expectsJson() ? response()->json(['success' => $ok, 'message' => $message], $ok ? 200 : 422) : back()->with($ok ? 'success' : 'error', $message);

        return DB::transaction(function () use ($id, $reply) {
            $item = ScrapItem::with(['productSerial', 'product'])->lockForUpdate()->find($id);
            if (! $item) {
                return $reply(false, 'This item is no longer in scrap.');
            }
            // The customer already got a replacement; putting the old unit back would count it twice.
            if ($item->warranty_claim_id) {
                return $reply(false, 'This unit was scrapped from a warranty claim and replaced. It cannot be restored to stock.');
            }
            $damaged = $item->damaged_stock_id ? DamagedStock::find($item->damaged_stock_id) : null;
            $warehouse = (int) ($damaged?->warehouse_id ?? $item->productSerial?->warehouse_id ?? $item->product?->warehouse_id ?? BranchStockService::defaultWarehouseId());
            $item->productSerial?->update(['status' => 'active', 'warehouse_id' => $warehouse]);
            if ($item->product) {
                BranchStockService::change($item->product_id, $warehouse, max(1, (int) $item->quantity_scrapped), 'damage_restored', $damaged ?? $item, 'Restored from scrap');
            }
            if ($damaged) {
                $damaged->update(['status' => 'restored']);
                $damaged->logs()->create(['status' => 'restored', 'note' => 'Restored from scrap', 'staff_id' => auth('staff_web')->id()]);
            }
            $item->delete();

            return $reply(true, 'Item restored to stock.');
        });
    }
}
