<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spare part requests: quotation to the customer, payment confirmation,
 * and warehouse issuance with serial number verification and stock deduction.
 */
return new class extends Migration
{
    public function up(): void
    {
        $t = 'service_request_product_request_parts';
        // Each column is added only when missing, so a half-applied run can be completed.
        $columns = [
            'unit_price' => fn (Blueprint $b) => $b->decimal('unit_price', 12, 2)->nullable()->after('used_quantity'),
            'tax_percent' => fn (Blueprint $b) => $b->decimal('tax_percent', 5, 2)->nullable()->after('unit_price'),
            'quoted_amount' => fn (Blueprint $b) => $b->decimal('quoted_amount', 12, 2)->nullable()->after('tax_percent'),
            'quote_note' => fn (Blueprint $b) => $b->string('quote_note', 1000)->nullable()->after('quoted_amount'),
            'quote_sent_at' => fn (Blueprint $b) => $b->timestamp('quote_sent_at')->nullable()->after('quote_note'),
            'customer_decision_via' => fn (Blueprint $b) => $b->string('customer_decision_via', 20)->nullable()->after('customer_rejected_at'),
            'customer_decision_note' => fn (Blueprint $b) => $b->string('customer_decision_note', 1000)->nullable()->after('customer_decision_via'),
            'payment_status' => fn (Blueprint $b) => $b->enum('payment_status', ['not_required', 'pending', 'paid'])->nullable()->after('customer_decision_note'),
            'payment_mode' => fn (Blueprint $b) => $b->string('payment_mode', 30)->nullable()->after('payment_status'),
            'payment_reference' => fn (Blueprint $b) => $b->string('payment_reference', 100)->nullable()->after('payment_mode'),
            'paid_amount' => fn (Blueprint $b) => $b->decimal('paid_amount', 12, 2)->nullable()->after('payment_reference'),
            'paid_at' => fn (Blueprint $b) => $b->timestamp('paid_at')->nullable()->after('paid_amount'),
            'payment_confirmed_by' => fn (Blueprint $b) => $b->unsignedBigInteger('payment_confirmed_by')->nullable()->after('paid_at'),
            'issued_serials' => fn (Blueprint $b) => $b->json('issued_serials')->nullable()->after('picked_at'),
            'issued_at' => fn (Blueprint $b) => $b->timestamp('issued_at')->nullable()->after('issued_serials'),
            'issued_by' => fn (Blueprint $b) => $b->unsignedBigInteger('issued_by')->nullable()->after('issued_at'),
        ];
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn($t, $name)) {
                Schema::table($t, fn (Blueprint $b) => $add($b));
            }
        }
    }
    public function down(): void
    {
        Schema::table('service_request_product_request_parts', function (Blueprint $table) {
            $table->dropColumn(['unit_price', 'tax_percent', 'quoted_amount', 'quote_note', 'quote_sent_at', 'customer_decision_via',
                'customer_decision_note', 'payment_status', 'payment_mode', 'payment_reference', 'paid_amount', 'paid_at',
                'payment_confirmed_by', 'issued_serials', 'issued_at', 'issued_by']);
        });
    }
};
