<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('amc_tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('amc_tickets', 'amc_product_id')) {
                $table->unsignedBigInteger('amc_product_id')->nullable()->after('amc_id');
            }
            if (! Schema::hasColumn('amc_tickets', 'quotation_product_id')) {
                $table->unsignedBigInteger('quotation_product_id')->nullable()->after('amc_product_id');
            }
            if (! Schema::hasColumn('amc_tickets', 'barcode_value')) {
                $table->string('barcode_value')->nullable()->after('service_id');
                $table->index('barcode_value');
            }
            if (! Schema::hasColumn('amc_tickets', 'serial_number')) {
                $table->string('serial_number')->nullable()->after('barcode_value');
                $table->index('serial_number');
            }
            if (! Schema::hasColumn('amc_tickets', 'product_name')) {
                $table->string('product_name')->nullable()->after('serial_number');
            }
            if (! Schema::hasColumn('amc_tickets', 'product_brand')) {
                $table->string('product_brand')->nullable()->after('product_name');
            }
            if (! Schema::hasColumn('amc_tickets', 'product_model')) {
                $table->string('product_model')->nullable()->after('product_brand');
            }
            if (! Schema::hasColumn('amc_tickets', 'product_type')) {
                $table->string('product_type')->nullable()->after('product_model');
            }
            if (! Schema::hasColumn('amc_tickets', 'warranty_status')) {
                $table->string('warranty_status')->nullable()->after('product_type');
            }
            if (! Schema::hasColumn('amc_tickets', 'product_snapshot')) {
                $table->json('product_snapshot')->nullable()->after('description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('amc_tickets', function (Blueprint $table) {
            $columns = [
                'amc_product_id',
                'quotation_product_id',
                'barcode_value',
                'serial_number',
                'product_name',
                'product_brand',
                'product_model',
                'product_type',
                'warranty_status',
                'product_snapshot',
            ];
            foreach ($columns as $column) {
                if (Schema::hasColumn('amc_tickets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
