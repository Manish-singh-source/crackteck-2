<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_request_products', function (Blueprint $table) {
            $table->text('work_performed')->nullable();
            $table->unsignedBigInteger('work_performed_by')->nullable(); // staff id
            $table->timestamp('work_performed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_request_products', function (Blueprint $table) {
            $table->dropColumn(['work_performed', 'work_performed_by', 'work_performed_at']);
        });
    }
};
