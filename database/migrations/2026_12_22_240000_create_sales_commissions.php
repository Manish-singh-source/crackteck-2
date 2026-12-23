<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff', 'commission_percent')) {
            Schema::table('staff', function (Blueprint $table) {
                $table->decimal('commission_percent', 5, 2)->nullable()->after('staff_role');
            });
        }

        Schema::create('sales_commission_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('payout_number')->unique();
            $table->foreignId('staff_id')->constrained('staff');
            $table->decimal('amount', 15, 2);
            $table->string('payment_mode', 30);
            $table->string('payment_reference')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('paid_at');
            $table->timestamps();
        });

        Schema::create('sales_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff');
            $table->foreignId('quotation_id')->unique()->constrained('quotations')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->decimal('deal_value', 15, 2);       // quotation value before tax
            $table->decimal('rate', 5, 2);              // % of the deal value
            $table->decimal('commission_amount', 15, 2); // full commission on the deal
            $table->decimal('collected_ratio', 6, 4)->default(0); // share of the invoice the customer has paid
            $table->decimal('earned_amount', 15, 2)->default(0);  // commission on what was collected
            $table->decimal('paid_amount', 15, 2)->default(0);    // commission paid out
            $table->enum('status', ['pending', 'earned', 'paid', 'cancelled'])->default('pending');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['staff_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_commissions');
        Schema::dropIfExists('sales_commission_payouts');
        if (Schema::hasColumn('staff', 'commission_percent')) {
            Schema::table('staff', fn (Blueprint $table) => $table->dropColumn('commission_percent'));
        }
    }
};
