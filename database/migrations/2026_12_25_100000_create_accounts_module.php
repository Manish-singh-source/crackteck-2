<?php

use App\Support\PanelPermission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accounts module. Orders, service bills, AMCs, quotation invoices, vendor bills and staff claims stay in
 * their own tables (Accounts reads them live, so nothing is duplicated). These additions only hold what
 * had no home: branch of a record, payment history, handover checks, approvals and opening balances.
 */
return new class extends Migration
{
    /** Roles that already hold the old permission receive the matching new one. */
    private const CARRY_OVER = [
        'Transactions List' => ['Accounts Dashboard View', 'Accounts Reports List'],
        'Payments List' => ['Accounts Dashboard View', 'Accounts Receipts List', 'Accounts Receipts View', 'Accounts Outstanding List'],
        'Payments Create' => ['Accounts Receipts Create', 'Accounts Invoices Record Payment'],
        'Cash Received Edit' => ['Accounts Receipts List', 'Accounts Receipts View', 'Accounts Receipts Handover'],
        'Sales List' => ['Accounts Invoices List', 'Accounts Invoices View'],
        'Sales Create' => ['Accounts Invoices Create'],
        'Sales Download' => ['Accounts Invoices Download'],
        'Pay To Vendors List' => ['Accounts Purchases List', 'Accounts Purchases View'],
        'Pay To Vendors Create' => ['Accounts Purchases Create'],
        'Pay To Vendors Edit' => ['Accounts Purchases Pay'],
        'Expenses List' => ['Accounts Expenses List', 'Accounts Expenses View'],
        'Expenses Create' => ['Accounts Expenses Create'],
        'Expenses Approve' => ['Accounts Expenses Approve', 'Accounts Expenses Pay'],
    ];

    public function up(): void
    {
        Schema::table('staff', function (Blueprint $t) {
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
        });

        // One row per financial record that needs extra details (branch, collector, approval, dispute...).
        Schema::create('account_records', function (Blueprint $t) {
            $t->id();
            $t->string('record_type', 30);
            $t->unsignedBigInteger('record_id');
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('source', 20)->nullable();
            $t->string('category', 50)->nullable();
            $t->string('state', 20)->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
            $t->unique(['record_type', 'record_id']);
        });

        // Money received or paid that has no payment table of its own.
        Schema::create('account_payments', function (Blueprint $t) {
            $t->id();
            $t->string('txn_number', 40)->unique();
            $t->enum('direction', ['in', 'out']);
            $t->string('record_type', 30);
            $t->unsignedBigInteger('record_id');
            $t->decimal('amount', 15, 2);
            $t->string('mode', 20);
            $t->string('reference', 100)->nullable();
            $t->date('paid_on');
            $t->foreignId('employee_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('remarks', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
            $t->index(['record_type', 'record_id']);
            $t->index('paid_on');
        });

        Schema::create('account_opening_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->unique()->constrained('branches')->cascadeOnDelete();
            $t->decimal('cash', 15, 2)->default(0);
            $t->decimal('bank', 15, 2)->default(0);
            $t->foreignId('updated_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('vendor_bill_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_purchase_order_id')->constrained('vendor_purchase_orders')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $t->string('description');
            $t->decimal('quantity', 12, 2);
            $t->decimal('unit_price', 15, 2);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('line_total', 15, 2);
            $t->timestamps();
        });

        Schema::table('invoice_items', function (Blueprint $t) {
            $t->string('unit', 20)->nullable();
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
        });

        // Existing company expenses were entered after being paid, so they stay approved and paid.
        Schema::table('company_expenses', function (Blueprint $t) {
            $t->enum('approval_status', ['draft', 'pending', 'approved', 'rejected'])->default('approved');
            $t->enum('payment_status', ['unpaid', 'paid'])->default('paid');
            $t->string('attachment')->nullable();
        });

        // Cash a salesperson collects against a sales (quotation) invoice.
        Schema::table('cash_received', function (Blueprint $t) {
            $t->foreignId('quotation_invoice_id')->nullable()->constrained('quotation_invoices')->nullOnDelete();
        });

        $this->seedPermissions();
    }

    private function seedPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $new = collect(PanelPermission::names())->filter(fn ($n) => str_starts_with($n, 'Accounts '))->values();
        foreach ($new as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $held = $role->permissions->pluck('name')->all();
            $give = $role->name === 'Admin' ? $new->all()
                : collect(self::CARRY_OVER)->only($held)->flatten()->unique()->intersect($new)->values()->all();
            if ($give) {
                $role->givePermissionTo($give);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'like', 'Accounts %')->delete();
        Schema::table('cash_received', fn (Blueprint $t) => $t->dropConstrainedForeignId('quotation_invoice_id'));
        Schema::table('company_expenses', fn (Blueprint $t) => $t->dropColumn(['approval_status', 'payment_status', 'attachment']));
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn(['unit', 'discount_amount', 'tax_amount']));
        Schema::dropIfExists('vendor_bill_items');
        Schema::dropIfExists('account_opening_balances');
        Schema::dropIfExists('account_payments');
        Schema::dropIfExists('account_records');
        Schema::table('staff', fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
