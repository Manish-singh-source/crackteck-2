<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_request_products', function (Blueprint $table) {
            $table->string('recommendation_type', 30)->nullable(); // ServiceRequestProduct::RECOMMENDATIONS
            $table->text('recommendation')->nullable();
            $table->unsignedBigInteger('recommendation_by')->nullable(); // staff id
            $table->timestamp('recommendation_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_request_products', function (Blueprint $table) {
            $table->dropColumn(['recommendation_type', 'recommendation', 'recommendation_by', 'recommendation_at']);
        });
    }
};
