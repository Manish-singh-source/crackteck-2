<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every quality check attempt; the qc_* columns only hold the latest one.
        Schema::table('repair_estimates', function (Blueprint $table) {
            $table->json('qc_history')->nullable()->after('qc_failed_count');
        });

        Schema::table('service_request_product_returns', function (Blueprint $table) {
            $table->boolean('reinstallation')->default(false)->after('assigned_person_id');
            $table->text('instructions')->nullable()->after('reinstallation');
            $table->text('installation_notes')->nullable()->after('delivered_at');
            $table->timestamp('installed_at')->nullable()->after('installation_notes');
            $table->foreignId('installed_by')->nullable()->after('installed_at')->constrained('staff')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancel_reason')->constrained('staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_request_product_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('installed_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['reinstallation', 'instructions', 'installation_notes', 'installed_at', 'cancel_reason']);
        });
        Schema::table('repair_estimates', fn (Blueprint $table) => $table->dropColumn('qc_history'));
    }
};
