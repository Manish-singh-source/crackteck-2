<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouse Module (Warehouse_Module.md): purchase orders, GRN with rejected goods, stock adjustments
 * with approval, engineer stock, damaged stock, partial transfers and serial purchase / warranty data.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 2. Product catalogue
        Schema::table('products', function (Blueprint $t) {
            $t->string('unit', 20)->default('Piece')->after('model_no');
            $t->string('product_type', 20)->default('non_serialized')->after('unit');
            $t->unsignedInteger('min_stock_alert')->nullable()->after('product_type');
        });
        DB::table('products')->whereIn('id', DB::table('product_serials')->select('product_id'))->update(['product_type' => 'serialized']);

        // 3. Purchases. A direct purchase is a vendor bill (vendor_purchase_orders), so Accounts sees it.
        Schema::table('vendor_purchase_orders', fn (Blueprint $t) => $t->string('remarks', 1000)->nullable());
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('po_number', 30)->unique();
            $t->foreignId('vendor_id')->constrained('vendors');
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->date('po_date');
            $t->date('expected_date')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('tax_amount', 14, 2)->default(0);
            $t->decimal('total_amount', 14, 2)->default(0);
            $t->string('remarks', 1000)->nullable();
            $t->string('close_reason', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->unsignedInteger('quantity');
            $t->decimal('rate', 12, 2);
            $t->decimal('gst_rate', 5, 2)->default(0);
            $t->decimal('tax_amount', 14, 2)->default(0);
            $t->decimal('line_total', 14, 2)->default(0);
            $t->timestamps();
        });

        // 4. GRN
        Schema::table('stock_receipts', function (Blueprint $t) {
            $t->foreignId('purchase_order_id')->nullable()->after('vendor_purchase_order_id')->constrained('purchase_orders');
            $t->foreignId('vendor_id')->nullable()->after('purchase_order_id')->constrained('vendors');
            $t->foreignId('warehouse_id')->nullable()->after('vendor_id')->constrained('warehouses');
            $t->string('status', 20)->default('submitted')->after('warehouse_id')->index();
            $t->string('attachment')->nullable()->after('notes');
        });
        Schema::table('stock_receipt_items', function (Blueprint $t) {
            // "quantity" stays the accepted quantity.
            $t->unsignedInteger('ordered_quantity')->nullable()->after('product_id');
            $t->unsignedInteger('received_quantity')->default(0)->after('ordered_quantity');
            $t->unsignedInteger('damaged_quantity')->default(0)->after('quantity');
            $t->json('damaged_serials')->nullable()->after('serials');
            $t->boolean('auto_serials')->default(false)->after('damaged_serials');
            $t->string('damage_reason', 500)->nullable()->after('auto_serials');
        });
        DB::table('stock_receipt_items')->update(['received_quantity' => DB::raw('quantity')]);
        foreach (DB::table('stock_receipts')->whereNotNull('vendor_purchase_order_id')->get(['id', 'vendor_purchase_order_id']) as $r) {
            DB::table('stock_receipts')->where('id', $r->id)->update(['vendor_id' => DB::table('vendor_purchase_orders')->where('id', $r->vendor_purchase_order_id)->value('vendor_id')]);
        }

        // 5. Stock adjustments
        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('adjustment_number', 30)->unique();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->string('type', 10); // increase | decrease
            $t->unsignedInteger('quantity');
            $t->string('reason', 100);
            $t->string('remarks', 1000)->nullable();
            $t->json('serials')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
        });

        // 7. Transfers: engineers as a location, partial receipts, discrepancies
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->unsignedBigInteger('from_warehouse_id')->nullable()->change();
            $t->unsignedBigInteger('to_warehouse_id')->nullable()->change();
            $t->string('transfer_type', 20)->change();
            $t->string('status', 20)->default('requested')->change();
            $t->foreignId('from_engineer_id')->nullable()->after('to_warehouse_id')->constrained('staff');
            $t->foreignId('to_engineer_id')->nullable()->after('from_engineer_id')->constrained('staff');
            $t->date('transfer_date')->nullable()->after('transfer_type');
            $t->string('discrepancy_note', 500)->nullable()->after('received_at');
        });
        DB::table('stock_transfers')->update(['transfer_date' => DB::raw('DATE(created_at)')]);
        Schema::table('stock_transfer_items', function (Blueprint $t) {
            $t->unsignedInteger('received_quantity')->default(0)->after('quantity');
            $t->unsignedInteger('damaged_quantity')->default(0)->after('received_quantity');
            $t->unsignedInteger('missing_quantity')->default(0)->after('damaged_quantity');
        });
        DB::table('stock_transfer_items')->whereIn('stock_transfer_id', DB::table('stock_transfers')->where('status', 'received')->select('id'))
            ->update(['received_quantity' => DB::raw('quantity')]);

        // 8. Engineer stock: one row per issue, with the running figures; the log holds every step
        Schema::create('engineer_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('issue_number', 30)->unique();
            $t->foreignId('engineer_id')->constrained('staff');
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->foreignId('request_part_id')->nullable()->constrained('service_request_product_request_parts')->nullOnDelete();
            $t->foreignId('stock_transfer_id')->nullable()->constrained('stock_transfers')->nullOnDelete();
            $t->unsignedInteger('issued_quantity');
            $t->unsignedInteger('consumed_quantity')->default(0);
            $t->unsignedInteger('returned_quantity')->default(0);
            $t->unsignedInteger('transferred_quantity')->default(0);
            $t->date('issue_date');
            $t->string('remarks', 1000)->nullable();
            $t->foreignId('issued_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
            $t->index(['engineer_id', 'product_id']);
        });
        Schema::create('engineer_stock_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('engineer_stock_id')->constrained('engineer_stocks')->cascadeOnDelete();
            $t->string('type', 20); // issue | consume | return | transfer
            $t->string('status', 20)->default('done')->index(); // returns: pending -> done | rejected
            $t->unsignedInteger('quantity');
            $t->json('serial_ids')->nullable();
            $t->foreignId('service_request_id')->nullable()->constrained('service_requests')->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->unsignedInteger('damaged_quantity')->default(0);
            $t->string('remarks', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('verified_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        // 9. Serial numbers: where the unit is, who supplied it, the vendor warranty
        Schema::table('product_serials', function (Blueprint $t) {
            $t->string('status', 20)->default('active')->change();
            $t->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $t->foreignId('stock_receipt_id')->nullable()->constrained('stock_receipts')->nullOnDelete();
            $t->foreignId('engineer_stock_id')->nullable()->constrained('engineer_stocks')->nullOnDelete();
            $t->date('purchase_date')->nullable();
            $t->date('warranty_start_date')->nullable();
            $t->date('warranty_end_date')->nullable();
        });
        foreach (DB::table('stock_receipt_items as i')->join('stock_receipts as r', 'r.id', '=', 'i.stock_receipt_id')->whereNotNull('i.serials')->get(['r.id', 'r.vendor_id', 'r.received_at', 'i.serials']) as $row) {
            DB::table('product_serials')->whereIn('auto_generated_serial', json_decode($row->serials, true) ?: [])
                ->update(['vendor_id' => $row->vendor_id, 'stock_receipt_id' => $row->id, 'purchase_date' => substr($row->received_at, 0, 10)]);
        }

        // 10. Damaged stock
        Schema::create('damaged_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('damage_number', 30)->unique();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('product_serial_id')->nullable()->constrained('product_serials')->nullOnDelete();
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $t->unsignedInteger('quantity');
            $t->string('source', 20); // warehouse | grn | engineer | transfer
            $t->string('source_ref', 40)->nullable();
            $t->string('reason', 500);
            $t->date('damage_date');
            $t->json('photos')->nullable();
            $t->string('remarks', 1000)->nullable();
            $t->string('status', 20)->default('damaged')->index();
            $t->string('claim_reference', 100)->nullable();
            $t->foreignId('reported_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('scrap_requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('damaged_stock_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('damaged_stock_id')->constrained('damaged_stocks')->cascadeOnDelete();
            $t->string('status', 20);
            $t->string('note', 1000)->nullable();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('scrap_items', fn (Blueprint $t) => $t->foreignId('damaged_stock_id')->nullable()->constrained('damaged_stocks')->nullOnDelete());

        $this->backfillEngineerStock();
    }

    /** Parts issued before this module that the engineer has not used up are engineer-held stock. */
    private function backfillEngineerStock(): void
    {
        $parts = DB::table('service_request_product_request_parts as p')->join('staff as s', 's.id', '=', 'p.engineer_id')->join('products as x', 'x.id', '=', 'p.part_id')
            ->whereNotNull('p.issued_at')->whereNull('p.deleted_at')->orderBy('p.id')->get(['p.*']);
        foreach ($parts as $n => $p) {
            $qty = max(1, (int) $p->requested_quantity);
            $used = min($qty, (int) $p->used_quantity);
            $id = DB::table('engineer_stocks')->insertGetId([
                'issue_number' => 'ISS-OLD-'.str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT), 'engineer_id' => $p->engineer_id, 'product_id' => $p->part_id, 'warehouse_id' => $p->warehouse_id,
                'request_part_id' => $p->id, 'issued_quantity' => $qty, 'consumed_quantity' => $used, 'issue_date' => substr($p->issued_at, 0, 10),
                'remarks' => 'Issued on spare part request #'.$p->id, 'issued_by' => DB::table('staff')->where('id', $p->issued_by)->value('id'), 'created_at' => $p->issued_at, 'updated_at' => now(),
            ]);
            $serials = array_column(json_decode($p->issued_serials ?? '[]', true) ?: [], 'id');
            $case = DB::table('service_requests')->where('id', $p->request_id)->value('id');
            $log = fn ($type, $q, $ids, $at) => DB::table('engineer_stock_logs')->insert(['engineer_stock_id' => $id, 'type' => $type, 'status' => 'done', 'quantity' => $q, 'serial_ids' => $ids ? json_encode($ids) : null, 'service_request_id' => $case, 'warehouse_id' => $p->warehouse_id, 'created_at' => $at, 'updated_at' => $at]);
            $log('issue', $qty, $serials, $p->issued_at);
            if ($used) {
                $log('consume', $used, array_slice($serials, 0, $used), $p->used_at ?? $p->issued_at);
            }
            foreach ($serials as $i => $sid) {
                DB::table('product_serials')->where('id', $sid)->where('status', 'sold')->update(['status' => $i < $used ? 'used' : 'with_engineer', 'engineer_stock_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        DB::table('product_serials')->whereIn('status', ['with_engineer', 'used'])->update(['status' => 'sold']);
        DB::table('product_serials')->whereNotIn('status', ['inactive', 'active', 'sold', 'scrap'])->update(['status' => 'inactive']);
        Schema::table('scrap_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('damaged_stock_id'));
        Schema::dropIfExists('damaged_stock_logs');
        Schema::dropIfExists('damaged_stocks');
        Schema::table('product_serials', function (Blueprint $t) {
            $t->dropConstrainedForeignId('vendor_id');
            $t->dropConstrainedForeignId('stock_receipt_id');
            $t->dropConstrainedForeignId('engineer_stock_id');
            $t->dropColumn(['purchase_date', 'warranty_start_date', 'warranty_end_date']);
            $t->enum('status', ['inactive', 'active', 'sold', 'scrap'])->default('active')->change();
        });
        Schema::dropIfExists('engineer_stock_logs');
        Schema::dropIfExists('engineer_stocks');
        Schema::table('stock_transfer_items', fn (Blueprint $t) => $t->dropColumn(['received_quantity', 'damaged_quantity', 'missing_quantity']));
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('from_engineer_id');
            $t->dropConstrainedForeignId('to_engineer_id');
            $t->dropColumn(['transfer_date', 'discrepancy_note']);
        });
        Schema::dropIfExists('stock_adjustments');
        Schema::table('stock_receipt_items', fn (Blueprint $t) => $t->dropColumn(['ordered_quantity', 'received_quantity', 'damaged_quantity', 'damaged_serials', 'auto_serials', 'damage_reason']));
        Schema::table('stock_receipts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('purchase_order_id');
            $t->dropConstrainedForeignId('vendor_id');
            $t->dropConstrainedForeignId('warehouse_id');
            $t->dropColumn(['status', 'attachment']);
        });
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::table('vendor_purchase_orders', fn (Blueprint $t) => $t->dropColumn('remarks'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['unit', 'product_type', 'min_stock_alert']));
    }
};
