<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_counts', function (Blueprint $t) {
            $t->id();
            $t->string('count_number', 30)->unique();
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->string('scope', 255)->nullable(); // category name when only one category is counted
            $t->string('status', 20)->default('draft')->index(); // draft | pending | approved | cancelled
            $t->string('remarks', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('submitted_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('stock_count_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->integer('system_quantity'); // system stock at the moment the count was entered
            $t->unsignedInteger('counted_quantity')->nullable(); // null = not counted yet
            $t->json('serials')->nullable(); // numbers scanned on the shelf
            $t->json('missing_serials')->nullable();
            $t->json('new_serials')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['stock_count_id', 'product_id']);
        });

        Schema::table('stock_adjustments', fn (Blueprint $t) => $t->foreignId('stock_count_id')->nullable()->after('serials')->constrained('stock_counts')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('stock_adjustments', fn (Blueprint $t) => $t->dropConstrainedForeignId('stock_count_id'));
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
    }
};
