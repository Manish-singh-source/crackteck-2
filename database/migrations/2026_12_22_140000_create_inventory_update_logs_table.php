<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock movements caused by e-commerce orders (admin orders and website checkout).
 * The code already wrote to this table, but it never existed, so stock was never
 * deducted for orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventory_update_logs')) {
            return;
        }

        Schema::create('inventory_update_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedBigInteger('ecommerce_order_id')->nullable()->index();
            $table->string('order_number')->nullable();
            $table->integer('old_quantity');
            $table->integer('ordered_quantity');
            $table->integer('new_quantity');
            $table->string('update_type', 50); // order_placed, order_cancelled ...
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_update_logs');
    }
};
