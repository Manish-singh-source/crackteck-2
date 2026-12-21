<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('service_request_id')->nullable()->constrained('service_requests')->nullOnDelete();
            $table->enum('direction', ['incoming', 'outgoing'])->default('incoming');
            $table->enum('status', ['open', 'follow_up', 'resolved', 'not_answered'])->default('open');
            $table->string('subject');
            $table->text('notes')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->dateTime('called_at');
            $table->dateTime('follow_up_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_logs');
    }
};
