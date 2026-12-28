<?php

namespace App\Services\Warehouse;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\Warehouse;
use App\Services\BranchStockService;
use App\Services\StaffAlert;
use App\Support\PanelPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Physical stock count: start, enter counts, send for approval, approve.
 *
 * The difference is fixed when a count is entered (counted - system at that moment) and that difference is what
 * approval books, so goods moved after counting are not undone. Corrections are booked as stock adjustments.
 */
class StockCountService
{
    public function __construct(private StockAdjustmentService $adjustments) {}

    public function start(int $warehouseId, ?int $categoryId, ?string $scope, ?string $remarks): StockCount
    {
        return DB::transaction(function () use ($warehouseId, $categoryId, $scope, $remarks) {
            Warehouse::whereKey($warehouseId)->lockForUpdate()->firstOrFail();
            if ($open = StockCount::where('warehouse_id', $warehouseId)->whereIn('status', StockCount::OPEN)->value('count_number')) {
                self::fail("{$open} is still open for this warehouse. Finish or cancel it first.");
            }
            $stock = DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->whereNull('p.deleted_at')->where('s.warehouse_id', $warehouseId)
                ->when($categoryId, fn ($q) => $q->where('p.parent_category_id', $categoryId))->pluck('s.quantity', 's.product_id');
            if ($stock->isEmpty()) {
                self::fail('No products are recorded in this warehouse for that choice.');
            }
            $count = StockCount::create(['count_number' => DocNumber::next('stock_counts', 'count_number', 'CNT'), 'warehouse_id' => $warehouseId, 'scope' => $scope, 'status' => 'draft', 'remarks' => $remarks, 'created_by' => auth('staff_web')->id()]);
            foreach ($stock->chunk(500) as $chunk) {
                StockCountItem::insert($chunk->map(fn ($q, $id) => ['stock_count_id' => $count->id, 'product_id' => $id, 'system_quantity' => (int) $q, 'created_at' => now(), 'updated_at' => now()])->values()->all());
            }

            return $count;
        });
    }

    /** A product found on the shelf that is not on the list. */
    public function add(StockCount $count, int $productId): void
    {
        DB::transaction(function () use ($count, $productId) {
            $c = $this->lock($count, 'draft');
            if ($c->items()->where('product_id', $productId)->exists()) {
                self::fail('This product is already on the list.');
            }
            $c->items()->create(['product_id' => $productId, 'system_quantity' => BranchStockService::quantity($productId, $c->warehouse_id)]);
        });
    }

    /** @param  array<int,array{counted?:?string,serials?:?string,note?:?string,again?:?string}>  $lines  item id => values */
    public function save(StockCount $count, array $lines): void
    {
        DB::transaction(function () use ($count, $lines) {
            $c = $this->lock($count, 'draft');
            foreach ($c->items()->with('product')->whereIn('id', array_keys($lines))->get() as $item) {
                $line = $lines[$item->id];
                $codes = $item->product->isSerialized() ? Serials::parse($line['serials'] ?? null) : [];
                $counted = ($line['counted'] ?? null) === null || $line['counted'] === '' ? null : (int) $line['counted'];
                $item->note = $line['note'] ?? null;
                if ($counted === null && ! $codes) {
                    $item->fill(['counted_quantity' => null, 'serials' => null, 'missing_serials' => null, 'new_serials' => null]);
                } elseif (! empty($line['again']) || $codes !== ($item->serials ?? []) || ($codes ? $item->counted_quantity === null : $counted !== $item->counted_quantity)) {
                    // Only a new figure is compared with the stock of this moment; an unchanged one keeps its own.
                    $system = BranchStockService::quantity($item->product_id, $c->warehouse_id);
                    [$counted, $missing, $new] = $item->product->isSerialized() ? $this->compare($item->product, $c->warehouse_id, $system, $counted, $codes) : [$counted, [], []];
                    $item->fill(['system_quantity' => $system, 'counted_quantity' => $counted, 'serials' => $codes ?: null, 'missing_serials' => $missing ?: null, 'new_serials' => $new ?: null]);
                }
                $item->save();
            }
        });
    }

