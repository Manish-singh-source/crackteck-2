<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The engineer's handover of a picked-up device to the workshop; the workshop still confirms receipt.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_request_product_pickups', function (Blueprint $t) {
            $t->timestamp('handed_over_at')->nullable();
            $t->string('handover_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_request_product_pickups', fn (Blueprint $t) => $t->dropColumn(['handed_over_at', 'handover_note']));
    }
};
