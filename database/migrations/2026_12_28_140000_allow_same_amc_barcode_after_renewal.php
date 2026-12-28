<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A renewed AMC lists the same devices again. The label on the device stays the same, so its barcode may appear once per term. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('amc_products', function (Blueprint $t) {
            $t->dropUnique(['barcode']);
            $t->index('barcode');
        });
    }

    public function down(): void
    {
        Schema::table('amc_products', function (Blueprint $t) {
            $t->dropIndex(['barcode']);
            $t->unique('barcode');
        });
    }
};
