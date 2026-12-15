<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add audit link to quotations
        Schema::table('quotations', function (Blueprint $table) {
            $table->foreignId('audit_assignment_id')
                ->nullable()
                ->after('lead_id')
                ->constrained('audit_assignments')
                ->nullOnDelete();
        });

        // Add audit device link, barcode, warranty, and AMC category to quotation_products
        Schema::table('quotation_products', function (Blueprint $table) {
            $table->foreignId('audit_device_id')
                ->nullable()
                ->after('quotation_id')
                ->constrained('audit_devices')
                ->nullOnDelete();

            // Device identification fields (from audit)
            $table->string('device_type')->nullable()->after('type');
            $table->string('serial_number')->nullable()->after('model_no');
            $table->string('os_version')->nullable()->after('serial_number');
            $table->text('existing_issues')->nullable()->after('description');
            $table->string('amc_category')->nullable()->after('existing_issues');

            // Manufacturer warranty fields (copied from audit device)
            $table->string('warranty_status')->nullable()->after('amc_category');
            $table->string('warranty_type')->nullable()->after('warranty_status');
            $table->date('warranty_start_date')->nullable()->after('warranty_type');
            $table->date('warranty_expiry_date')->nullable()->after('warranty_start_date');
            $table->string('warranty_provider')->nullable()->after('warranty_expiry_date');
            $table->string('warranty_ref_number')->nullable()->after('warranty_provider');

            // Barcode fields (generated on quotation acceptance)
            $table->string('barcode_value')->nullable()->unique()->after('warranty_ref_number');
            $table->string('barcode_image_url')->nullable()->after('barcode_value');
            $table->string('barcode_type')->nullable()->after('barcode_image_url');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_products', function (Blueprint $table) {
            $table->dropForeign(['audit_device_id']);
            $table->dropColumn([
                'audit_device_id', 'device_type', 'serial_number', 'os_version',
                'existing_issues', 'amc_category',
                'warranty_status', 'warranty_type', 'warranty_start_date',
                'warranty_expiry_date', 'warranty_provider', 'warranty_ref_number',
                'barcode_value', 'barcode_image_url', 'barcode_type',
            ]);
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropForeign(['audit_assignment_id']);
            $table->dropColumn('audit_assignment_id');
        });
    }
};
