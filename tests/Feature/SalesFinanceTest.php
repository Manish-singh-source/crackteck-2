<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meet;
use App\Models\Quotation;
use App\Models\StaffWallet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/** Leads, follow-ups, meetings, quotation to payment and commission, staff claims and finance pages. See WarehouseTestCase for how to run it. */
class SalesFinanceTest extends WarehouseTestCase
{
    /** @var string[] quotation PDFs that existed before the test */
    private array $pdfs = [];

    private \App\Models\Staff $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->be($this->staff('Owner')->assignRole('Super Admin'), 'staff_web');
        $this->sales = $this->staff('Sales', 'sales_person');
        $this->pdfs = glob(public_path('uploads/quotations/*')) ?: [];
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter(array_diff(glob(public_path('uploads/quotations/*')) ?: [], $this->pdfs), fn ($f) => str_contains($f, 'QTTEST')));
        parent::tearDown();
    }

    private function lead(array $change = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('leads.store'), $change + ['prospect_mode' => 'new', 'new_first_name' => 'Asha', 'new_phone' => '9000011111', 'shipping_address1' => 'a', 'shipping_city' => 'Mumbai', 'shipping_state' => 'MH',
            'shipping_pincode' => '400001', 'shipping_phone' => '9000011111', 'sales_person_id' => $this->sales->id, 'lead_category' => 'product', 'requirement_type' => 'laptop', 'product_name' => 'Laptop', 'urgency' => 'low', 'status' => 'new']);
    }

    private function newLead(): Lead
    {
        $this->lead()->assertSessionHasNoErrors();

        return Lead::latest('id')->firstOrFail();
    }

    private function quote(Lead $lead, string $no, array $change = [])
    {
        return $this->postJson(route('quotation.store'), $change + ['lead_id' => $lead->id, 'quote_id' => $no, 'quote_date' => today()->toDateString(), 'expiry_date' => today()->addDays(7)->toDateString(),
            'products' => [['name' => 'Laptop', 'quantity' => 2, 'unit_price' => 1000, 'discount_per_unit' => 100, 'tax_rate' => 18]]]);
    }

    public function test_leads_follow_ups_and_meetings_refuse_bad_values(): void
    {
        $this->lead(['status' => 'zz'])->assertSessionHasErrors('status');
        $this->lead(['urgency' => 'zz'])->assertSessionHasErrors('urgency');
        $lead = $this->newLead();
        $this->assertNull($lead->customer->email); // email is optional for a prospect
        $this->lead()->assertSessionHasErrors('new_phone'); // the same phone twice

        $f = ['lead_id' => $lead->id, 'staff_id' => $this->sales->id, 'followup_date' => today()->addDay()->toDateString(), 'followup_time' => '10:30', 'status' => 'pending'];
        foreach (['followup_date' => 'zz', 'followup_time' => 'zz', 'status' => 'zz', 'lead_id' => 99999999] as $k => $v) {
            $this->post(route('follow-up.store'), [$k => $v] + $f)->assertSessionHasErrors($k);
        }
        $this->post(route('follow-up.store'), $f)->assertSessionHasNoErrors();
        $row = FollowUp::latest('id')->firstOrFail();
        $this->put(route('follow-up.update', $row->id), ['status' => 'completed'] + $f)->assertSessionHasNoErrors();
        $this->assertSame('completed', $row->refresh()->status);
        $this->get(route('follow-up.view-page', 99999999))->assertNotFound();

        $m = ['lead_id' => $lead->id, 'staff_id' => $this->sales->id, 'meet_title' => 'Demo', 'meeting_type' => 'onsite_demo', 'date' => today()->addDay()->toDateString(), 'time' => '11:00', 'status' => 'scheduled'];
        foreach (['status' => '', 'staff_id' => '', 'meeting_type' => 'zz', 'date' => 'zz', 'attachment' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php')] as $k => $v) {
            $this->post(route('meets.store'), [$k => $v] + $m)->assertSessionHasErrors($k);
        }
        $this->post(route('meets.store'), $m)->assertSessionHasNoErrors();
        $meet = Meet::latest('id')->firstOrFail();
        $this->put(route('meets.update', $meet->id), ['start_time' => '12:00', 'end_time' => '10:00'] + $m)->assertSessionHasErrors('end_time');
        $this->put(route('meets.update', $meet->id), ['start_time' => '12:00', 'end_time' => '13:00', 'status' => 'completed'] + $m)->assertSessionHasNoErrors();
        $this->assertSame('completed', $meet->refresh()->status);
    }

    public function test_quotation_goes_from_draft_to_payment_commission_and_handover(): void
    {
        $lead = $this->newLead();
        $this->quote($lead, 'QTTEST-1', ['expiry_date' => '2020-01-01'])->assertStatus(422)->assertJsonValidationErrors('expiry_date');
        $this->quote($lead, 'QTTEST-1', ['products' => [['name' => 'L', 'quantity' => 1, 'unit_price' => 10, 'discount_per_unit' => 50]]])->assertStatus(422)->assertJsonValidationErrors('products');
        $this->quote($lead, 'QTTEST-1')->assertOk();
        $this->quote($lead, 'QTTEST-1')->assertStatus(422)->assertJsonValidationErrors('quote_id');
        $q = Quotation::where('quote_id', 'QTTEST-1')->firstOrFail();
        $this->assertEquals(2124, $q->total_amount);

        $status = fn (string $s) => $this->putJson(route('quotation.updateStatus', $q->id), ['status' => $s]);
        $status('converted')->assertStatus(422);
        $status('sent')->assertOk();
        $this->get(route('quotation.downloadPdf', $q->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $status('accepted')->assertOk();
        $this->assertSame('won', $lead->refresh()->status);
        $this->assertSame(1, DB::table('sales_handovers')->where('quotation_id', $q->id)->count());

        // An accepted quotation keeps its status and cannot be removed.
        $status('draft')->assertStatus(422);
        $this->post(route('quotation.send', $q->id));
        $this->assertSame('accepted', $q->refresh()->status);
        $this->delete(route('quotation.delete', $q->id));
        $this->assertNotNull(Quotation::find($q->id));

        $this->post(route('quotation.storeInvoice', $q->id), ['invoice_date' => today()->toDateString(), 'due_date' => today()->addDays(7)->toDateString(), 'tax_amount' => 324, 'total_discount' => 200, 'round_off' => 0, 'grand_total' => 2124, 'status' => 'sent'])->assertSessionHasNoErrors();
        $invoice = DB::table('quotation_invoices')->where('quote_id', $q->id)->value('id');
        $this->putJson(route('quotation.update', $q->id), [])->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(1, $q->products()->count());

        $pay = fn (float $amount, string $method = 'online') => $this->post(route('payments.store'), ['target' => "invoice:$invoice", 'amount' => $amount, 'method' => $method, 'paid_on' => today()->toDateString()]);
        $pay(99999)->assertSessionHasErrors();
        $pay(100, 'cheque')->assertSessionHasErrors('reference');
        $pay(1062)->assertSessionHasNoErrors();
        $this->get(route('sales-commissions.index'))->assertOk();
        $c = DB::table('sales_commissions')->where('quotation_id', $q->id)->first();
        $this->assertEqualsWithDelta($c->commission_amount / 2, $c->earned_amount, 0.01);
        $pay(1062)->assertSessionHasNoErrors();
        $pay(10)->assertSessionHasErrors();

        $payout = fn (float $amount) => $this->post(route('sales-commissions.payout'), ['staff_id' => $this->sales->id, 'amount' => $amount, 'payment_mode' => 'cash']);
        $payout($c->commission_amount + 1)->assertSessionHasErrors();
        $payout((float) $c->commission_amount)->assertSessionHasNoErrors();
        $this->assertEquals($c->commission_amount, DB::table('sales_commissions')->where('quotation_id', $q->id)->value('paid_amount'));

        $h = DB::table('sales_handovers')->where('quotation_id', $q->id)->first();
        $step = fn (string $s, array $more = []) => $this->put(route('handovers.update', $h->id), ['step' => $s] + $more);
        $step('complete')->assertSessionHasErrors('step');
        $step('acknowledge')->assertSessionHasNoErrors();
        $step('complete', ['done' => array_map('strval', array_keys(json_decode($h->checklist, true)))])->assertSessionHasNoErrors();
        $this->assertSame('completed', DB::table('sales_handovers')->where('id', $h->id)->value('status'));
    }

    public function test_a_staff_claim_is_approved_then_paid_and_never_changes_again(): void
    {
        $claim = ['staff_type' => 'engineer', 'staff_id' => $this->engineer->id, 'amount' => 250, 'reason' => 'fuel'];
        foreach (['expenses.store', 'reimbursement.store'] as $route) {
            $this->post(route($route), ['amount' => 0] + $claim)->assertSessionHasErrors('amount');
            $this->post(route($route), ['staff_type' => 'delivery_man'] + $claim)->assertSessionHasErrors('staff_id');
            $this->post(route($route), $claim)->assertSessionHasNoErrors();
        }

        $row = StaffWallet::create($claim + ['status' => 'pending']);
        $move = fn (string $s) => $this->post(route('reimbursement.update-status', $row->id), ['status' => $s]);
        $move('paid')->assertSessionHasErrors('status');
        $move('admin_approved')->assertSessionHasNoErrors();
        $move('paid')->assertSessionHasNoErrors();
        $move('pending')->assertSessionHasErrors('status');
        $this->patch(route('expenses.status', $row->id), ['status' => 'admin_rejected'])->assertSessionHasErrors('status');
        $this->put(route('reimbursement.update', $row->id), ['amount' => 1, 'status' => 'paid'])->assertSessionHasErrors('status');
        $this->delete(route('expenses.delete', $row->id))->assertSessionHasErrors('status');
        $this->assertSame(['paid', '250.00'], [$row->refresh()->status, $row->amount]);
    }

    public function test_finance_and_report_pages_open_and_download(): void
    {
        $pages = ['revenue', 'creditors-report', 'customer-credit', 'assets', 'accounts/outstanding', 'stock-report', 'sales-report', 'lead-conversion-report', 'dashboard-report', 'delivery-order?stage=cod', 'delivery-order?stage=delivered', 'amc-invoices?type=renewal', 'assigned-jobs?filter=escalated', 'alerts?type=creditor'];
        foreach (['pnl', 'debtors', 'amc', 'stock', 'expenses'] as $t) {
            $pages[] = "financial-reports?tab=$t";
            $pages[] = "financial-reports?tab=$t&export=csv&from=bad&to=2026-13-45";
        }
        foreach (['completed', 'pending', 'delayed', 'engineers', 'employees', 'spares', 'ageing', 'damaged'] as $t) {
            $pages[] = "operations-reports?tab=$t";
            $pages[] = "operations-reports?export=$t";
        }
        foreach (['tax-report', 'rating-report', 'penalties', 'amc-reports', 'amc-reports?tab=renewals'] as $t) {
            $pages[] = $t;
            $pages[] = $t.(str_contains($t, '?') ? '&' : '?').'export=csv';
        }
        foreach ($pages as $page) {
            $this->assertSame(200, $this->get('/demo/crm/'.$page)->getStatusCode(), $page);
        }
    }

    public function test_new_customers_never_get_a_known_default_password(): void
    {
        $this->get(route('customer.create'))->assertOk()->assertDontSee('123456789');
        $data = fn (int $n, array $change = []) => $change + ['first_name' => 'Asha', 'last_name' => 'Test', 'phone' => "900002222$n", 'email' => "asha$n@example.test", 'source_type' => 'admin_panel', 'is_primary' => 0,
            'branches' => [['branch_name' => 'Main', 'address1' => 'a', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001']]];
        $hash = fn (int $n) => Customer::where('email', "asha$n@example.test")->firstOrFail()->password;

        foreach (['customer.store', 'ec.customer.store'] as $n => $route) {
            $this->post(route($route), $data($n, ['password' => '', 'password_confirmation' => '']))->assertSessionHasNoErrors();
            $this->assertStringStartsWith('$2y$', $hash($n));
            $this->assertFalse(Hash::check('123456789', $hash($n)));
            $this->assertFalse(Hash::check('', $hash($n)));
        }

        $this->post(route('customer.store'), $data(2, ['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post(route('customer.store'), $data(2, ['password' => 'Chosen-pass-1', 'password_confirmation' => 'other']))->assertSessionHasErrors('password');
        $this->post(route('customer.store'), $data(2, ['password' => '', 'password_confirmation' => 'Chosen-pass-1']))->assertSessionHasErrors('password');
        $this->post(route('customer.store'), $data(2, ['password' => 'Chosen-pass-1', 'password_confirmation' => 'Chosen-pass-1']))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Chosen-pass-1', $hash(2)));

        // A customer without a chosen password can set one with "Forgot password".
        Mail::fake();
        $who = ['email' => 'asha0@example.test', 'user_type' => 'customer'];
        $this->postJson(route('password.api.send-reset-link'), $who)->assertOk();
        Mail::assertSent(\App\Mail\PasswordResetMail::class, 1);
        $token = DB::table('password_resets')->where($who)->value('token');
        $this->postJson(route('password.api.reset'), $who + ['token' => $token, 'password' => 'My-own-pass-1', 'password_confirmation' => 'My-own-pass-1'])->assertOk();
        $this->assertTrue(Hash::check('My-own-pass-1', $hash(0)));
    }
}
