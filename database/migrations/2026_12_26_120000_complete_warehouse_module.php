<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouse Module, pages 22-44: SRB serial numbers, racks per unit, invoice allocation, deliveries and
 * installations checked by scan, engineer handover with OTP, customer returns with inspection.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Product master and minimum stock
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('manufacturer_serial_required')->default(false)->after('product_type');
            $t->unsignedInteger('reorder_quantity')->nullable()->after('min_stock_alert');
            $t->string('warranty_type', 20)->nullable();
            $t->unsignedSmallInteger('warranty_duration')->nullable();
            $t->string('warranty_unit', 10)->nullable();
        });
        Schema::table('vendors', fn (Blueprint $t) => $t->string('remarks', 1000)->nullable());
        Schema::create('warehouse_counters', function (Blueprint $t) {
            $t->string('name', 30)->primary();
            $t->unsignedBigInteger('value')->default(0);
        });
        DB::table('warehouse_counters')->insert(['name' => 'srb_serial', 'value' => 0]);

        // Racks
        Schema::table('warehouse_racks', fn (Blueprint $t) => $t->string('status', 10)->default('active'));
        Schema::table('warehouse_stocks', function (Blueprint $t) {
            $t->foreignId('warehouse_rack_id')->nullable()->constrained('warehouse_racks')->nullOnDelete();
            $t->unsignedInteger('min_stock')->nullable();
        });
        Schema::table('product_serials', fn (Blueprint $t) => $t->foreignId('warehouse_rack_id')->nullable()->constrained('warehouse_racks')->nullOnDelete());
        foreach (DB::table('products as p')->join('warehouse_racks as r', 'r.id', '=', 'p.warehouse_rack_id')->whereNull('r.deleted_at')->get(['p.id', 'p.product_type', 'r.id as rack', 'r.warehouse_id']) as $p) {
            DB::table('warehouse_stocks')->where(['product_id' => $p->id, 'warehouse_id' => $p->warehouse_id])->update(['warehouse_rack_id' => $p->rack]);
            DB::table('product_serials')->where(['product_id' => $p->id, 'warehouse_id' => $p->warehouse_id, 'status' => 'active'])->update(['warehouse_rack_id' => $p->rack]);
        }
        foreach (DB::table('warehouse_racks')->pluck('id') as $rack) {
            DB::table('warehouse_racks')->where('id', $rack)->update(['filled_quantity' => DB::table('product_serials')->where('warehouse_rack_id', $rack)->whereNull('deleted_at')->count()
                + (int) DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->where('s.warehouse_rack_id', $rack)->where('p.product_type', '!=', 'serialized')->sum('s.quantity')]);
        }

        // Purchases and GRN
        Schema::table('purchase_orders', function (Blueprint $t) {
            $t->string('payment_terms')->nullable()->after('expected_date');
            $t->decimal('discount_amount', 14, 2)->default(0)->after('subtotal');
        });
        Schema::table('purchase_order_items', fn (Blueprint $t) => $t->decimal('discount_amount', 14, 2)->default(0)->after('rate'));
        Schema::table('vendor_purchase_orders', function (Blueprint $t) {
            $t->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
        });
        foreach (DB::table('purchase_orders')->pluck('id', 'po_number') as $number => $id) {
            DB::table('vendor_purchase_orders')->where('po_number', $number)->update(['purchase_order_id' => $id]);
        }
        Schema::table('stock_receipts', fn (Blueprint $t) => $t->string('challan_number', 100)->nullable()->after('received_by'));
        Schema::table('stock_receipt_items', fn (Blueprint $t) => $t->unsignedInteger('short_quantity')->default(0)->after('damaged_quantity'));

        // Transfers
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->string('reason')->nullable()->after('transfer_date');
            $t->string('otp', 10)->nullable();
        });
        Schema::table('stock_transfer_items', fn (Blueprint $t) => $t->foreignId('warehouse_rack_id')->nullable()->constrained('warehouse_racks')->nullOnDelete());

        // Spare part requests
        Schema::table('service_request_product_request_parts', function (Blueprint $t) {
            $t->date('required_date')->nullable();
            $t->string('rejection_reason', 500)->nullable();
        });

        // Handover to an engineer: units are set aside, and leave stock once the engineer's OTP is confirmed
        Schema::create('engineer_handovers', function (Blueprint $t) {
            $t->id();
            $t->string('handover_number', 30)->unique();
            $t->foreignId('engineer_id')->constrained('staff');
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->foreignId('request_part_id')->nullable()->constrained('service_request_product_request_parts')->nullOnDelete();
            $t->unsignedInteger('quantity');
            $t->json('serial_ids')->nullable();
            $t->date('issue_date');
            $t->string('remarks', 1000)->nullable();
            $t->string('status', 20)->default('pending')->index(); // pending -> verified -> issued | cancelled
            $t->string('otp', 10)->nullable();
            $t->timestamp('otp_expires_at')->nullable();
            $t->unsignedTinyInteger('otp_attempts')->default(0);
            $t->timestamp('verified_at')->nullable();
            $t->string('verified_via', 10)->nullable(); // app | office
            $t->foreignId('engineer_stock_id')->nullable()->constrained('engineer_stocks')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });

        // Sales invoices: null | reserved | dispatched | delivered; legacy = stock was taken when the invoice was made
        Schema::table('invoices', fn (Blueprint $t) => $t->string('fulfilment', 20)->nullable()->index());
        Schema::table('invoice_items', fn (Blueprint $t) => $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete());
        DB::table('invoices')->where('invoice_type', 'manual')->whereNotIn('status', ['draft', 'cancelled'])
            ->whereIn('id', DB::table('invoice_items')->whereNotNull('product_id')->whereNull('deleted_at')->select('invoice_id'))->update(['fulfilment' => 'legacy']);

        Schema::create('stock_deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('delivery_number', 30)->unique();
            $t->foreignId('invoice_id')->constrained('invoices');
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->foreignId('delivery_person_id')->nullable()->constrained('staff')->nullOnDelete(); // empty = customer collects
            $t->string('address', 500)->nullable();
            $t->date('scheduled_date')->nullable();
            $t->string('payment_type', 20)->default('prepaid'); // prepaid | cod | credit
            $t->string('status', 20)->default('assigned')->index(); // assigned -> dispatched -> delivered | returned; cancelled
            $t->string('otp', 10)->nullable();
            $t->timestamp('otp_expires_at')->nullable();
            $t->unsignedTinyInteger('otp_attempts')->default(0);
            $t->timestamp('dispatched_at')->nullable();
            $t->foreignId('dispatched_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('delivered_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('confirmation', 20)->nullable(); // otp | office
            $t->string('confirmation_note', 500)->nullable();
            $t->string('received_by_name', 120)->nullable();
            $t->json('photos')->nullable();
            $t->string('close_reason', 500)->nullable();
            $t->string('remarks', 1000)->nullable();
            $t->foreignId('assigned_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('stock_delivery_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_delivery_id')->constrained('stock_deliveries')->cascadeOnDelete();
            $t->foreignId('invoice_item_id')->constrained('invoice_items');
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->unsignedInteger('quantity');
            $t->json('serial_ids')->nullable();
            $t->json('dispatch_scans')->nullable();
            $t->json('delivery_scans')->nullable();
            $t->timestamps();
        });

        Schema::create('installations', function (Blueprint $t) {
            $t->id();
            $t->string('installation_number', 30)->unique();
            $t->foreignId('product_serial_id')->constrained('product_serials');
            $t->foreignId('invoice_id')->nullable()->constrained('invoices');
            $t->foreignId('order_id')->nullable()->constrained('orders');
            $t->foreignId('service_request_id')->nullable()->constrained('service_requests')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->foreignId('engineer_id')->constrained('staff');
            $t->string('address', 500)->nullable();
            $t->date('scheduled_date')->nullable();
            $t->string('status', 20)->default('assigned')->index(); // assigned -> scanned -> completed; cancelled
            $t->timestamp('scanned_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('completed_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('remarks', 1000)->nullable();
            $t->json('photos')->nullable();
            $t->foreignId('assigned_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });

        // Customer returns wait in quarantine until they are inspected
        Schema::create('stock_returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_number', 30)->unique();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('product_serial_id')->nullable()->constrained('product_serials')->nullOnDelete();
            $t->unsignedInteger('quantity')->default(1);
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->foreignId('invoice_id')->nullable()->constrained('invoices');
            $t->foreignId('sales_return_id')->nullable()->constrained('sales_returns')->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('orders');
            $t->foreignId('return_order_id')->nullable()->constrained('return_orders')->nullOnDelete();
            $t->foreignId('service_request_id')->nullable()->constrained('service_requests')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->foreignId('engineer_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->date('return_date');
            $t->string('reason', 500);
            $t->string('remarks', 1000)->nullable();
            $t->json('photos')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('status', 20)->default('pending')->index(); // pending -> restocked | repair | warranty_claim | scrap
            $t->string('inspection_notes', 1000)->nullable();
            $t->json('inspection_photos')->nullable();
            $t->foreignId('inspected_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('inspected_at')->nullable();
            $t->foreignId('warehouse_rack_id')->nullable()->constrained('warehouse_racks')->nullOnDelete();
            $t->foreignId('damaged_stock_id')->nullable()->constrained('damaged_stocks')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('damaged_stocks', function (Blueprint $t) {
            $t->string('scrap_type', 30)->nullable()->after('claim_reference');
            $t->foreignId('warranty_claim_id')->nullable()->constrained('warranty_claims')->nullOnDelete();
        });
        Schema::table('scrap_items', function (Blueprint $t) {
            $t->string('scrap_type', 30)->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->decimal('loss_value', 14, 2)->nullable();
        });
        Schema::table('warranties', function (Blueprint $t) {
            $t->string('source', 20)->default('order')->change();
            $t->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $t->date('installed_on')->nullable();
            // A returned unit that is sold again gets a new warranty with the same serial number.
            $t->dropUnique('warranties_serial_number_unique');
            $t->index('serial_number');
        });

        // Units of website orders that are already with the customer
        foreach (DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.status', 'delivered')->get(['i.product_serial_id', 'i.product_serial_ids']) as $i) {
            $ids = array_filter([...(json_decode($i->product_serial_ids ?? '[]', true) ?: []), $i->product_serial_id]);
            DB::table('product_serials')->whereIn('id', $ids ?: [0])->where('status', 'sold')->update(['status' => 'delivered']);
        }
    }

    public function down(): void
    {
        DB::table('product_serials')->where('status', 'reserved')->update(['status' => 'active']);
        DB::table('product_serials')->whereIn('status', ['dispatched', 'delivered', 'installed'])->update(['status' => 'sold']);
        DB::table('product_serials')->where('status', 'returned')->update(['status' => 'inactive']);
        DB::table('warranties')->whereNotIn('source', ['order', 'manual'])->update(['source' => 'manual']);
        Schema::table('warranties', function (Blueprint $t) {
            $t->enum('source', ['order', 'manual'])->default('order')->change();
            $t->dropConstrainedForeignId('invoice_id');
            $t->dropColumn('installed_on');
            $t->dropIndex(['serial_number']);
            $t->unique('serial_number');
        });
        Schema::table('scrap_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approved_by');
            $t->dropColumn(['scrap_type', 'loss_value']);
        });
        Schema::table('damaged_stocks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warranty_claim_id');
            $t->dropColumn('scrap_type');
        });
        foreach (['stock_returns', 'installations', 'stock_delivery_items', 'stock_deliveries', 'engineer_handovers', 'warehouse_counters'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('fulfilment'));
        Schema::table('service_request_product_request_parts', fn (Blueprint $t) => $t->dropColumn(['required_date', 'rejection_reason']));
        Schema::table('stock_transfer_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_rack_id'));
        Schema::table('stock_transfers', fn (Blueprint $t) => $t->dropColumn(['reason', 'otp']));
        Schema::table('stock_receipt_items', fn (Blueprint $t) => $t->dropColumn('short_quantity'));
        Schema::table('stock_receipts', fn (Blueprint $t) => $t->dropColumn('challan_number'));
        Schema::table('vendor_purchase_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('purchase_order_id');
            $t->dropConstrainedForeignId('warehouse_id');
        });
        Schema::table('purchase_order_items', fn (Blueprint $t) => $t->dropColumn('discount_amount'));
        Schema::table('purchase_orders', fn (Blueprint $t) => $t->dropColumn(['payment_terms', 'discount_amount']));
        Schema::table('product_serials', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_rack_id'));
        Schema::table('warehouse_stocks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warehouse_rack_id');
            $t->dropColumn('min_stock');
        });
        Schema::table('warehouse_racks', fn (Blueprint $t) => $t->dropColumn('status'));
        Schema::table('vendors', fn (Blueprint $t) => $t->dropColumn('remarks'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['manufacturer_serial_required', 'reorder_quantity', 'warranty_type', 'warranty_duration', 'warranty_unit']));
    }
};
