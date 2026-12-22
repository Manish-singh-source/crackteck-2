<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lets CRM staff review customer feedback, and record feedback taken by phone / in person
     * (which may not be linked to a service request).
     */
    public function up(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->unsignedBigInteger('service_id')->nullable()->change();
            $table->string('service_type')->nullable()->change();
            $table->enum('source', ['app', 'web'])->default('app')->after('comments');
            $table->enum('review_status', ['new', 'reviewed', 'actioned'])->default('new')->after('source');
            $table->text('admin_notes')->nullable()->after('review_status');
            $table->foreignId('reviewed_by')->nullable()->after('admin_notes')->constrained('staff')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->index('review_status');
            $table->index('rating');
        });
    }

    public function down(): void
    {
        Schema::table('feedback', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['review_status']);
            $table->dropIndex(['rating']);
            $table->dropColumn(['source', 'review_status', 'admin_notes', 'reviewed_at']);
        });
    }
};
