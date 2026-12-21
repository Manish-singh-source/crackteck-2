<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Estimated turnaround days and expected return date for warranty claims. */
    public function up(): void
    {
        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->unsignedSmallInteger('estimated_days')->nullable()->after('sent_for_repair_date');
            $table->date('expected_return_date')->nullable()->after('estimated_days');
        });
    }

    public function down(): void
    {
        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->dropColumn(['estimated_days', 'expected_return_date']);
        });
    }
};