    /**
     * Compare scanned numbers with the units the system has on this shelf.
     *
     * @param  string[]  $codes
     * @return array{0:int,1:string[],2:string[]} counted units, missing serials, new serials
     */
    private function compare(Product $product, int $warehouseId, int $system, ?int $counted, array $codes): array
    {
        $name = $product->product_name;
        if (! $codes && $counted === $system) {
            return [$counted, [], []];
        }
        if (! $codes && $counted !== 0) {
            self::fail("{$name}: the count ({$counted}) differs from the system ({$system}). Scan or type every serial number found, so the missing or extra units are known.");
        }
        $shelf = ProductSerial::where(['product_id' => $product->id, 'warehouse_id' => $warehouseId])->whereNull('deleted_at')->whereIn('status', ProductSerial::ON_SHELF)->get()->keyBy('id');
        [$found, $new] = [[], []];
        foreach ($codes as $code) {
            $unit = ProductSerial::with('warehouse')->code($code)->first();
            if (! $unit) {
                Serials::assertNew([$code]);
                $new[] = $code;
            } elseif ($shelf->has($unit->id)) {
                $found[$unit->id] = true; // both numbers of one unit count once
            } else {
                self::fail("{$name}: serial {$code} ".((int) $unit->product_id !== (int) $product->id ? 'belongs to another product' : 'is recorded as '.mb_strtolower(ProductSerial::STATUSES[$unit->status][0] ?? $unit->status).($unit->warehouse ? " in {$unit->warehouse->name}" : '')).'. Leave it out of the count and correct that unit first.');
            }
        }
        $missing = $shelf->diffKeys($found);
        $units = count($found) + count($new);
        if ($codes && $counted !== null && $counted !== $units) {
            self::fail("{$name}: you entered {$counted} but listed {$units} serial number(s).");
        }
        if ($units - $system !== count($new) - $missing->count()) {
            self::fail("{$name}: the system has {$system} in stock but {$shelf->count()} serial number(s) in this warehouse. Correct its serial numbers first.");
        }
        if ($held = $missing->firstWhere('status', 'reserved')) {
            self::fail("{$name}: serial {$held->final_serial} is missing but reserved for another document. Cancel that document first.");
        }

        return [$units, $missing->map(fn ($s) => $s->auto_generated_serial ?: $s->manual_serial)->values()->all(), $new];
    }

    public function submit(StockCount $count, bool $partial): void
    {
        DB::transaction(function () use ($count, $partial) {
            $c = $this->lock($count, 'draft');
            $items = $c->items()->with('product')->get();
            $left = $items->whereNull('counted_quantity')->count();
            if ($left === $items->count()) {
                self::fail('Nothing is counted yet.');
            }
            if ($left && ! $partial) {
                self::fail("{$left} product(s) are not counted yet. Count them, or tick the box to leave their stock unchanged.");
            }
            foreach ($this->corrections($c, $items) as $d) {
                $this->adjustments->check(Product::findOrFail($d['product_id']), $d['type'], $d['quantity'], $d['warehouse_id'], $d['serials'] ?? []);
            }
            $c->update(['status' => 'pending', 'submitted_by' => auth('staff_web')->id(), 'submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'decision_note' => null]);
        });
        $count->refresh();
        StaffAlert::send('Stock count awaiting approval', "{$count->count_number}: {$count->warehouse?->name}.", 'stock_count', 'stock-counts.index', ['status' => 'pending']);
    }

    public function decide(StockCount $count, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($count, $approve, $note) {
            $c = $this->lock($count, 'pending');
            $staff = auth('staff_web')->user();
            if (in_array((int) $staff?->id, [(int) $c->created_by, (int) $c->submitted_by], true) && ! PanelPermission::isSuperAdmin($staff)) {
                self::fail('A stock count must be approved by someone other than the person who counted.');
            }
            $items = $c->items()->with('product')->get();
            if (! $approve) {
                // Products with a difference are counted again; the ones that matched keep their count.
                foreach ($items->filter->needsCorrection() as $item) {
                    $item->update(['counted_quantity' => null, 'serials' => null, 'missing_serials' => null, 'new_serials' => null]);
                }
                $c->update(['status' => 'draft', 'decided_by' => $staff?->id, 'decided_at' => now(), 'decision_note' => $note]);

                return;
            }
            foreach ($this->corrections($c, $items) as $d) {
                $this->adjustments->decide($this->adjustments->create($d), true, $note);
            }
            $c->update(['status' => 'approved', 'decided_by' => $staff?->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
    }

    public function cancel(StockCount $count): void
    {
        DB::transaction(fn () => $this->lock($count, ...StockCount::OPEN)->update(['status' => 'cancelled']));
    }

    /** The stock adjustments that bring the system to the counted figures. */
    private function corrections(StockCount $c, iterable $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! $item->needsCorrection()) {
                continue;
            }
            $base = ['product_id' => $item->product_id, 'warehouse_id' => $c->warehouse_id, 'reason' => StockAdjustment::REASONS[0], 'stock_count_id' => $c->id, 'requested_by' => $c->submitted_by ?? auth('staff_web')->id(),
                'remarks' => "{$c->count_number}: counted {$item->counted_quantity}, system {$item->system_quantity}.".($item->note ? ' '.$item->note : '')];
            if ($item->product->isSerialized()) {
                foreach (['decrease' => $item->missing_serials, 'increase' => $item->new_serials] as $type => $codes) {
                    if ($codes) {
                        $out[] = $base + ['type' => $type, 'quantity' => count($codes), 'serials' => $codes];
                    }
                }
            } else {
                $out[] = $base + ['type' => $item->difference() > 0 ? 'increase' : 'decrease', 'quantity' => abs($item->difference()), 'serials' => null];
            }
        }

        return $out;
    }

    private function lock(StockCount $count, string ...$allowed): StockCount
    {
        $c = StockCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
        if (! in_array($c->status, $allowed, true)) {
            self::fail("{$c->count_number} is ".mb_strtolower(StockCount::STATUSES[$c->status][0]).', so this is not possible any more.');
        }

        return $c;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['count' => $message]);
    }
}
