<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * company_expenses: business expenses (rent, utilities, salaries...) for the P&L.
 * stock_value_snapshots: end-of-day stock quantity and value per product, so the
 * opening and closing stock value of any period can be reported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date');
            $table->string('category', 50);
            $table->decimal('amount', 12, 2);
            $table->string('payee')->nullable();
            $table->string('payment_mode', 30)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('expense_date');
        });

        Schema::create('stock_value_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('snapshot_date');
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->integer('quantity');
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('value', 14, 2);
            $table->timestamps();
            $table->unique(['snapshot_date', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_value_snapshots');
        Schema::dropIfExists('company_expenses');
    }
};
