<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Warranty Master now reads its duration from products.company_warranty,
     * so the separate warranty_months column is no longer used.
     */
    public function up(): void
    {
        if (Schema::hasColumn('products', 'warranty_months')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('warranty_months');
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: the column is not used anymore.
    }
};
