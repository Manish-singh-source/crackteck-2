<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * In-house repair: the workshop engineer a device is assigned to, and a
 * testing / quality check that must pass before the device is returned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_request_products', function (Blueprint $table) {
            $table->foreignId('workshop_engineer_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('workshop_assigned_at')->nullable();
        });

        Schema::table('repair_estimates', function (Blueprint $table) {
            $table->enum('qc_status', ['pending', 'passed', 'failed'])->nullable()->after('repair_notes');
            $table->json('qc_checklist')->nullable()->after('qc_status');
            $table->text('qc_notes')->nullable()->after('qc_checklist');
            $table->foreignId('qc_by')->nullable()->after('qc_notes')->constrained('staff')->nullOnDelete();
            $table->timestamp('qc_at')->nullable()->after('qc_by');
            $table->unsignedTinyInteger('qc_failed_count')->default(0)->after('qc_at');
        });

        // Repairs completed before this change were released without a QC record.
        DB::table('repair_estimates')->where('repair_status', 'completed')->whereNull('qc_status')
            ->update(['qc_status' => 'passed', 'qc_notes' => 'Completed before the QC step was introduced.']);
    }

    public function down(): void
    {
        Schema::table('repair_estimates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('qc_by');
            $table->dropColumn(['qc_status', 'qc_checklist', 'qc_notes', 'qc_at', 'qc_failed_count']);
        });
        Schema::table('service_request_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workshop_engineer_id');
            $table->dropColumn('workshop_assigned_at');
        });
    }
};
