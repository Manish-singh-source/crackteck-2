<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which device on the case a used part (and its serial numbers) went into. */
    public function up(): void
    {
        Schema::table('engineer_stock_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('service_request_product_id')->nullable()->after('service_request_id')->index();
        });

        // Usage already booked against a part request takes that request's device.
        DB::table('engineer_stock_logs')->where('type', 'consume')->orderBy('id')->get()->each(function ($log) {
            $device = DB::table('engineer_stocks as s')->join('service_request_product_request_parts as p', 'p.id', '=', 's.request_part_id')
                ->where('s.id', $log->engineer_stock_id)->where('p.request_id', $log->service_request_id)->value('p.product_id');
            if ($device) {
                DB::table('engineer_stock_logs')->where('id', $log->id)->update(['service_request_product_id' => $device]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('engineer_stock_logs', fn (Blueprint $table) => $table->dropColumn('service_request_product_id'));
    }
};
