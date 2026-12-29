<?php

namespace Tests\Feature;

use App\Models\Amc;
use App\Models\AssignedEngineer;
use App\Models\CallLog;
use App\Models\Customer;
use App\Models\CustomerComplaint;
use App\Models\CustomerInteraction;
use App\Models\Feedback;
use App\Models\Quotation;
use App\Models\RemoteSupportDiagnosis;
use App\Models\RemoteSupportJob;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\Staff;
use App\Services\CustomerTimelineService;
use App\Services\QuotationWorkflowService;
use Illuminate\Support\Facades\DB;

/** Remote support to quotation / field visit, complaints, call logs, feedback and customer history. See WarehouseTestCase for how to run it. */
class CustomerCareTest extends WarehouseTestCase
{
    private Staff $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->staff('Owner')->assignRole('Super Admin');
        $this->be($this->owner, 'staff_web');
    }

    /** @return array{RemoteSupportJob, ServiceRequest, ServiceRequestProduct[]} */
    private function remoteJob(int $devices = 1): array
    {
        $case = $this->serviceRequest();
        $case->forceFill(['service_type' => 'quick_service', 'status' => 'pending'])->save();
        $products = [];
        for ($i = 0; $i < $devices; $i++) {
            $products[] = ServiceRequestProduct::forceCreate(['service_requests_id' => $case->id, 'name' => 'PC '.$i, 'service_charge' => 0, 'status' => 'pending']);
        }
        $this->post(route('service-request.assign-quick-service-remote-engineer'), ['service_request_id' => $case->id, 'engineer_id' => $this->engineer->id])->assertRedirect();

        return [RemoteSupportJob::where('service_request_id', $case->id)->firstOrFail(), $case->refresh(), $products];
    }

    private function step(RemoteSupportJob $job, ServiceRequestProduct $p, int $step, array $data = [])
    {
        $data += [1 => ['client_connected' => 'call', 'client_confirmation' => 'yes', 'remote_tool' => 'anydesk'], 2 => ['diagnosis_list' => ['Software'], 'diagnosis_notes' => 'n'], 3 => ['fix_description' => 'f'],
            4 => ['time_spent' => '00:20', 'result' => 'resolved', 'client_feedback' => 'ok'], 5 => ['reason_for_escalation' => 'Hardware Failure', 'escalation_notes' => 'disk']][$step];

        return $this->post(route('assigned-jobs.startDiagnose', ['id' => $p->id, 'step' => $step, 'remote_support_id' => $job->id]), $data);
    }

    private function address(Customer $c): int
    {
        return DB::table('customer_address_details')->insertGetId(['customer_id' => $c->id, 'branch_name' => 'HO', 'address1' => 'a', 'address2' => 'b', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function complaint(array $extra = []): CustomerComplaint
    {
        $c = $extra['customer_id'] ?? Customer::forceCreate(['customer_code' => 'CC-'.(++$this->n), 'first_name' => 'Ravi', 'last_name' => 'Shah', 'phone' => '71000000'.$this->n, 'email' => "cc{$this->n}@example.test"])->id;
        $this->post(route('complaints.store'), $extra + ['customer_id' => $c, 'subject' => 'Late visit', 'description' => 'd', 'category' => 'service', 'priority' => 'medium', 'source' => 'phone'])->assertSessionHasNoErrors();

        return CustomerComplaint::latest('id')->first();
    }

    private function progress(CustomerComplaint $c, string $status, array $extra = [])
    {
        return $this->post(route('complaints.progress', $c), $extra + ['status' => $status, 'assigned_to' => $c->assigned_to]);
    }

    public function test_product_quotation_from_remote_support_is_a_sale_and_not_an_amc(): void
    {
        [$job, $case] = $this->remoteJob();
        $p = $this->product();
        $line = ['items' => [['product_id' => $p->id, 'quantity' => 2, 'unit_price' => 100, 'tax_rate' => 18, 'reason' => 'old']], 'expiry_days' => 15];
        $this->post(route('assigned-jobs.quotation-store', $job->id), $line)->assertSessionHasErrors('items'); // no address
        $address = $this->address($case->customer);
        $other = DB::table('leads')->insertGetId(['customer_id' => $case->customer_id, 'customer_address_id' => $address, 'lead_number' => 'L-T1', 'status' => 'new', 'notes' => json_encode(['lead_category' => 'service', 'service' => ['type' => 'amc']])]);

        $this->post(route('assigned-jobs.quotation-store', $job->id), $line)->assertSessionHasNoErrors();
        $q = Quotation::latest('id')->first();
        $this->assertEquals(236, $q->total_amount);
        $this->assertNotSame($other, (int) $q->lead_id);
        $this->get(route('assigned-jobs.quotation-create', $job->id))->assertOk()->assertSee($q->quote_number);

        app(QuotationWorkflowService::class)->acceptByCustomer($q, $case->customer);
        $this->assertSame('accepted', $q->refresh()->status);
        $this->assertSame(0, Amc::where('customer_id', $case->customer_id)->count());
        $this->assertSame('new', DB::table('leads')->where('id', $other)->value('status'));
        $this->assertSame('won', DB::table('leads')->where('id', $q->lead_id)->value('status'));

        // A second quotation of the same case on the same day.
        $this->post(route('assigned-jobs.quotation-store', $job->id), $line)->assertSessionHasNoErrors();
        $this->assertNotSame($q->id, Quotation::latest('id')->value('id'));
    }

    public function test_unresolved_remote_job_becomes_a_field_visit(): void
    {
        [$job, $case, [$pc]] = $this->remoteJob();
        foreach ([1, 2, 3] as $s) {
            $this->step($job, $pc, $s)->assertSessionHasNoErrors();
        }
        $this->step($job, $pc, 4, ['result' => 'unresolved'])->assertSessionHasNoErrors();
        $page = route('assigned-jobs.diagnose', ['id' => $pc->id, 'remote_support_id' => $job->id]);
        $this->get($page)->assertOk()->assertSee('Escalate to on-site visit');
        $this->step($job, $pc, 5)->assertSessionHasNoErrors();
        $this->assertSame(['escalated', 'escalated'], [$job->refresh()->status, $case->refresh()->status]);
        $this->assertSame(1, $this->owner->notifications()->where('data', 'like', '%On-site visit needed%')->count());
        $this->get($page)->assertOk()->assertDontSee('escalate-section-btn">', false);
        $this->get(route('jobs.view', $case->id))->assertRedirect(route('service-request.view-quick-service-request', $case->id));
        $this->get(route('service-request.view-quick-service-request', $case->id))->assertOk()->assertSee('Assign Engineer');

        $this->postJson(route('service-request.assign-quick-service-engineer'), ['service_request_id' => $case->id, 'service_type' => 'quick_service', 'assignment_type' => 'individual', 'engineer_id' => $this->engineer->id])->assertOk();
        $this->assertSame('assigned_engineer', $case->refresh()->status);
        $this->assertSame(1, AssignedEngineer::where('service_request_id', $case->id)->where('status', 'active')->count());
        $this->get(route('assigned-jobs.view', 999999))->assertNotFound();
    }

    public function test_work_on_another_device_keeps_the_field_visit(): void
    {
        [$job, $case, [$a, $b]] = $this->remoteJob(2);
        $this->step($job, $a, 5, ['reason_for_escalation' => 'No Internet Access'])->assertSessionHasNoErrors(); // without a session
        $this->assertSame('escalated', $case->refresh()->status);
        $this->get(route('assigned-jobs.diagnose', ['id' => $a->id, 'remote_support_id' => $job->id]))->assertOk();
        foreach ([1, 2, 3, 4] as $s) {
            $this->step($job, $b, $s)->assertSessionHasNoErrors();
            $this->assertSame('escalated', $case->refresh()->status, "step {$s}");
        }
        $this->step($job, $b, 1);
        $this->assertSame('resolved', RemoteSupportDiagnosis::where('service_request_product_id', $b->id)->value('status'));
        [, , [$foreign]] = $this->remoteJob();
        $this->step($job, $foreign, 1)->assertNotFound();

        [$job, $case, [$pc]] = $this->remoteJob();
        foreach ([1, 2, 3, 4] as $s) {
            $this->step($job, $pc, $s);
        }
        $this->assertSame(['resolved', 'completed'], [$job->refresh()->status, $case->refresh()->status]);
    }

    public function test_complaint_is_assigned_resolved_and_reopened(): void
    {
        $c = $this->complaint(['assigned_to' => $this->admin->id]);
        $this->assertSame(1, $this->admin->notifications()->where('data', 'like', '%Complaint Assigned%')->count());
        $this->get(route('complaints.create'))->assertOk();
        $this->get(route('complaints.show', $c))->assertOk()->assertSee('Late visit');
        $this->progress($c, 'in_progress', ['assigned_to' => $this->engineer->id])->assertSessionHasErrors('assigned_to');
        $this->progress($c, 'reopened')->assertSessionHasErrors('status');
        $this->progress($c, 'resolved')->assertSessionHasErrors('resolution_details');
        $this->progress($c, 'resolved', ['resolution_details' => 'Visited'])->assertSessionHasNoErrors();
        $this->assertNotNull($c->refresh()->resolved_at);
        $this->progress($c, 'in_progress')->assertSessionHasErrors('status');

        $this->travel(30)->days();
        $this->progress($c, 'reopened', ['resolution_details' => 'Visited'])->assertSessionHasNoErrors();
        $c = $c->fresh();
        $this->assertNull($c->resolution_details);
        $this->assertTrue($c->escalationDueAt()->isFuture());
        $this->artisan('complaints:escalate')->assertSuccessful();
        $this->assertSame(0, $c->refresh()->escalation_level);
        $this->get(route('complaints.index', ['status' => 'open']))->assertOk()->assertSee($c->complaint_no);

        // The person who has the complaint loses access: saving must not silently unassign them.
        $this->admin->update(['status' => 'inactive']);
        $this->progress($c, 'in_progress')->assertSessionHasNoErrors();
        $this->assertSame($this->admin->id, (int) $c->refresh()->assigned_to);
        $this->progress($c, 'closed')->assertSessionHasErrors('resolution_details');
        $this->progress($c, 'closed', ['resolution_details' => 'Replaced'])->assertSessionHasNoErrors();
        $this->travelBack();
    }

    public function test_complaint_escalation(): void
    {
        $c = $this->complaint(['assigned_to' => $this->owner->id]);
        $this->post(route('complaints.escalate', $c), ['escalation_reason' => ''])->assertSessionHasErrors('escalation_reason');
        $this->post(route('complaints.escalate', $c), ['escalation_reason' => 'x', 'escalated_to' => $this->engineer->id])->assertSessionHasErrors('escalated_to');
        $this->travel(49)->hours();
        $this->get(route('complaints.index', ['search' => $c->complaint_no]))->assertOk()->assertSee('Overdue');
        $this->artisan('complaints:escalate')->assertSuccessful();
        $c = $c->fresh();
        $this->assertSame([1, 'high'], [$c->escalation_level, $c->priority]);
        $this->assertTrue(CustomerComplaint::handlers()->contains('id', $c->escalated_to));
        $this->assertNotSame($this->owner->id, (int) $c->escalated_to);
        $this->artisan('complaints:escalate')->assertSuccessful();
        $this->assertSame(1, $c->refresh()->escalation_level);
        foreach ([2, 3] as $level) {
            $this->post(route('complaints.escalate', $c), ['escalation_reason' => 'again', 'escalated_to' => $this->other->id])->assertSessionHasNoErrors();
            $this->assertSame([$level, $this->other->id], [$c->refresh()->escalation_level, (int) $c->escalated_to]);
        }
        $this->post(route('complaints.escalate', $c), ['escalation_reason' => 'again'])->assertSessionHasErrors('escalation');
        $this->travelBack();
    }

    public function test_call_logs_and_feedback(): void
    {
        $case = $this->serviceRequest();
        $case->forceFill(['service_type' => 'quick_service', 'status' => 'completed'])->save();
        $case->customer->forceFill(['last_name' => 'Zxcv'])->save();
        $call = ['customer_id' => $case->customer_id, 'service_request_id' => $case->id, 'direction' => 'incoming', 'subject' => 'Asked price', 'called_at' => now()->format('Y-m-d H:i'), 'status' => 'follow_up'];
        $this->post(route('call-logs.store'), $call)->assertSessionHasErrors('follow_up_at');
        $this->post(route('call-logs.store'), $call + ['follow_up_at' => now()->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $log = CallLog::latest('id')->first();
        $this->get(route('call-logs.index', ['search' => 'Cust Zxcv']))->assertOk()->assertSee('Asked price');
        $this->get(route('call-logs.index', ['due' => 1]))->assertOk()->assertSee('Asked price');
        $this->put(route('call-logs.update', $log->id), ['status' => 'resolved', 'follow_up_at' => now()->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->assertNull($log->refresh()->follow_up_at);

        $this->post(route('customer-feedback.store'), ['customer_id' => $case->customer_id, 'service_id' => $case->id, 'rating' => 1, 'comments' => 'bad'])->assertSessionHasNoErrors();
        $f = Feedback::latest('id')->first();
        $this->get(route('customer-feedback.index'))->assertOk()->assertSee('bad');
        $this->get(route('complaints.create', ['feedback_id' => $f->id]))->assertOk()->assertSee('Low rating');
        $body = ['subject' => 's', 'description' => 'd', 'category' => 'service', 'priority' => 'high', 'source' => 'feedback', 'feedback_id' => $f->id];
        $this->post(route('complaints.store'), $body + ['customer_id' => Customer::where('id', '!=', $case->customer_id)->value('id')])->assertSessionHasErrors('feedback_id');
        $this->complaint($body + ['customer_id' => $case->customer_id]);
        $this->assertSame('actioned', $f->refresh()->review_status);
    }

    public function test_vendor_bill_and_revenue(): void
    {
        $this->get('/demo/warehouse/create-vendor-purchase-bill')->assertRedirect(route('purchases.direct.create'));
        $this->get(route('purchases.direct.create'))->assertOk();
        $this->get(route('accounts.purchases.create'))->assertOk();
        $bill = ['vendor_id' => $this->vendor->id, 'invoice_number' => 'B-T1', 'purchase_date' => today()->toDateString(), 'due_date' => today()->toDateString(), 'save_as' => 'submit', 'items' => [['description' => 'Cable', 'quantity' => 2, 'unit_price' => 100, 'tax_rate' => 18]]];
        $this->post(route('accounts.purchases.store'), $bill)->assertSessionHasNoErrors();
        $row = DB::table('vendor_purchase_orders')->where('invoice_number', 'B-T1')->first();
        $this->assertEquals(236, $row->po_amount);
        $this->assertSame('pending', $row->po_status);
        $this->get(route('accounts.purchases.show', $row->id))->assertOk();

        $total = fn () => (float) app()->make(\App\Services\RevenueService::class)->receipts(now()->startOfDay(), now()->endOfDay())->sum('amount');
        $before = $total();
        $customer = $this->serviceRequest()->customer_id;
        $order = DB::table('orders')->insertGetId(['customer_id' => $customer, 'order_number' => 'ORD-RV1', 'subtotal' => 500, 'total_amount' => 500, 'status' => 'cancelled', 'payment_status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_payments')->insert(['order_id' => $order, 'payment_id' => 'PAY-RV1', 'payment_method' => 'online', 'amount' => 500, 'currency' => 'INR', 'status' => 'completed', 'processed_at' => now(), 'created_at' => now()]);
        $this->assertEquals($before + 500, $total());
        DB::table('orders')->where('id', $order)->update(['refund_status' => 'completed', 'refund_amount' => 200, 'cancelled_at' => now()]);
        $this->assertEquals($before + 300, $total());
        $this->get(route('revenue'))->assertOk()->assertSee('refunded');
        $this->get(route('financial-reports.index'))->assertOk();
    }

    public function test_customer_history_shows_every_contact(): void
    {
        $case = $this->serviceRequest();
        $customer = $case->customer;
        $address = $this->address($customer);
        $new = ['channel' => 'whatsapp', 'direction' => 'incoming', 'subject' => 'Sent photo', 'details' => 'broken hinge', 'happened_at' => now()->format('Y-m-d H:i')];
        $this->post(route('customer.interactions.store', $customer->id), ['happened_at' => now()->addDay()->format('Y-m-d H:i')] + $new)->assertSessionHasErrorsIn('interaction', 'happened_at');
        $this->post(route('customer.interactions.store', $customer->id), $new)->assertSessionHasNoErrors();
        $lead = DB::table('leads')->insertGetId(['customer_id' => $customer->id, 'customer_address_id' => $address, 'lead_number' => 'L-T2', 'status' => 'new', 'created_at' => now()]);
        $q = Quotation::create(['lead_id' => $lead, 'staff_id' => $this->owner->id, 'quote_id' => 'Q-T2', 'quote_number' => 'Q-T2', 'quote_date' => today(), 'expiry_date' => today(), 'subtotal' => 1, 'total_amount' => 1]);
        DB::table('quotation_messages')->insert(['quotation_id' => $q->id, 'sender_type' => 'customer', 'sender_id' => $customer->id, 'sender_name' => 'Cust', 'message' => 'Please reduce', 'created_at' => now()]);
        Feedback::create(['customer_id' => $customer->id, 'service_id' => null, 'rating' => 4, 'source' => 'web']);
        $this->complaint(['customer_id' => $customer->id]);

        $types = app(CustomerTimelineService::class)->for($customer)->countBy('type');
        foreach (['interaction', 'service', 'sales', 'message', 'feedback', 'complaint'] as $type) {
            $this->assertGreaterThan(0, $types[$type] ?? 0, $type);
        }
        $this->get(route('customer.view', $customer->id))->assertOk()->assertSee('Sent photo')->assertSee('Please reduce')->assertSee('Add Interaction');

        $i = CustomerInteraction::where('customer_id', $customer->id)->firstOrFail();
        $this->delete(route('customer.interactions.destroy', $i->id))->assertRedirect();
        $this->assertNull($i->fresh());
    }
}
