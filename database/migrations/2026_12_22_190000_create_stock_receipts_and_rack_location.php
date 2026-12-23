<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Goods receipt against a vendor purchase bill (stock comes in), and the
 * rack / bin location where a product is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->foreignId('vendor_purchase_order_id')->nullable()->constrained('vendor_purchase_orders')->nullOnDelete();
            $table->timestamp('received_at');
            $table->unsignedBigInteger('received_by')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_receipt_id')->constrained('stock_receipts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->foreignId('warehouse_rack_id')->nullable()->constrained('warehouse_racks')->nullOnDelete();
            $table->json('serials')->nullable();
            $table->timestamps();
        });

        if (! Schema::hasColumn('products', 'warehouse_rack_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('warehouse_rack_id')->nullable()->after('warehouse_id')->constrained('warehouse_racks')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'warehouse_rack_id')) {
            Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('warehouse_rack_id'));
        }
        Schema::dropIfExists('stock_receipt_items');
        Schema::dropIfExists('stock_receipts');
    }
};
