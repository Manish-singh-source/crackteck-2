<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Razorpay orders opened by the Customer App for service bills and quotation invoices. Amounts in paise. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_gateway_payments', function (Blueprint $t) {
            $t->id();
            $t->enum('record_type', ['service', 'invoice']);
            $t->unsignedBigInteger('record_id');
            $t->unsignedBigInteger('customer_id')->index();
            $t->string('gateway_order_id')->unique();
            $t->string('gateway_payment_id')->nullable()->unique();
            $t->unsignedBigInteger('amount');
            $t->string('currency', 10)->default('INR');
            $t->string('status', 30)->default('created');
            $t->string('method', 30)->nullable();
            $t->foreignId('app_payment_id')->nullable()->constrained('account_app_payments')->nullOnDelete();
            $t->json('gateway_payload')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_gateway_payments');
    }
};
