<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Warranty claim outcome "replaced": the damaged unit is scrapped and the
     * customer gets a replacement. The scrap item remembers which claim it came from.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE warranty_claims MODIFY status ENUM('received', 'in_repair', 'repaired', 'replaced', 'rejected') NOT NULL DEFAULT 'received'");

        Schema::table('scrap_items', function (Blueprint $table) {
            $table->foreignId('warranty_claim_id')->nullable()->after('product_serial_id')
                ->constrained('warranty_claims')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scrap_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_claim_id');
        });

        DB::statement("UPDATE warranty_claims SET status = 'repaired' WHERE status = 'replaced'");
        DB::statement("ALTER TABLE warranty_claims MODIFY status ENUM('received', 'in_repair', 'repaired', 'rejected') NOT NULL DEFAULT 'received'");
    }
};
