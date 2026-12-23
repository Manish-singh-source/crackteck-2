<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Records each product's stock quantity and value at the end of the day (opening / closing stock value). */
class StockSnapshotCommand extends Command
{
    protected $signature = 'stock:snapshot {--date= : Date to record (default today)}';

    protected $description = 'Record end-of-day stock quantity and value per product';

    public function handle(): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $now = now();

        $rows = DB::table('products')->whereNull('deleted_at')
            ->get(['id', 'stock_quantity', 'cost_price'])
            ->map(fn ($p) => [
                'snapshot_date' => $date,
                'product_id' => $p->id,
                'quantity' => (int) $p->stock_quantity,
                'unit_cost' => (float) $p->cost_price,
                'value' => round(max(0, (int) $p->stock_quantity) * (float) $p->cost_price, 2),
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

        DB::table('stock_value_snapshots')->upsert($rows, ['snapshot_date', 'product_id'], ['quantity', 'unit_cost', 'value', 'updated_at']);

        $this->info('Stock snapshot for '.$date.': '.count($rows).' products, value ₹'.number_format(collect($rows)->sum('value'), 2));

        return self::SUCCESS;
    }
}
