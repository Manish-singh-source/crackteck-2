<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records when "due today" and "overdue" alerts were sent, so each is sent once per follow-up.
     */
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->timestamp('due_alerted_at')->nullable()->after('status');
            $table->timestamp('overdue_alerted_at')->nullable()->after('due_alerted_at');
        });
    }

    public function down(): void
    {
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->dropColumn(['due_alerted_at', 'overdue_alerted_at']);
        });
    }
};
