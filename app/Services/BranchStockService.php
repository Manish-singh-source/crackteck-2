<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Warehouse\StockFigures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock per warehouse (and so per branch).
 *
 * products.stock_quantity stays the company-wide total that every existing screen reads. Each
 * change to it is mirrored here by Product model hooks, so sales, repairs, scrap, GRN and manual
 * edits keep the per-warehouse figures right without each of them knowing about warehouses.
 *
 * Which warehouse a change hits:
 *   1. the warehouse set with using() (e.g. the warehouse the issued serials sit in), else
 *   2. for stock in: the product's home warehouse; for stock out: the home warehouse while it has
 *      enough, then the warehouses holding the most stock. Units reserved in a warehouse are taken last.
 */
class BranchStockService
{
    private static ?int $context = null;

    private static ?string $note = null;

    /** Movement type and source document of the change being booked, set by change(). */
    private static array $meta = [];

    /** Run $callback with stock changes booked against $warehouseId. */
    public static function using(?int $warehouseId, callable $callback, ?string $note = null)
    {
        [$prevWh, $prevNote] = [self::$context, self::$note];
        self::$context = $warehouseId;
        self::$note = $note;
        try {
            return $callback();
        } finally {
            self::$context = $prevWh;
            self::$note = $prevNote;
        }
    }

    /** True while a transfer moves stock itself (the product total does not change). */
    private static bool $silent = false;

    /** Change the product total without touching any warehouse row (the units already left it, e.g. lost in transit). */
    public static function silently(callable $callback)
    {
        $previous = self::$silent;
        self::$silent = true;
        try {
            return $callback();
        } finally {
            self::$silent = $previous;
        }
    }

    /**
     * Book a stock change of one product in one warehouse: product total, warehouse stock and history together.
     * The product row is locked, so call it inside a transaction.
     */
    public static function change(int $productId, int $warehouseId, int $delta, string $type, ?Model $ref, string $note): Product
    {
        $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
        if ($delta === 0) {
            return $product;
        }
        if ($delta < 0 && ($have = self::quantity($productId, $warehouseId)) < -$delta) {
            throw ValidationException::withMessages(['quantity' => "{$product->product_name}: only {$have} in ".(Warehouse::whereKey($warehouseId)->value('name') ?? 'the warehouse').', '.(-$delta).' needed.']);
        }
        self::$meta = ['type' => $type, 'ref_type' => $ref ? $ref::class : null, 'ref_id' => $ref?->getKey()];
        try {
            self::using($warehouseId, fn () => $product->update(['stock_quantity' => (int) $product->stock_quantity + $delta]), $note);
        } finally {
            self::$meta = [];
        }

        return $product;
    }

    /** Stock changes made by $callback belong to this document (e.g. an order being placed). */
    public static function forDocument(Model $ref, string $type, callable $callback)
    {
        $previous = self::$meta;
        self::$meta = ['type' => $type, 'ref_type' => $ref::class, 'ref_id' => $ref->getKey()];
        try {
            return $callback();
        } finally {
            self::$meta = $previous;
        }
    }

    /** Units already deducted in warehouse $to really left warehouse $from. The company total does not change. */
    public static function rebook(int $productId, int $from, int $to, int $units, Model $ref, string $note): void
    {
        $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
        if (($have = self::quantity($productId, $from)) < $units) {
            throw new \RuntimeException("{$product->product_name}: only {$have} in stock in ".(Warehouse::whereKey($from)->value('name') ?? 'the warehouse').'.');
        }
        self::adjust($productId, $from, -$units, 'order_branch', $ref::class, $ref->getKey(), $note);
        self::adjust($productId, $to, $units, 'order_branch', $ref::class, $ref->getKey(), $note);
    }

    /** History line for units that changed state without changing the warehouse quantity. */
    public static function note(int $productId, ?int $warehouseId, int $quantity, string $type, ?Model $ref, string $note): void
    {
        $now = $warehouseId ? self::quantity($productId, $warehouseId) : 0;
        StockMovement::create([
            'product_id' => $productId, 'warehouse_id' => $warehouseId, 'movement_type' => $type, 'quantity' => $quantity, 'stock_before' => $now, 'stock_after' => $now,
            'reference_type' => $ref ? $ref::class : null, 'reference_id' => $ref?->getKey(), 'created_by' => Auth::guard('staff_web')->id() ?? Auth::guard('staff_api')->id(), 'notes' => $note,
        ]);
    }

