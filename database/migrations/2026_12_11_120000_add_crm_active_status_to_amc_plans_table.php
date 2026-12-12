<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 'active'     = Publicly Active (shown on website + CRM)
     * 'crm_active' = Active (shown only inside the CRM, hidden from website)
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE `amc_plans` MODIFY `status` ENUM('inactive', 'active', 'crm_active') NOT NULL DEFAULT 'active'");
    }

    public function down(): void
    {
        DB::table('amc_plans')->where('status', 'crm_active')->update(['status' => 'inactive']);
        DB::statement("ALTER TABLE `amc_plans` MODIFY `status` ENUM('inactive', 'active') NOT NULL DEFAULT 'active'");
    }
};
