<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Customer App checklist: installation charges, booking preferences, enquiries, AMC change requests, chat, disclaimers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_products', function (Blueprint $t) {
            $t->decimal('installation_charge', 10, 2)->default(0)->after('with_installation');
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->decimal('installation_charges', 15, 2)->default(0)->after('shipping_charges');
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE order_payments MODIFY payment_method ENUM('online','cod','cheque','bank_transfer','credit') NULL");
        }

        Schema::table('customers', function (Blueprint $t) {
            $t->string('account_type', 20)->default('individual')->after('customer_type');
        });
        Schema::table('service_requests', function (Blueprint $t) {
            $t->string('preferred_time', 30)->nullable()->after('preferred_start_date');
            $t->string('visit_mode', 10)->nullable()->after('preferred_time');
        });
        Schema::table('service_request_products', function (Blueprint $t) {
            $t->json('videos')->nullable()->after('images');
        });

        Schema::create('customer_disclaimers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->string('type', 40);
            $t->unsignedBigInteger('context_id')->nullable();
            $t->string('version', 20);
            $t->string('ip', 45)->nullable();
            $t->timestamp('accepted_at');
            $t->index(['customer_id', 'type']);
        });

        Schema::create('customer_enquiries', function (Blueprint $t) {
            $t->id();
            $t->string('enquiry_number', 30)->unique();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $t->unsignedBigInteger('customer_address_id')->nullable();
            $t->string('type', 30);
            $t->string('subject');
            $t->text('details');
            $t->string('budget', 100)->nullable();
            $t->date('preferred_date')->nullable();
            $t->string('preferred_time', 30)->nullable();
            $t->unsignedSmallInteger('duration_months')->nullable();
            $t->unsignedSmallInteger('device_count')->nullable();
            $t->json('attachments')->nullable();
            $t->string('status', 20)->default('new');
            $t->string('converted_type', 20)->nullable();
            $t->unsignedBigInteger('converted_id')->nullable();
            $t->text('staff_note')->nullable();
            $t->timestamps();
        });

        Schema::create('amc_change_requests', function (Blueprint $t) {
            $t->id();
            $t->string('request_number', 30)->unique();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->foreignId('amc_id')->constrained('amcs')->cascadeOnDelete();
            $t->string('type', 20); // add_device | upgrade | extension
            $t->foreignId('amc_plan_id')->nullable()->constrained('amc_plans')->nullOnDelete();
            $t->json('device')->nullable();
            $t->text('customer_note')->nullable();
            $t->string('status', 20)->default('requested'); // requested | quoted | applied | rejected | declined
            $t->decimal('quoted_amount', 12, 2)->nullable();
            $t->text('staff_note')->nullable();
            $t->foreignId('quoted_by')->nullable()->constrained('staff')->nullOnDelete();
            $t->timestamp('quoted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->unsignedBigInteger('result_amc_id')->nullable();
            $t->timestamps();
        });

        Schema::create('support_chats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->string('type', 20)->default('support'); // support | technician
            $t->foreignId('service_request_id')->nullable()->constrained('service_requests')->cascadeOnDelete();
            $t->string('subject')->nullable();
            $t->string('status', 10)->default('open');
            $t->timestamp('last_message_at')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'type']);
        });
        Schema::create('support_chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('support_chat_id')->constrained('support_chats')->cascadeOnDelete();
            $t->string('sender_type', 10); // customer | staff
            $t->unsignedBigInteger('sender_id');
            $t->text('message');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['support_chat_messages', 'support_chats', 'amc_change_requests', 'customer_enquiries', 'customer_disclaimers'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('service_request_products', fn (Blueprint $t) => $t->dropColumn('videos'));
        Schema::table('service_requests', fn (Blueprint $t) => $t->dropColumn(['preferred_time', 'visit_mode']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('account_type'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('installation_charges'));
        Schema::table('ecommerce_products', fn (Blueprint $t) => $t->dropColumn('installation_charge'));
    }
};
