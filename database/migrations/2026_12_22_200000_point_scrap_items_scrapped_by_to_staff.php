<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scrap entries are recorded by warehouse staff (staff table), but scrapped_by
 * referenced users, so scrapping failed for staff who are not also users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scrap_items', fn (Blueprint $t) => $t->dropForeign(['scrapped_by']));
        DB::table('scrap_items')->whereNotNull('scrapped_by')->whereNotIn('scrapped_by', DB::table('staff')->select('id'))->update(['scrapped_by' => null]);
        Schema::table('scrap_items', fn (Blueprint $t) => $t->foreign('scrapped_by')->references('id')->on('staff')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('scrap_items', fn (Blueprint $t) => $t->dropForeign(['scrapped_by']));
        DB::table('scrap_items')->update(['scrapped_by' => null]);
        Schema::table('scrap_items', fn (Blueprint $t) => $t->foreign('scrapped_by')->references('id')->on('users')->nullOnDelete());
    }
};
