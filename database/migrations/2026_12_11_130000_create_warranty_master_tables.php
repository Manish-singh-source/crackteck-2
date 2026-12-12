<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Warranty duration comes from products.company_warranty (e.g. "1 year").
        // One row per sold unit that is covered by warranty.
        // serial_number always holds the unit's CURRENT serial; it changes after a repair.
        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->string('warranty_number')->unique();

            $table->foreignId('product_id')->constrained('products')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('product_serial_id')->nullable()->constrained('product_serials')->nullOnDelete();
            $table->string('serial_number')->nullable()->unique();
            $table->string('original_serial_number')->nullable();

            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 20)->nullable();

            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->enum('source', ['order', 'manual'])->default('manual');

            $table->unsignedInteger('warranty_months');
            $table->date('start_date');
            $table->date('end_date');

            $table->unsignedInteger('repair_count')->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index('end_date');
        });

        // Every time a customer sends the unit to the service center.
        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_number')->unique();
            $table->foreignId('warranty_id')->constrained('warranties')->cascadeOnDelete();

            $table->string('old_serial_number')->nullable();
            $table->string('new_serial_number')->nullable();

            $table->date('received_date');
            $table->text('issue_description');
            $table->boolean('within_warranty');

            $table->enum('status', ['received', 'in_repair', 'repaired', 'rejected'])->default('received');
            $table->date('repaired_date')->nullable();
            $table->text('repair_notes')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('warranties');
    }
};
