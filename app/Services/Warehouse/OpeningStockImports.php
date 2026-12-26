<?php

namespace App\Services\Warehouse;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Finds products added by an opening stock import and removes an import made by mistake.
 *
 * The first stock movement of an imported product says where it came from, so imports made
 * before this class existed are found too.
 */
class OpeningStockImports
{
    private const NOTE = 'Opening stock import ';

    /** Note on movements of imports made before they had their own reference. */
    private const OLD_NOTE = 'Stock change from opening-stock.store';

    /** Old imports have no reference: rows by the same person this close together are one import. */
    private const OLD_GAP_SECONDS = 120;

    /** Records which show that a product was used after the import: table => [column, reason]. */
    private const USED_IN = [
        'ecommerce_products' => ['product_id', 'listed in the online shop'],
        'order_items' => ['product_id', 'used in an order'],
        'invoice_items' => ['product_id', 'used in an invoice'],
        'sales_return_items' => ['product_id', 'used in a sales return'],
        'return_orders' => ['product_id', 'used in a return'],
        'replacement_requests' => ['original_product_id', 'used in a replacement'],
        'purchase_order_items' => ['product_id', 'used in a purchase order'],
        'purchase_requests' => ['product_id', 'used in a purchase request'],
        'vendor_bill_items' => ['product_id', 'used in a vendor bill'],
        'stock_receipt_items' => ['product_id', 'used in a GRN'],
        'stock_transfer_items' => ['product_id', 'used in a stock transfer'],
        'stock_adjustments' => ['product_id', 'used in a stock adjustment'],
        'engineer_stocks' => ['product_id', 'issued to an engineer'],
        'stock_in_hand_products' => ['product_id', 'issued to an engineer'],
        'engineer_handovers' => ['product_id', 'issued to an engineer'],
        'stock_delivery_items' => ['product_id', 'used in a delivery'],
        'stock_returns' => ['product_id', 'used in a return'],
        'damaged_stocks' => ['product_id', 'recorded as damaged'],
        'scrap_items' => ['product_id', 'recorded as scrap'],
        'warranties' => ['product_id', 'used in a warranty'],
        'inventory_update_logs' => ['product_id', 'has other stock changes'],
        'service_request_product_request_parts' => ['part_id', 'used in a spare part request'],
    ];

    /** Note for the movements of a new import. */
    public static function newNote(string $fileName): string
    {
        return self::NOTE.now()->format('Ymd-His').'-'.Str::upper(Str::random(4)).' | '.Str::limit($fileName, 150);
    }

