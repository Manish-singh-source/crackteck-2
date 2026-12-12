<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where the unit was sent for repair (typed per claim, no master list). */
    public function up(): void
    {
        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->string('service_center_name')->nullable()->after('within_warranty');
            $table->string('service_center_phone', 20)->nullable()->after('service_center_name');
            $table->text('service_center_address')->nullable()->after('service_center_phone');
            $table->date('sent_for_repair_date')->nullable()->after('service_center_address');
        });
    }

    public function down(): void
    {
        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->dropColumn(['service_center_name', 'service_center_phone', 'service_center_address', 'sent_for_repair_date']);
        });
    }
};
