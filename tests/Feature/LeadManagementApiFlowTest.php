<?php

namespace Tests\Feature;

use App\Http\Middleware\JWTMiddleware;
use App\Http\Middleware\RecordCrmNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LeadManagementApiFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        $this->withoutMiddleware([
            JWTMiddleware::class,
            RecordCrmNotification::class,
        ]);

        Notification::fake();
        Queue::fake();

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('event')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->unsignedBigInteger('causer_id')->nullable();
            $table->text('properties')->nullable();
            $table->string('batch_uuid')->nullable();
            $table->timestamps();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('staff_code')->nullable();
            $table->string('staff_role')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('status')->nullable()->default('active');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('dob')->nullable();
            $table->string('gender')->nullable();
            $table->string('customer_type')->nullable();
            $table->string('source_type')->nullable();
            $table->boolean('is_lead')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_address_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('branch_name')->nullable();
            $table->string('address1')->nullable();
            $table->string('address2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->string('pincode')->nullable();
            $table->string('is_primary')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_company_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('company_name')->nullable();
            $table->string('industry_type')->nullable();
            $table->timestamps();
        });

        Schema::create('amc_plans', function (Blueprint $table) {
            $table->id();
            $table->string('plan_name')->nullable();
            $table->string('plan_code')->nullable();
            $table->integer('duration')->default(12);
            $table->integer('total_visits')->default(4);
            $table->decimal('total_cost', 10, 2)->default(5000);
            $table->string('support_type')->default('onsite');
            $table->string('status')->default('active');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('amcs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id')->nullable();
            $table->string('service_type')->nullable();
            $table->string('amc_type')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('customer_address_id')->nullable();
            $table->unsignedBigInteger('amc_plan_id')->nullable();
            $table->string('request_date')->nullable();
            $table->string('request_source')->nullable();
            $table->string('status')->nullable();
            $table->string('payment_status')->nullable();
            $table->integer('payment_amount')->nullable();
            $table->string('payment_currency')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('admin_viewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('amc_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('amc_id');
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('model_no')->nullable();
            $table->string('mac_address')->nullable();
            $table->string('sku')->nullable();
            $table->string('hsn')->nullable();
            $table->string('purchase_date')->nullable();
            $table->string('brand')->nullable();
            $table->text('images')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('amc_schedule_meetings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('amc_id')->nullable();
            $table->unsignedBigInteger('service_request_id')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->text('report')->nullable();
            $table->integer('visits_count')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('amc_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->unsignedBigInteger('customer_address_id')->nullable();
            $table->string('lead_number')->nullable();
            $table->string('designation')->nullable();
            $table->string('source')->nullable();
            $table->string('requirement_type')->nullable();
            $table->string('budget_range')->nullable();
            $table->decimal('estimated_value', 10, 2)->nullable();
            $table->string('urgency')->nullable();
            $table->string('status')->default('new');
            $table->text('notes')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('field_executive_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->date('scheduled_date')->nullable();
            $table->string('location')->nullable();
            $table->string('client_contact')->nullable();
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('audit_assignment_id');
            $table->string('device_type');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('os_version')->nullable();
            $table->date('purchase_date')->nullable();
            $table->text('existing_issues')->nullable();
            $table->string('physical_condition')->default('good');
            $table->text('installed_software')->nullable();
            $table->string('photo_url')->nullable();
            $table->decimal('amc_suggested_price', 10, 2)->nullable();
            $table->string('warranty_status')->default('unknown');
            $table->string('warranty_type')->default('none');
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_expiry_date')->nullable();
            $table->string('warranty_provider')->nullable();
            $table->string('warranty_ref_number')->nullable();
            $table->timestamps();
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('audit_assignment_id')->nullable();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('quote_id')->nullable();
            $table->string('quote_number')->nullable();
            $table->date('quote_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->integer('total_items')->default(0);
            $table->string('currency')->default('INR');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status')->default('draft');
            $table->text('terms_conditions')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('quote_document_path')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_id');
            $table->unsignedBigInteger('audit_device_id')->nullable();
            $table->string('sku')->nullable();
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount_per_unit', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->integer('sort_order')->default(0);
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('device_type')->nullable();
            $table->string('model_no')->nullable();
            $table->string('hsn')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('os_version')->nullable();
            $table->date('purchase_date')->nullable();
            $table->string('brand')->nullable();
            $table->text('description')->nullable();
            $table->text('images')->nullable();
            $table->text('existing_issues')->nullable();
            $table->string('amc_category')->nullable();
            $table->string('warranty_status')->nullable();
            $table->string('warranty_type')->nullable();
            $table->date('warranty_start_date')->nullable();
            $table->date('warranty_expiry_date')->nullable();
            $table->string('warranty_provider')->nullable();
            $table->string('warranty_ref_number')->nullable();
            $table->string('barcode_value')->nullable();
            $table->string('barcode_image_url')->nullable();
            $table->string('barcode_type')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_amc_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_id');
            $table->unsignedBigInteger('amc_plan_id')->nullable();
            $table->integer('plan_duration')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->date('plan_start_date')->nullable();
            $table->date('plan_end_date')->nullable();
            $table->string('priority_level')->nullable();
            $table->text('additional_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_id');
            $table->string('sender_type');
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('sender_name')->nullable();
            $table->text('message');
            $table->timestamps();
        });

        DB::table('staff')->insert([
            [
                'id'         => 10,
                'staff_code' => 'EMP-SP-10',
                'staff_role' => 'sales_person',
                'first_name' => 'Rohan',
                'last_name'  => 'Sales',
                'phone'      => '9000000010',
                'email'      => 'sales@example.test',
                'status'     => 'active',
            ],
            [
                'id'         => 20,
                'staff_code' => 'EMP-FE-20',
                'staff_role' => 'field_executive',
                'first_name' => 'Amit',
                'last_name'  => 'Engineer',
                'phone'      => '9000000020',
                'email'      => 'engineer@example.test',
                'status'     => 'active',
            ],
        ]);

        DB::table('customers')->insert([
            'id'         => 50,
            'first_name' => 'Shubham',
            'last_name'  => 'Shinde',
            'phone'      => '9888888850',
            'email'      => 'customer@example.test',
        ]);

        DB::table('customer_address_details')->insert([
            'id'          => 60,
            'customer_id' => 50,
            'branch_name' => 'HQ',
            'address1'    => '123 MG Road',
            'city'        => 'Mumbai',
            'state'       => 'Maharashtra',
            'country'     => 'India',
            'pincode'     => '400001',
            'is_primary'  => 'yes',
        ]);

        DB::table('amc_plans')->insert([
            'id'           => 5,
            'plan_name'    => 'Comprehensive Gold',
            'plan_code'    => 'GOLD-12',
            'duration'     => 12,
            'total_visits' => 4,
            'total_cost'   => 12000,
            'support_type' => 'onsite',
            'status'       => 'active',
        ]);
    }

    public function test_full_lead_audit_quotation_barcode_and_amc_api_flow(): void
    {
        // 1. Staff members lookup
        $this->getJson('/api/v1/staff-members?role=field_executive')
            ->assertOk()
            ->assertJsonPath('data.0.id', 20);

        // 2. Customer submits Onsite AMC inquiry without forced images (creates Lead only)
        $inquiryRes = $this->postJson('/api/v1/submit-quick-service-request', [
            'role_id'             => 4,
            'user_id'             => 50,
            'customer_address_id' => 60,
            'service_type'        => 'amc',
            'amc_type'            => 'onsite',
            'amc_plan_id'         => 5,
            'preferred_start_date'=> '2026-12-20',
            'additional_notes'    => 'Please audit 3 office PCs',
        ]);
        $inquiryRes->assertOk()->assertJsonPath('success', true);
        $this->assertSame(0, DB::table('amcs')->count());
        $leadId = (int) $inquiryRes->json('lead.id');
        $this->assertGreaterThan(0, $leadId);

        // 3. Assign Lead to Sales Person & update status
        $this->putJson("/api/v1/lead/{$leadId}/assign", [
            'user_id'  => 10,
            'staff_id' => 10,
        ])->assertOk()->assertJsonPath('data.staff_id', 10);

        $this->putJson("/api/v1/lead/{$leadId}/status", [
            'user_id' => 10,
            'status'  => 'qualified',
        ])->assertOk()->assertJsonPath('data.status', 'qualified');

        // 4. Assign Audit to Field Executive -> add single & bulk devices -> submit audit -> download PDF
        $auditRes = $this->postJson('/api/v1/audit-assignment', [
            'user_id'            => 10,
            'lead_id'            => $leadId,
            'field_executive_id' => 20,
            'scheduled_date'     => '2026-12-16',
        ]);
        $auditRes->assertCreated()->assertJsonPath('data.location', '123 MG Road, Mumbai, Maharashtra, 400001');
        $auditId = (int) $auditRes->json('data.id');

        // Adding first device automatically sets audit status to in_progress
        $this->postJson("/api/v1/audit/{$auditId}/device", [
            'user_id'             => 20,
            'device_type'         => 'PC',
            'brand'               => 'Dell',
            'model'               => 'OptiPlex 7090',
            'serial_number'       => 'SN-DELL-7090',
            'os_version'          => 'Windows 11 Pro',
            'existing_issues'     => 'Fan noise',
            'amc_suggested_price' => 2500,
            'warranty_status'     => 'expired',
            'warranty_type'       => 'onsite',
            'warranty_provider'   => 'Dell India',
        ])->assertCreated();
        $this->assertSame('in_progress', DB::table('audit_assignments')->where('id', $auditId)->value('status'));

        // Bulk device endpoint
        $this->postJson("/api/v1/audit/{$auditId}/devices/bulk", [
            'user_id' => 20,
            'devices' => [
                [
                    'device_type'         => 'Laptop',
                    'brand'               => 'HP',
                    'model'               => 'ProBook 450',
                    'serial_number'       => 'SN-HP-450',
                    'amc_suggested_price' => 3000,
                ],
            ],
        ])->assertCreated();

        // Submit audit & generate Audit PDF
        $this->postJson("/api/v1/audit/{$auditId}/submit", ['user_id' => 20])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $auditPdfRes = $this->get("/api/v1/audit/{$auditId}/pdf");
        $auditPdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $auditPdfRes->getContent());

        // 5. Create Quotation from Completed Audit (with AMC Plan), dual-save 3rd product, and Send to Customer
        $quoteRes = $this->postJson("/api/v1/quotation/from-audit/{$auditId}", [
            'user_id'         => 10,
            'quote_date'      => '2026-12-15',
            'expiry_date'     => '2026-12-30',
            'amc_plan_id'     => 5,
            'plan_start_date' => '2026-12-20',
            'priority_level'  => 'High',
        ]);
        $quoteRes->assertCreated()
            ->assertJsonPath('data.total_items', 2);
        $this->assertEquals(5500, (float) $quoteRes->json('data.amc_detail.0.total_amount'));
        $quotationId = (int) $quoteRes->json('data.id');

        // Dual-save product into quotation + linked audit
        $this->postJson("/api/v1/quotation/{$quotationId}/product", [
            'user_id'          => 10,
            'name'             => 'Canon Laser Printer',
            'device_type'      => 'Printer',
            'brand'            => 'Canon',
            'model_no'         => 'LBP2900',
            'serial_number'    => 'SN-CANON-2900',
            'unit_price'       => 1500,
            'tax_rate'         => 18,
            'quantity'         => 1,
            'include_in_audit' => true,
        ])->assertCreated();

        $this->assertSame(3, DB::table('audit_devices')->where('audit_assignment_id', $auditId)->count());

        // Send quotation -> updates Lead status to 'proposal'
        $this->putJson("/api/v1/quotation/{$quotationId}/send", ['user_id' => 10])
            ->assertOk()
            ->assertJsonPath('data.status', 'sent');
        $this->assertSame('proposal', DB::table('leads')->where('id', $leadId)->value('status'));

        // 6. Customer Views, Messages, Downloads PDF, Accepts Quotation -> Barcodes + Lead Won + Active AMC
        $this->getJson('/api/v1/service-request-quotations?role_id=4&user_id=50')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/service-request-quotations/{$quotationId}/message", [
            'role_id' => 4,
            'user_id' => 50,
            'message' => 'Looks good, approving shortly.',
        ])->assertCreated();

        $quotePdfRes = $this->get("/api/v1/service-request-quotations/{$quotationId}/pdf?role_id=4&user_id=50");
        $quotePdfRes->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', file_get_contents($quotePdfRes->getFile()->getPathname()));

        $this->postJson("/api/v1/service-request-quotations/{$quotationId}/accept", [
            'role_id' => 4,
            'user_id' => 50,
            'message' => 'Approved!',
        ])->assertOk();

        // Lead is now 'won' and linked to new Active AMC with 4 scheduled visits + 3 AMC products
        $leadRow = DB::table('leads')->where('id', $leadId)->first();
        $this->assertSame('won', $leadRow->status);
        $this->assertNotNull($leadRow->amc_id);

        $amcRow = DB::table('amcs')->where('id', $leadRow->amc_id)->first();
        $this->assertSame('active', $amcRow->status);
        $this->assertSame('lead_won', $amcRow->request_source);
        $this->assertSame(4, DB::table('amc_schedule_meetings')->where('amc_id', $amcRow->id)->count());
        $this->assertSame(3, DB::table('amc_products')->where('amc_id', $amcRow->id)->count());

        // 7. Barcodes generated, A4 PDF/Word download works, and Scan Barcode returns full details
        $barcodesRes = $this->getJson("/api/v1/quotation/{$quotationId}/barcodes");
        $barcodesRes->assertOk()->assertJsonCount(3, 'data');
        $firstBarcode = $barcodesRes->json('data.0.barcode_value');
        $this->assertNotEmpty($firstBarcode);

        $scanRes = $this->getJson("/api/v1/device/scan/{$firstBarcode}");
        $scanRes->assertOk()
            ->assertJsonPath('data.barcode_value', $firstBarcode)
            ->assertJsonPath('data.serial_number', 'SN-DELL-7090')
            ->assertJsonPath('data.existing_issues', 'Fan noise')
            ->assertJsonPath('data.warranty_provider', 'Dell India')
            ->assertJsonPath('data.amc_plan_name', 'Comprehensive Gold');

        $barcodePdfRes = $this->get("/api/v1/quotation/{$quotationId}/barcodes/pdf");
        $barcodePdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $barcodePdfRes->getContent());

        $barcodeWordRes = $this->get("/api/v1/quotation/{$quotationId}/barcodes/word");
        $barcodeWordRes->assertOk();
        $this->assertStringContainsString('595.3pt 841.9pt', $barcodeWordRes->getContent());
    }
}