    public static function defaultWarehouseId(): ?int
    {
        return Warehouse::where('default_warehouse', 'yes')->value('id') ?? Warehouse::min('id');
    }

    /** Called from the Product created / updated hooks. */
    public static function productStockChanged(Product $product, int $before, int $after): void
    {
        if (self::$silent || $before === $after) {
            return;
        }
        $delta = $after - $before;

        if ($delta > 0) {
            $wh = self::$context ?: (self::warehouseExists($product->warehouse_id) ? $product->warehouse_id : self::defaultWarehouseId());
            if ($wh) {
                self::adjust($product->id, $wh, $delta, 'in');
            }

            return;
        }

        $need = -$delta;
        $rows = WarehouseStock::where('product_id', $product->id)->where('quantity', '>', 0)->lockForUpdate()->get()->keyBy('warehouse_id');
        $order = collect([self::$context, $product->warehouse_id])->filter()
            ->concat($rows->sortByDesc('quantity')->keys())->unique()->values();

        $left = $rows->map(fn ($r) => (int) $r->quantity)->all();
        // Nobody named a warehouse (website order, repair): use free units first, so units reserved in one
        // warehouse stay there while another still has some.
        $reserved = self::$context ? [] : StockFigures::reserved($product->id);
        foreach (self::$context ? [false] : [true, false] as $spareReserved) {
            foreach ($order as $wh) {
                $take = min($need, ($left[$wh] ?? 0) - ($spareReserved ? ($reserved[$product->id.':'.$wh] ?? 0) : 0));
                if ($take > 0) {
                    self::adjust($product->id, $wh, -$take, 'out');
                    $left[$wh] -= $take;
                    $need -= $take;
                }
            }
        }
        // The total went below what the warehouses held (data drift): book the rest on the first choice.
        if ($need > 0 && ($wh = $order->first() ?: self::defaultWarehouseId())) {
            self::adjust($product->id, $wh, -$need, 'out');
        }
    }

    /** Move stock between warehouses. The company total does not change. */
    public static function move(int $productId, int $fromWh, int $toWh, int $qty, string $refType, int $refId, string $note): void
    {
        self::$silent = true;
        try {
            self::adjust($productId, $fromWh, -$qty, 'transfer_out', $refType, $refId, $note);
            self::adjust($productId, $toWh, $qty, 'transfer_in', $refType, $refId, $note);
        } finally {
            self::$silent = false;
        }
    }

    public static function quantity(int $productId, int $warehouseId): int
    {
        return (int) WarehouseStock::where('product_id', $productId)->where('warehouse_id', $warehouseId)->value('quantity');
    }

    /** Warehouse a serial-tracked unit sits in (used to deduct from the right branch). */
    public static function warehouseOfSerials(array $serialIds): ?int
    {
        return ProductSerial::whereIn('id', $serialIds)->whereNotNull('warehouse_id')
            ->selectRaw('warehouse_id, COUNT(*) n')->groupBy('warehouse_id')->orderByDesc('n')->value('warehouse_id');
    }

    public static function contextWarehouse(): ?int
    {
        return self::$context;
    }

    private static function adjust(int $productId, int $warehouseId, int $delta, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null): void
    {
        DB::transaction(function () use ($productId, $warehouseId, $delta, $type, $refType, $refId, $note) {
            $row = WarehouseStock::lockForUpdate()->firstOrCreate(['warehouse_id' => $warehouseId, 'product_id' => $productId], ['quantity' => 0]);
            $before = (int) $row->quantity;
            $row->update(['quantity' => $before + $delta]);

            StockMovement::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'movement_type' => self::$meta['type'] ?? $type,
                'quantity' => abs($delta),
                'stock_before' => $before,
                'stock_after' => $before + $delta,
                'reference_type' => $refType ?? self::$meta['ref_type'] ?? null,
                'reference_id' => $refId ?? self::$meta['ref_id'] ?? null,
                'created_by' => Auth::guard('staff_web')->id() ?? Auth::guard('staff_api')->id(),
                'notes' => $note ?? self::$note ?? self::describeRequest(),
            ]);
        });
    }

    private static function warehouseExists($id): bool
    {
        return $id && Warehouse::whereKey($id)->exists();
    }

    /** "POST crm/service-request/…" so a warehouse movement can be traced to the screen that caused it. */
    private static function describeRequest(): ?string
    {
        if (app()->runningInConsole() || ! request()) {
            return 'System';
        }
        $route = request()->route()?->getName() ?? request()->path();

        return 'Stock change from '.$route;
    }
}
