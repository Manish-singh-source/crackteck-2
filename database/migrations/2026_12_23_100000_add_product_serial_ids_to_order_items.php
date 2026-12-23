<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One serial per unit: an order line of quantity 3 carries 3 serials. */
    public function up(): void
    {
        if (! Schema::hasColumn('order_items', 'product_serial_ids')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->json('product_serial_ids')->nullable()->after('product_serial_id');
            });
        }

        // Lines picked before this change carry their single serial.
        DB::table('order_items')->whereNotNull('product_serial_id')->whereNull('product_serial_ids')->orderBy('id')
            ->each(fn ($row) => DB::table('order_items')->where('id', $row->id)->update(['product_serial_ids' => json_encode([(int) $row->product_serial_id])]));
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_items', 'product_serial_ids')) {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('product_serial_ids'));
        }
    }
};
