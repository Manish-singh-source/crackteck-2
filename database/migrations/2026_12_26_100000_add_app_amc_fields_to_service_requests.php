<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Customer App's AMC request saves these two fields; no earlier migration created them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $t) {
            if (! Schema::hasColumn('service_requests', 'preferred_start_date')) {
                $t->date('preferred_start_date')->nullable();
            }
            if (! Schema::hasColumn('service_requests', 'additional_notes')) {
                $t->text('additional_notes')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Columns may have existed before this migration, so they are kept.
    }
};
