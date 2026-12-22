<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_complaints', function (Blueprint $table) {
            $table->id();
            $table->string('complaint_no')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('service_request_id')->nullable()->constrained('service_requests')->nullOnDelete();
            $table->foreignId('feedback_id')->nullable()->constrained('feedback')->nullOnDelete();
            $table->string('subject');
            $table->text('description');
            $table->enum('category', ['product', 'service', 'engineer_behaviour', 'billing', 'delivery', 'other'])->default('service');
            $table->enum('priority', ['low', 'medium', 'high', 'critical'])->default('medium');
            $table->enum('status', ['open', 'in_progress', 'on_hold', 'resolved', 'closed', 'reopened'])->default('open');
            $table->enum('source', ['phone', 'email', 'walk_in', 'app', 'website', 'feedback', 'other'])->default('phone');
            $table->foreignId('assigned_to')->nullable()->constrained('staff')->nullOnDelete();
            $table->text('resolution_details')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index('customer_id');
        });

        // Timeline: every status change, assignment and note on a complaint.
        Schema::create('customer_complaint_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_complaint_id')->constrained('customer_complaints')->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->enum('type', ['created', 'status_change', 'assignment', 'note', 'resolution'])->default('note');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_complaint_updates');
        Schema::dropIfExists('customer_complaints');
    }
};