    /**
     * Imports whose products still exist, latest first.
     *
     * @return Collection<int, array{file: ?string, imported_at: mixed, staff: ?string, items: Collection}>
     */
    public static function list(): Collection
    {
        $rows = self::movements()->leftJoin('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('staff', 'staff.id', '=', 'stock_movements.created_by')
            ->get(['stock_movements.*', 'products.product_name', 'products.sku', 'staff.first_name', 'staff.last_name']);
        $blocked = self::blocked($rows);

        $imports = [];
        $previous = null;
        foreach ($rows as $row) {
            $same = $previous && $previous->notes === $row->notes && ($row->notes !== self::OLD_NOTE
                || ($previous->created_by === $row->created_by && abs($previous->created_at->diffInSeconds($row->created_at)) <= self::OLD_GAP_SECONDS));
            if (! $same) {
                $imports[] = [
                    'file' => $row->notes === self::OLD_NOTE ? null : Str::after($row->notes, ' | '),
                    'imported_at' => $row->created_at,
                    'staff' => trim($row->first_name.' '.$row->last_name) ?: null,
                    'items' => collect(),
                ];
            }
            $imports[array_key_last($imports)]['items']->push((object) [
                'product_id' => $row->product_id, 'name' => $row->product_name, 'sku' => $row->sku,
                'quantity' => $row->quantity, 'blocked' => $blocked[$row->product_id] ?? null,
            ]);
            $previous = $row;
        }

        return collect($imports)->reverse()->values();
    }

    /**
     * Delete imported products with their stock, serial numbers and barcodes. All of them or none.
     *
     * @param  array<int, int>  $productIds
     */
    public static function delete(array $productIds): int
    {
        $productIds = array_values(array_unique($productIds));

        [$count, $files] = DB::transaction(function () use ($productIds) {
            $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');
            $rows = self::movements()->whereIn('stock_movements.product_id', $productIds)->get('stock_movements.*');
            if ($products->count() !== count($productIds) || $rows->pluck('product_id')->unique()->count() !== count($productIds)) {
                throw ValidationException::withMessages(['product_ids' => 'Some selected products were already deleted or did not come from an opening stock import. Nothing was deleted.']);
            }
            if ($blocked = self::blocked($rows)) {
                $list = collect($blocked)->take(5)->map(fn ($reason, $id) => "{$products[$id]->sku} ({$reason})")->implode(', ');
                throw ValidationException::withMessages(['product_ids' => "Nothing was deleted. These products cannot be deleted: {$list}"]);
            }

            $files = ProductSerial::whereIn('product_id', $productIds)->whereNotNull('barcode_url')->pluck('barcode_url');
            foreach ($products as $product) {
                $files->push($product->main_product_image, $product->datasheet_manual, ...(is_array($product->additional_product_images) ? $product->additional_product_images : []));
            }
            // Serial numbers, warehouse stock and stock movements go with the product (foreign keys).
            Product::whereIn('id', $productIds)->delete();
            Log::info('Opening stock import deleted', [
                'staff_id' => Auth::guard('staff_web')->id(),
                'products' => $rows->map(fn ($r) => ['id' => $r->product_id, 'sku' => $products[$r->product_id]->sku, 'quantity' => $r->quantity])->all(),
            ]);

            return [$products->count(), $files];
        });

        foreach ($files->filter()->unique() as $file) {
            if (is_file(public_path($file))) {
                @unlink(public_path($file));
            }
        }

        return $count;
    }

    private static function movements()
    {
        return StockMovement::query()->where('stock_movements.stock_before', 0)
            ->where(fn ($q) => $q->where('stock_movements.notes', self::OLD_NOTE)->orWhere('stock_movements.notes', 'like', self::NOTE.'%'))
            ->orderBy('stock_movements.id');
    }

    /** Why a product can no longer be removed: product id => reason. */
    private static function blocked(Collection $rows): array
    {
        $blocked = [];
        foreach ($rows->chunk(1000) as $chunk) {
            $quantities = $chunk->pluck('quantity', 'product_id');
            $ids = $quantities->keys()->all();

            foreach (self::USED_IN as $table => [$column, $reason]) {
                foreach (DB::table($table)->whereIn($column, $ids)->distinct()->pluck($column) as $id) {
                    $blocked[$id] ??= $reason;
                }
            }
            $estimated = DB::table('repair_estimates')->pluck('items')
                ->flatMap(fn ($items) => array_column(json_decode($items, true) ?: [], 'product_id'))->filter()->flip();
            $moves = DB::table('stock_movements')->whereIn('product_id', $ids)->groupBy('product_id')->selectRaw('product_id, COUNT(*) n')->pluck('n', 'product_id');
            $stock = DB::table('products')->whereIn('id', $ids)->pluck('stock_quantity', 'id');
            $units = DB::table('product_serials')->whereIn('product_id', $ids)->groupBy('product_id')
                ->selectRaw("product_id, COUNT(*) n, SUM(CASE WHEN status IN ('active', 'inactive') THEN 0 ELSE 1 END) used")->get()->keyBy('product_id');

            foreach ($quantities as $id => $quantity) {
                if (isset($estimated[$id])) {
                    $blocked[$id] ??= 'used in a repair estimate';
                }
                if (($moves[$id] ?? 0) > 1 || (int) ($stock[$id] ?? 0) !== (int) $quantity
                    || (int) ($units[$id]->n ?? 0) !== (int) $quantity || (int) ($units[$id]->used ?? 0) > 0) {
                    $blocked[$id] ??= 'stock changed after the import';
                }
            }
        }

        return $blocked;
    }
}
