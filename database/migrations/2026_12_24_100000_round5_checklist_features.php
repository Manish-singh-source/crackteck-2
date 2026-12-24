<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Round 5 of the Web Panel checklist: field-staff location, alert log, access-denial log,
 * branches + per-warehouse stock + stock transfers, purchase escalation, pickup / delivery proof,
 * failed deliveries, AMC device barcodes and invoices, customer credit periods, GST on vendor
 * bills, company assets, sales-to-operations handover, staff penalties.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Row 4: live field-staff location
        Schema::create('staff_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->decimal('accuracy', 8, 2)->nullable();
            $t->decimal('speed', 8, 2)->nullable();
            $t->unsignedTinyInteger('battery')->nullable();
            $t->string('activity', 50)->nullable();
            $t->timestamp('recorded_at');
            $t->timestamps();
            $t->index(['staff_id', 'recorded_at']);
        });

        // Rows 8-11, 161: one row per alert sent, so the daily run never repeats an alert
        Schema::create('alert_logs', function (Blueprint $t) {
            $t->id();
            $t->string('alert_type', 40);
            $t->string('alert_key', 150)->unique();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('message', 500)->nullable();
            $t->timestamp('sent_at');
            $t->timestamps();
            $t->index(['alert_type', 'sent_at']);
        });

        // Row 21: every refused panel request
        Schema::create('access_denials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('roles', 255)->nullable();
            $t->string('route_name', 191)->nullable();
            $t->string('permission', 191)->nullable();
            $t->string('method', 10);
            $t->string('url', 500);
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index('created_at');
        });

        // Rows 115, 118-120, 130, 239: branches, stock per warehouse, transfers
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('city')->nullable();
            $t->string('state')->nullable();
            $t->string('address', 500)->nullable();
            $t->string('phone', 20)->nullable();
            $t->foreignId('manager_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
        });
        Schema::table('warehouses', function (Blueprint $t) {
            $t->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
        });
        Schema::create('warehouse_stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $t->integer('quantity')->default(0);
            $t->timestamps();
            $t->unique(['warehouse_id', 'product_id']);
        });
        Schema::table('product_serials', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->nullable()->after('product_id')->constrained('warehouses')->nullOnDelete();
        });
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->nullable()->after('product_id')->constrained('warehouses')->nullOnDelete();
        });
        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('transfer_number', 30)->unique();
            $t->foreignId('from_warehouse_id')->constrained('warehouses');
            $t->foreignId('to_warehouse_id')->constrained('warehouses');
            $t->enum('transfer_type', ['warehouse', 'branch']);
            $t->enum('status', ['requested', 'approved', 'rejected', 'dispatched', 'received', 'cancelled'])->default('requested');
            $t->text('notes')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->foreignId('dispatched_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('dispatched_at')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->unsignedInteger('quantity');
            $t->json('serial_ids')->nullable();
            $t->timestamps();
        });

        // Rows 90, 91, 95: part-request justification, photos, purchase escalation
        Schema::table('service_request_product_request_parts', function (Blueprint $t) {
            $t->text('justification')->nullable()->after('reason');
            $t->json('request_photos')->nullable()->after('justification');
            $t->foreignId('warehouse_id')->nullable()->after('part_id')->constrained('warehouses')->nullOnDelete();
        });
        Schema::create('purchase_requests', function (Blueprint $t) {
            $t->id();
            $t->string('pr_number', 30)->unique();
            $t->foreignId('product_id')->constrained('products');
            $t->unsignedInteger('quantity');
            $t->foreignId('request_part_id')->nullable()->constrained('service_request_product_request_parts')->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->enum('priority', ['normal', 'urgent'])->default('normal');
            $t->enum('status', ['open', 'ordered', 'received', 'cancelled'])->default('open');
            $t->text('reason')->nullable();
            $t->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $t->foreignId('vendor_purchase_order_id')->nullable()->constrained('vendor_purchase_orders')->nullOnDelete();
            $t->date('expected_date')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('handled_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('ordered_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });

        // Rows 75, 76, 78: pickup proof and walk-in cases
        Schema::table('service_request_product_pickups', function (Blueprint $t) {
            $t->json('pickup_photos')->nullable()->after('reason');
            $t->text('condition_notes')->nullable()->after('pickup_photos');
            $t->string('accessories', 500)->nullable()->after('condition_notes');
            $t->boolean('walk_in')->default(false)->after('accessories');
            $t->string('slip_number', 30)->nullable()->after('walk_in');
        });

        // Rows 135-137, 141-143: delivery proof, failed attempts, reschedule, return approval
        Schema::table('orders', function (Blueprint $t) {
            $t->json('delivery_photos')->nullable()->after('otp_verified_at');
            $t->string('delivery_signature')->nullable()->after('delivery_photos');
            $t->string('received_by_name', 150)->nullable()->after('delivery_signature');
            $t->string('delivery_confirmation', 20)->nullable()->after('received_by_name'); // otp | admin_note
        });
        Schema::create('order_delivery_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('source', 10)->default('web'); // app | web
            $t->timestamp('attempted_at');
            $t->string('reason', 60);
            $t->text('notes')->nullable();
            $t->json('photos')->nullable();
            $t->enum('status', ['open', 'rescheduled', 'return_requested', 'return_approved', 'return_rejected'])->default('open');
            $t->date('rescheduled_to')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamps();
        });

        // Row 155: barcode per AMC device
        Schema::table('amc_products', function (Blueprint $t) {
            $t->string('barcode', 40)->nullable()->unique()->after('sku');
        });

        // Rows 163, 193: AMC and renewal invoices use the (so far unused) invoices table
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('amc_id')->nullable()->after('order_id')->constrained('amcs')->nullOnDelete();
        });

        // Rows 196, 197: customer credit period
        Schema::table('customers', function (Blueprint $t) {
            $t->unsignedSmallInteger('credit_days')->nullable()->after('customer_type');
            $t->decimal('credit_limit', 12, 2)->nullable()->after('credit_days');
        });
        Schema::create('customer_credit_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->unsignedSmallInteger('credit_days');
            $t->decimal('credit_limit', 12, 2);
            $t->string('reason', 1000)->nullable();
            $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $t->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
        });

        // Rows 198, 199, 234: GST on vendor bills (input tax)
        Schema::table('vendor_purchase_orders', function (Blueprint $t) {
            $t->decimal('taxable_amount', 12, 2)->nullable()->after('po_amount');
            $t->decimal('tax_amount', 12, 2)->nullable()->after('taxable_amount');
            $t->string('vendor_gstin', 20)->nullable()->after('tax_amount');
        });

        // Rows 202, 203: company assets
        Schema::create('company_assets', function (Blueprint $t) {
            $t->id();
            $t->string('asset_code', 30)->unique();
            $t->string('name');
            $t->string('category', 40);
            $t->string('serial_number', 100)->nullable();
            $t->date('purchase_date');
            $t->decimal('purchase_cost', 12, 2);
            $t->decimal('salvage_value', 12, 2)->default(0);
            $t->enum('depreciation_method', ['slm', 'wdv'])->default('slm');
            $t->unsignedTinyInteger('useful_life_years')->nullable();
            $t->decimal('wdv_rate', 5, 2)->nullable();
            $t->string('vendor_name')->nullable();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('assigned_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->enum('status', ['in_use', 'in_store', 'under_repair', 'disposed'])->default('in_use');
            $t->date('disposed_on')->nullable();
            $t->decimal('disposal_value', 12, 2)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });

        // Row 217: sales-to-operations handover
        Schema::create('sales_handovers', function (Blueprint $t) {
            $t->id();
            $t->string('handover_number', 30)->unique();
            $t->foreignId('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->foreignId('sales_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('ops_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('handover_type', 20); // amc | product | service
            $t->text('scope')->nullable();
            $t->text('customer_expectations')->nullable();
            $t->date('target_date')->nullable();
            $t->json('checklist')->nullable();
            $t->enum('status', ['pending', 'acknowledged', 'in_progress', 'completed', 'cancelled'])->default('pending');
            $t->string('ops_reference', 100)->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('ops_notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });

        // Row 172: quotation raised from a remote-support case
        Schema::table('quotations', function (Blueprint $t) {
            $t->foreignId('service_request_id')->nullable()->after('audit_assignment_id')->constrained('service_requests')->nullOnDelete();
        });

        // Row 227: staff penalties
        Schema::create('staff_penalties', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->date('penalty_date');
            $t->string('reason_type', 30);
            $t->foreignId('service_request_id')->nullable()->constrained('service_requests')->nullOnDelete();
            $t->foreignId('complaint_id')->nullable()->constrained('customer_complaints')->nullOnDelete();
            $t->decimal('amount', 10, 2);
            $t->enum('status', ['applied', 'waived'])->default('applied');
            $t->string('notes', 1000)->nullable();
            $t->string('waive_reason', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('waived_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('waived_at')->nullable();
            $t->timestamps();
        });

        // Existing stock: everything sits in the product's own warehouse (or the default one).
        $default = DB::table('warehouses')->where('default_warehouse', 'yes')->value('id') ?? DB::table('warehouses')->min('id');
        if ($default) {
            $branch = DB::table('branches')->insertGetId([
                'code' => 'BR-HO', 'name' => 'Head Office', 'city' => DB::table('warehouses')->where('id', $default)->value('city'),
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('warehouses')->whereNull('branch_id')->update(['branch_id' => $branch]);
            foreach (DB::table('products')->whereNull('deleted_at')->get(['id', 'warehouse_id', 'stock_quantity']) as $p) {
                $wh = $p->warehouse_id && DB::table('warehouses')->where('id', $p->warehouse_id)->exists() ? $p->warehouse_id : $default;
                DB::table('warehouse_stocks')->insert(['warehouse_id' => $wh, 'product_id' => $p->id, 'quantity' => max(0, (int) $p->stock_quantity), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('product_serials')->where('product_id', $p->id)->whereNull('warehouse_id')->update(['warehouse_id' => $wh]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_penalties');
        Schema::table('quotations', fn (Blueprint $t) => $t->dropConstrainedForeignId('service_request_id'));
        Schema::dropIfExists('sales_handovers');
        Schema::dropIfExists('company_assets');
        Schema::table('vendor_purchase_orders', fn (Blueprint $t) => $t->dropColumn(['taxable_amount', 'tax_amount', 'vendor_gstin']));
        Schema::dropIfExists('customer_credit_requests');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['credit_days', 'credit_limit']));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('amc_id'));
        Schema::table('amc_products', fn (Blueprint $t) => $t->dropColumn('barcode'));
        Schema::dropIfExists('order_delivery_attempts');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['delivery_photos', 'delivery_signature', 'received_by_name', 'delivery_confirmation']));
        Schema::table('service_request_product_pickups', fn (Blueprint $t) => $t->dropColumn(['pickup_photos', 'condition_notes', 'accessories', 'walk_in', 'slip_number']));
        Schema::dropIfExists('purchase_requests');
        Schema::table('service_request_product_request_parts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warehouse_id');
            $t->dropColumn(['justification', 'request_photos']);
        });
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
        Schema::table('product_serials', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
        Schema::dropIfExists('warehouse_stocks');
        Schema::table('warehouses', fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        Schema::dropIfExists('branches');
        Schema::dropIfExists('access_denials');
        Schema::dropIfExists('alert_logs');
        Schema::dropIfExists('staff_locations');
    }
};
