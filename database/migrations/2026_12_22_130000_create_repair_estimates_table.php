<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-house repair estimate for one picked-up device:
 * diagnosis -> estimate sent -> customer approves/rejects -> repair -> repair completed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_estimates', function (Blueprint $table) {
            $table->id();
            $table->string('estimate_number')->unique();
            $table->foreignId('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->foreignId('service_request_product_id')->constrained('service_request_products')->cascadeOnDelete();
            $table->foreignId('pickup_id')->nullable()->constrained('service_request_product_pickups')->nullOnDelete();

            // [{type: part|labour, product_id, description, quantity, unit_price, amount}]
            $table->json('items');
            $table->decimal('parts_total', 12, 2)->default(0);
            $table->decimal('labour_total', 12, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->date('valid_until')->nullable();

            // Customer approval
            $table->enum('status', ['draft', 'sent', 'approved', 'rejected', 'cancelled'])->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->enum('responded_via', ['customer_app', 'staff'])->nullable();
            $table->foreignId('responded_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->text('response_note')->nullable();

            // Repair progress
            $table->enum('repair_status', ['not_started', 'in_progress', 'completed'])->default('not_started');
            $table->timestamp('repair_started_at')->nullable();
            $table->timestamp('repair_completed_at')->nullable();
            $table->foreignId('repair_completed_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->text('repair_notes')->nullable();
            $table->timestamp('parts_deducted_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['service_request_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_estimates');
    }
};
