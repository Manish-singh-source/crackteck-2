<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_assignment_id')->constrained('audit_assignments')->onDelete('cascade');
            $table->enum('device_type', ['PC', 'Laptop', 'Server', 'Printer', 'Other'])->default('PC');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('os_version')->nullable();
            $table->date('purchase_date')->nullable();
            $table->text('existing_issues')->nullable();
            $table->enum('physical_condition', ['good', 'average', 'poor'])->default('good');
            $table->text('installed_software')->nullable();
            $table->string('photo_url')->nullable();
            $table->decimal('amc_suggested_price', 10, 2)->nullable();

            // Manufacturer warranty fields
            $table->enum('warranty_status', ['in_warranty', 'expired', 'unknown'])->default('unknown');
            $table->enum('warranty_type', ['onsite', 'carry_in', 'mail_in', 'none'])->default('none');
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_expiry_date')->nullable();
            $table->string('warranty_provider')->nullable();
            $table->string('warranty_ref_number')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_devices');
    }
};
