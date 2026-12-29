<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lead prospects and walk-in customers may not have an email address (it stays unique when given). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->string('email')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('customers')->whereNull('email')->update(['email' => DB::raw("CONCAT('no-email-', id, '@invalid.local')")]);
        Schema::table('customers', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
    }
};
