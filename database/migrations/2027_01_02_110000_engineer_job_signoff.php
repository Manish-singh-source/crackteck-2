<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Customer sign-off taken by the engineer before the case is closed
        Schema::table('service_requests', function (Blueprint $t) {
            $t->string('closure_signature')->nullable();
            $t->string('closure_signed_by', 120)->nullable();
            $t->timestamp('closure_signed_at')->nullable();
            $t->boolean('final_testing_done')->default(false);
            $t->boolean('demo_done')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', fn (Blueprint $t) => $t->dropColumn([
            'closure_signature', 'closure_signed_by', 'closure_signed_at', 'final_testing_done', 'demo_done',
        ]));
    }
};
