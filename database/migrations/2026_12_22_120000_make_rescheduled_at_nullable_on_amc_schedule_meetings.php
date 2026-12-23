<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * rescheduled_at was created with ->default(now()), which froze the date the migration
 * ran as the default. Every new visit then looked "rescheduled". It must be empty until
 * a visit is actually moved, so make it nullable and clear the frozen default values.
 */
return new class extends Migration
{
    public function up(): void
    {
        $frozenDefault = null;
        if (DB::getDriverName() === 'mysql') {
            $frozenDefault = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', 'amc_schedule_meetings')
                ->where('COLUMN_NAME', 'rescheduled_at')
                ->value('COLUMN_DEFAULT');
        }

        Schema::table('amc_schedule_meetings', function (Blueprint $table) {
            $table->dateTime('rescheduled_at')->nullable()->default(null)->change();
        });

        if ($frozenDefault && $frozenDefault !== 'NULL') {
            DB::table('amc_schedule_meetings')
                ->where('rescheduled_at', trim($frozenDefault, "'"))
                ->update(['rescheduled_at' => null]);
        }
    }

    public function down(): void
    {
        // Leave the column nullable: restoring a frozen default would bring the bug back.
    }
};
