<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('customer_po_number')->nullable()->after('quote_document_path');
            $table->string('customer_po_path')->nullable()->after('customer_po_number');
            $table->timestamp('customer_po_uploaded_at')->nullable()->after('customer_po_path');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn(['customer_po_number', 'customer_po_path', 'customer_po_uploaded_at']);
        });
    }
};
