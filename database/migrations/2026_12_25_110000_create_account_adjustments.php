<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Customer refunds and purchase returns: requested first, counted only after approval (and payment). */
return new class extends Migration
{
    private const PERMISSIONS = ['Accounts Invoices Refund', 'Accounts Invoices Approve Refund'];

    public function up(): void
    {
        Schema::create('account_adjustments', function (Blueprint $t) {
            $t->id();
            $t->enum('kind', ['refund', 'purchase_return']);
            $t->string('record_type', 30);
            $t->unsignedBigInteger('record_id');
            $t->decimal('amount', 15, 2);
            $t->string('reason', 500);
            $t->enum('status', ['pending', 'approved', 'rejected', 'paid'])->default('pending');
            $t->string('mode', 20)->nullable();
            $t->string('reference', 100)->nullable();
            $t->date('paid_on')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamps();
            $t->index(['record_type', 'record_id']);
        });

        // Serial numbers issued with a CRM invoice.
        Schema::table('invoice_items', fn (Blueprint $t) => $t->json('serial_ids')->nullable());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn('serial_ids'));
        Schema::dropIfExists('account_adjustments');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
