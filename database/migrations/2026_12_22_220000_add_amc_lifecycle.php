<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AMC changes after sign-up: device added, plan upgraded, contract renewed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('amcs', function (Blueprint $table) {
            $table->unsignedBigInteger('renewed_from_id')->nullable()->after('amc_plan_id');
            $table->unsignedBigInteger('renewed_to_id')->nullable()->after('renewed_from_id');
        });

        Schema::create('amc_change_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('amc_id')->constrained('amcs')->cascadeOnDelete();
            $table->string('action', 30); // device_added, upgraded, renewed
            $table->string('details', 1000);
            $table->decimal('amount', 12, 2)->default(0); // extra billed
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amc_change_logs');
        Schema::table('amcs', fn (Blueprint $t) => $t->dropColumn(['renewed_from_id', 'renewed_to_id']));
    }
};
