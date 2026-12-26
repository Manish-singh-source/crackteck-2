<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Payments the Customer App says were made. They count as money only after Accounts confirms them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_app_payments', function (Blueprint $t) {
            $t->id();
            $t->enum('record_type', ['service', 'invoice']);
            $t->unsignedBigInteger('record_id');
            $t->unsignedBigInteger('customer_id')->index();
            $t->decimal('amount', 15, 2);
            $t->string('reference', 100)->nullable();
            $t->enum('status', ['pending', 'confirmed', 'rejected'])->default('pending');
            $t->string('reject_reason', 500)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
            $t->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_app_payments');
    }
};
