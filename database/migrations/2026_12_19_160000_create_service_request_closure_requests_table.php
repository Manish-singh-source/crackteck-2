<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES_BEFORE = "'pending','active','inactive','expired','cancelled','admin_approved','assigned_engineer','engineer_approved','engineer_not_approved','in_transfer','transferred','in_progress','picking','picked','completed','escalated'";

    public function up(): void
    {
        // Authorised cancel / close requests for service requests (maker-checker).
        Schema::create('service_request_closure_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->enum('type', ['cancel', 'close']);
            $table->string('reason_category');
            $table->text('reason');
            $table->string('previous_status')->nullable(); // service request status when raised (restored on reopen)
            $table->enum('status', ['pending', 'approved', 'rejected', 'withdrawn', 'reversed'])->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_remarks')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_remarks')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
        });

        // New "closed" status: case formally closed without being completed (e.g. customer unreachable).
        DB::statement('ALTER TABLE service_requests MODIFY status ENUM('.self::STATUSES_BEFORE.",'closed') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::table('service_requests')->where('status', 'closed')->update(['status' => 'cancelled']);
        DB::statement('ALTER TABLE service_requests MODIFY status ENUM('.self::STATUSES_BEFORE.") NOT NULL DEFAULT 'pending'");
        Schema::dropIfExists('service_request_closure_requests');
    }
};
