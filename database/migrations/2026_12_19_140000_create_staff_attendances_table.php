<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One attendance record per staff member per day.
     * Filled from the mobile app check-in/out API and managed from the CRM web panel.
     */
    public function up(): void
    {
        Schema::create('staff_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->dateTime('check_in')->nullable();          // first check-in of the day
            $table->dateTime('check_out')->nullable();         // last check-out of the day
            $table->dateTime('session_started_at')->nullable(); // open app session (checked in, not yet out)
            $table->unsignedInteger('working_minutes')->default(0);
            $table->enum('status', ['present', 'absent', 'half_day', 'leave', 'holiday'])->default('present');
            $table->enum('source', ['app', 'web'])->default('web');
            $table->text('remarks')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->unique(['staff_id', 'attendance_date']);
            $table->index(['attendance_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendances');
    }
};
