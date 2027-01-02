<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where and with what photo the engineer punched in and out
        Schema::table('staff_attendances', function (Blueprint $t) {
            foreach (['check_in', 'check_out'] as $p) {
                $t->decimal("{$p}_latitude", 10, 7)->nullable();
                $t->decimal("{$p}_longitude", 10, 7)->nullable();
                $t->string("{$p}_photo")->nullable();
            }
        });

        // Automatic job time log and the place the job was started
        Schema::table('service_requests', function (Blueprint $t) {
            $t->timestamp('work_started_at')->nullable();
            $t->timestamp('work_completed_at')->nullable();
            $t->decimal('start_latitude', 10, 7)->nullable();
            $t->decimal('start_longitude', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_attendances', fn (Blueprint $t) => $t->dropColumn([
            'check_in_latitude', 'check_in_longitude', 'check_in_photo',
            'check_out_latitude', 'check_out_longitude', 'check_out_photo',
        ]));
        Schema::table('service_requests', fn (Blueprint $t) => $t->dropColumn([
            'work_started_at', 'work_completed_at', 'start_latitude', 'start_longitude',
        ]));
    }
};
