<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_request_product_request_parts', function (Blueprint $table) {
            $table->unsignedInteger('used_quantity')->default(0)->after('requested_quantity');
        });

        DB::table('service_request_product_request_parts')
            ->where('status', 'used')
            ->update(['used_quantity' => DB::raw('COALESCE(requested_quantity, 0)')]);
    }

    public function down(): void
    {
        Schema::table('service_request_product_request_parts', function (Blueprint $table) {
            $table->dropColumn('used_quantity');
        });
    }
};
