<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_complaints', function (Blueprint $table) {
            $table->unsignedTinyInteger('escalation_level')->default(0)->after('assigned_to');
            $table->foreignId('escalated_to')->nullable()->after('escalation_level')->constrained('staff')->nullOnDelete();
            $table->timestamp('escalated_at')->nullable()->after('escalated_to');
            $table->string('escalation_reason', 1000)->nullable()->after('escalated_at');
            $table->index(['status', 'escalation_level']);
        });

        DB::statement("ALTER TABLE customer_complaint_updates MODIFY type ENUM('created','status_change','assignment','note','resolution','escalation') NOT NULL DEFAULT 'note'");
    }

    public function down(): void
    {
        DB::table('customer_complaint_updates')->where('type', 'escalation')->update(['type' => 'note']);
        DB::statement("ALTER TABLE customer_complaint_updates MODIFY type ENUM('created','status_change','assignment','note','resolution') NOT NULL DEFAULT 'note'");

        Schema::table('customer_complaints', function (Blueprint $table) {
            $table->dropIndex(['status', 'escalation_level']);
            $table->dropConstrainedForeignId('escalated_to');
            $table->dropColumn(['escalation_level', 'escalated_at', 'escalation_reason']);
        });
    }
};
