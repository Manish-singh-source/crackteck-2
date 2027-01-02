<?php

namespace Tests\Feature;

use App\Models\Amc;
use App\Models\AmcPlan;
use App\Models\AmcProduct;
use App\Models\AmcScheduleMeeting;
use App\Models\AmcTicket;
use App\Models\AssignedEngineer;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\RemoteAmcPayment;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\Staff;
use App\Services\AlertCenterService;
use App\Services\AmcInvoiceService;
use App\Services\AmcSchedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** AMC contracts: create, visits, devices, upgrade, renewal and alerts. See WarehouseTestCase for how to run it. */
class AmcContractTest extends WarehouseTestCase
{
    private Staff $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->staff('Owner')->assignRole('Super Admin');
        $this->be($this->owner, 'staff_web');
    }

    private function plan(int $cost = 1180, int $visits = 4, int $months = 12): AmcPlan
    {
        $n = ++$this->n;

        return AmcPlan::forceCreate(['plan_name' => "Plan {$n}", 'plan_code' => "TP-{$n}", 'description' => 'x', 'duration' => $months, 'total_visits' => $visits, 'plan_cost' => $cost, 'tax' => 18, 'total_cost' => $cost, 'pay_terms' => 'full_payment', 'support_type' => 'onsite', 'covered_items' => '[]', 'tandc' => 'x', 'replacement_policy' => 'x', 'status' => 'active']);
    }

    /** The form as opened from the link in the checklist (no ?context). */
    private function create(AmcPlan $plan, array $extra = [])
    {
        $n = ++$this->n;
        $page = $this->get('/demo/crm/create-amc-request')->assertOk()->assertSee('Create AMC Contract')->getContent();
        preg_match('/name="context" value="(\w+)"/', $page, $m);

        return $this->post(route('amc-service-requests.store'), $extra + ['context' => $m[1], 'service_type' => 'amc', 'amc_plan_id' => $plan->id, 'email' => "amc{$n}@example.test", 'first_name' => 'Meena', 'last_name' => 'Rao', 'phone' => "70000000{$n}", 'customer_password' => 'secret12',
            'branch_name' => 'HO', 'address1' => 'a', 'address2' => 'b', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001', 'company_name' => "Rao Traders {$n}", 'gst_no' => sprintf('27TESTA%04dF1Z5', $n), 'comp_address1' => 'a', 'comp_address2' => 'b', 'comp_city' => 'Mumbai', 'comp_state' => 'MH', 'comp_country' => 'India', 'comp_pincode' => '400001',
            'products' => [['product_name' => 'Dell PC', 'product_type' => 'Laptop', 'product_brand' => (string) Brand::value('id'), 'model_no' => 'D1', 'purchase_date' => '2025-01-01']]]);
    }

    private function contract(?AmcPlan $plan = null, array $extra = []): Amc
    {
        $r = $this->create($plan ?? $this->plan(), $extra)->assertSessionHasNoErrors();
        $this->assertSame(route('amcs-lists.index'), $r->headers->get('Location'), (string) collect(session('flasher::envelopes'))->last()?->getMessage());

        return Amc::latest('id')->with(['amcPlan', 'amcProducts', 'amcScheduleMeetings'])->first();
    }

    private function page(Amc $amc)
    {
        return $this->get(route('amcs-request.view', $amc->id))->assertOk();
    }

    /** @return array<int,string> */
    private function visits(Amc $amc): array
    {
        return $amc->amcScheduleMeetings()->orderBy('scheduled_at')->orderBy('id')->pluck('scheduled_at')->map(fn ($d) => substr($d, 0, 10))->all();
    }

    private function invoiced(Amc $amc): array
    {
        return AmcInvoiceService::invoices($amc->id)->get()->map(fn ($i) => [(float) $i->total_amount, (float) $i->paid_amount, $i->status])->all();
    }

    private function pay(Amc $amc, int $rupees): void
    {
        app(\App\Services\CustomerPaymentService::class)->record(['type' => 'amc', 'id' => $amc->id, 'amount' => $rupees, 'method' => 'cash', 'reference' => 'PAY-'.(++$this->n), 'paid_on' => today()->toDateString()]);
    }

    public function test_146_to_151_contract_customer_devices_dates_and_visits(): void
    {
        $cases = ServiceRequest::count();
        $photo = UploadedFile::fake()->createWithContent('pc.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $amc = $this->contract(null, ['products' => [['product_name' => 'Dell PC', 'product_type' => 'Laptop', 'product_image' => $photo], ['product_name' => 'HP Printer', 'product_type' => 'Printer']]]);
        $image = $amc->amcProducts[0]->images[0] ?? null;
        $this->assertNotNull($image);
        $this->assertFileExists(public_path($image));
        unlink(public_path($image));
        $this->assertSame([$cases, 1180, 'pending', 2], [ServiceRequest::count(), (int) $amc->payment_amount, $amc->payment_status, $amc->amcProducts->count()]);
        $end = today()->addMonthsNoOverflow(12)->subDay();
        $this->assertSame([today()->toDateString(), $end->toDateString()], [$amc->contractStart()->toDateString(), $amc->contractEnd()->toDateString()]);
        $this->assertSame(array_map(fn ($m) => today()->addMonthsNoOverflow($m)->toDateString(), [0, 3, 6, 9]), $this->visits($amc));
        $this->page($amc)->assertSee('Meena')->assertSee('Rao Traders')->assertSee($amc->customer->companyDetails->gst_no)->assertSee('HP Printer')->assertSee($end->format('d M Y'))->assertSee($end->copy()->addDay()->format('d M Y'))->assertSee('0 of 4');
        $this->get("/demo/crm/view-amc-service/{$amc->id}")->assertRedirect(route('amcs-request.view', $amc->id));
        $this->get(route('amcs-lists.index', ['customer_name' => 'Meena Rao']))->assertOk()->assertSee($amc->request_id);
        // The service request button still makes a service request.
        $this->get(route('amc-service-requests.create', ['context' => 'service_request']))->assertOk()->assertSee('Create AMC Service Request')->assertDontSee('Contract Start Date');
        $this->create($this->plan(), ['context' => 'service_request']);
        $this->assertSame($cases + 1, ServiceRequest::count());
    }

    public function test_149_151_contract_dates_and_visits_stay_together(): void
    {
        $count = Amc::count();
        $this->create($this->plan(), ['visit_date' => today()->addYears(2)->toDateString()])->assertSessionHasErrors('visit_date');
        $this->create($this->plan(), ['contract_start_date' => today()->addMonth()->toDateString(), 'visit_date' => today()->toDateString()])->assertSessionHasErrors('visit_date');
        $this->assertSame($count, Amc::count());

        foreach ([[12, 8, 0], [12, 4, 5], [6, 12, 0], [12, 5, 1], [24, 12, 0], [12, 12, 11]] as [$months, $visits, $late]) {
            $amc = $this->contract($this->plan(1180, $visits, $months), ['visit_date' => today()->addMonthsNoOverflow($late)->toDateString()]);
            $dates = $this->visits($amc);
            $this->assertCount($visits, $dates);
            $this->assertLessThanOrEqual($amc->contractEnd()->toDateString(), end($dates), "{$months} months, {$visits} visits");
            $this->assertCount($visits, array_unique($dates), "{$months} months, {$visits} visits");
        }

        $start = Carbon::parse('2027-01-01');
        $this->assertSame(['2027-04-01', '2027-07-01', '2027-10-01', '2027-12-31'], array_map(fn ($d) => $d->toDateString(), AmcSchedule::datesAfter($start, 12, 4, Carbon::parse('2027-12-31'))));

        // A new customer with a phone number that is already used gets a clear message.
        $this->create($this->plan(), ['phone' => Customer::latest('id')->value('phone')])->assertSessionHasErrors('phone');

        // Changing the start date takes the planned visits along.
        $amc = $this->contract();
        $new = today()->addDays(10);
        $this->put(route('amcs-request.update', $amc->id), ['amc_type' => 'onsite', 'request_date' => $new->toDateString(), 'status' => 'active', 'products' => [['id' => $amc->amcProducts[0]->id, 'name' => 'Dell PC 2', 'mac_address' => 'AA:BB']]])->assertSessionHasNoErrors();
        $this->assertSame($new->toDateString(), $this->visits($amc)[0]);
        $this->assertSame(['Dell PC 2', 'AA:BB'], [$amc->amcProducts[0]->refresh()->name, $amc->amcProducts[0]->mac_address]);
        $this->get(route('amcs-request.edit', $amc->id))->assertOk()->assertSee('MAC Address');
    }

    public function test_152_to_154_visit_assignment_completion_and_report(): void
    {
        $amc = $this->contract();
        $visit = $amc->amcScheduleMeetings()->orderBy('id')->first();
        $assign = fn (Staff $s) => $this->post(route('amc-services.assign-visit-engineer'), ['amc_schedule_meeting_id' => $visit->id, 'engineer_id' => $s->id]);
        $assign($this->staff('Rider', 'delivery_man'));
        $this->assertSame(0, AssignedEngineer::where('amc_schedule_meeting_id', $visit->id)->count());
        $assign($this->engineer);
        $assign($this->engineer); // pressed twice
        $this->assertSame(1, AssignedEngineer::where('amc_schedule_meeting_id', $visit->id)->count());
        $this->assertStringContainsString($amc->request_id, json_encode($this->engineer->notifications()->get()->pluck('data')));
        $second = $this->staff('Second', 'engineer');
        $assign($second);
        $this->assertSame($second->id, (int) $visit->refresh()->activeAssignment->engineer_id);
        $case = ServiceRequest::find($visit->service_request_id);
        $this->assertSame(['assigned_engineer', 1], [$case->status, ServiceRequestProduct::where('service_requests_id', $case->id)->count()]);
        $this->get(route('service-request.view-amc-service-request', $case->id))->assertOk();

        $move = fn (string $d) => $this->post(route('amcs-request.reschedule'), ['request_type' => 'amc', 'amc_schedule_meeting_id' => $visit->id, 'new_date' => $d]);
        $before = $visit->scheduled_at;
        $move(today()->subDay()->toDateString());
        $move($amc->contractEnd()->addDay()->toDateString());
        $this->assertSame($before, $visit->refresh()->scheduled_at);
        $move(today()->addDays(7)->toDateString());
        $this->assertSame(today()->addDays(7)->toDateString(), substr($visit->refresh()->scheduled_at, 0, 10));

        $done = fn (array $d) => $this->post(route('amc-services.complete-visit', $visit->id), $d);
        $done([])->assertSessionHasErrors('report');
        $done(['report' => 'Cleaned the fan, all fine'])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 'completed'], [$visit->refresh()->status, $case->refresh()->status]);
        $this->page($amc)->assertSee('Cleaned the fan, all fine')->assertSee('1 of 4')->assertSee('Second Test');
        $this->get(route('amc-services.index', ['status' => 'completed', 'q' => $amc->request_id]))->assertOk()->assertSee('Cleaned the fan');

        // Closed in the engineer app: the completion date is kept as well.
        $next = $amc->amcScheduleMeetings()->where('status', 'scheduled')->orderBy('id')->first();
        $next->status = 'completed';
        $next->save();
        $this->assertNotNull($next->refresh()->completed_at);
    }

    public function test_155_barcode_labels_and_scan(): void
    {
        $amc = $this->contract();
        $this->post(route('amcs-request.device-barcode', $amc->id));
        $code = $amc->amcProducts[0]->refresh()->barcode;
        $this->assertNotEmpty($code);
        $this->get(route('amcs-request.barcode-labels', $amc->id))->assertOk()->assertSee($code)->assertSee('<svg', false);
        $scan = collect(\Route::getRoutes()->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'Warehouse\BarcodeController@lookup'));
        $look = fn () => $this->getJson('/'.$scan->uri().'?code='.$code)->assertOk()->assertSee($amc->request_id);
        $look();

        // The engineer app reads the same label, with the contract and its history.
        auth('staff_api')->forgetUser();
        $token = auth('staff_api')->login($this->engineer);
        $this->getJson("/api/v1/device/scan/{$code}?user_id={$this->engineer->id}&role_id=1", ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.source', 'amc')->assertJsonPath('data.amc_number', $amc->request_id);
        $this->be($this->admin, 'staff_web'); // the API call switched the guard

        // The label stays valid on the renewed contract; the running term is the one shown.
        $this->post(route('amcs-request.renew', $amc->id), ['amc_plan_id' => $amc->amc_plan_id])->assertSessionHasNoErrors();
        $new = Amc::find($amc->refresh()->renewed_to_id);
        $this->assertSame($code, $new->amcProducts()->value('barcode'));
        $look();

        $this->be(Customer::find($amc->customer_id), 'customer_web');
        $this->getJson(route('my-account-amc.barcode-lookup', $amc->id).'?code='.$code)->assertOk()->assertJsonPath('data.barcode_value', $code);
    }

    public function test_156_157_breakdown_request_and_history(): void
    {
        $amc = $this->contract();
        $raise = fn (array $d = []) => $this->post(route('amcs-request.store-breakdown', $amc->id), $d + ['subject' => 'No display', 'description' => 'Screen is black', 'priority' => 'high']);
        $raise(['amc_product_id' => $amc->amcProducts[0]->id])->assertSessionHasNoErrors();
        $raise(); // whole contract
        $raise(['amc_product_id' => AmcProduct::where('amc_id', '!=', $amc->id)->value('id')]); // another contract's device
        $this->assertSame(2, AmcTicket::where('amc_id', $amc->id)->count());
        $ticket = AmcTicket::where('amc_id', $amc->id)->orderBy('id')->first();
        $this->postJson(route('amcs-request.ticket-status', $ticket->id), ['status' => 'resolved'])->assertOk();
        $this->page($amc)->assertSee($ticket->ticket_no)->assertSee('No display')->assertSee('Resolved');
        $amc->update(['request_date' => today()->subYears(2)->toDateString()]);
        $raise();
        $this->assertSame(2, AmcTicket::where('amc_id', $amc->id)->count());
        $this->page($amc)->assertSee($ticket->ticket_no)->assertSee('Visit Schedule')->assertDontSee('Raise Breakdown Request</button>', false);
    }

    public function test_158_159_add_device_and_upgrade_are_billed(): void
    {
        $amc = $this->contract();
        $visit = $amc->amcScheduleMeetings()->orderBy('id')->first();
        $this->post(route('amc-services.assign-visit-engineer'), ['amc_schedule_meeting_id' => $visit->id, 'engineer_id' => $this->engineer->id]);
        $this->post(route('amc-invoices.generate', $amc->id))->assertSessionHasNoErrors();
        $this->post(route('amc-invoices.generate', $amc->id))->assertSessionHasErrors('amc');
        $this->pay($amc, 1180);
        $this->assertSame([[1180.0, 1180.0, 'paid']], $this->invoiced($amc));
        $this->assertSame('paid', $amc->refresh()->payment_status);

        $add = fn (array $d) => $this->post(route('amcs-request.add-device', $amc->id), $d + ['name' => 'NAS', 'sku' => 'SN-77']);
        $add(['charge' => '-5'])->assertSessionHasErrors('charge');
        $add(['charge' => '500'])->assertSessionHasNoErrors();
        $add(['charge' => '500'])->assertSessionHasErrors('name'); // same serial again
        $this->assertSame([1680, 2], [(int) $amc->refresh()->payment_amount, $amc->amcProducts()->count()]);
        $this->assertSame([[1180.0, 1180.0, 'paid'], [500.0, 0.0, 'sent']], $this->invoiced($amc));
        $this->assertSame(2, ServiceRequestProduct::where('service_requests_id', $visit->refresh()->service_request_id)->count());

        $up = fn (AmcPlan $p) => $this->post(route('amcs-request.upgrade', $amc->id), ['amc_plan_id' => $p->id]);
        $up($this->plan(900))->assertSessionHasErrors('amc_plan_id');
        $up($this->plan(3000, 6, 6))->assertSessionHasErrors('amc_plan_id'); // would shorten the contract
        $up($this->plan(2180, 6))->assertSessionHasNoErrors();
        $this->assertSame([[1180.0, 1180.0, 'paid'], [500.0, 0.0, 'sent'], [1000.0, 0.0, 'sent']], $this->invoiced($amc));
        $this->assertCount(6, $this->visits($amc));
        $this->assertLessThanOrEqual($amc->refresh()->contractEnd()->toDateString(), max($this->visits($amc)));

        $this->pay($amc, 700);
        $this->assertSame([[1180.0, 1180.0, 'paid'], [500.0, 500.0, 'paid'], [1000.0, 200.0, 'partially_paid']], $this->invoiced($amc));
        $this->pay($amc, 800);
        $this->assertSame('paid', $amc->refresh()->payment_status);
        $this->page($amc)->assertSee('Device added')->assertSee('Plan upgraded')->assertSee('NAS')->assertSee('SN-77')->assertDontSee('Raise invoice');
        $this->get(route('amc-invoices.index'))->assertOk();
        $this->get(route('amc-invoices.show', AmcInvoiceService::invoices($amc->id)->value('id')))->assertOk();
        $row = app(\App\Services\Accounts\AccountsLedger::class)->invoice("amc:{$amc->id}");
        $this->assertSame([2680.0, 0.0], [(float) $row['total'], (float) $row['balance']]);

        // A cancelled invoice can be raised again.
        $other = $this->contract();
        $this->post(route('amc-invoices.generate', $other->id));
        DB::table('invoices')->where('amc_id', $other->id)->update(['status' => 'cancelled']);
        $this->post(route('amc-invoices.generate', $other->id))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->invoiced($other));
    }

    public function test_160_161_renewal_and_alerts(): void
    {
        $amc = $this->contract();
        $alerts = fn () => app(AlertCenterService::class)->amcRenewals()->pluck('key')->filter(fn ($k) => str_starts_with($k, "amc_renewal:{$amc->id}:"))->values()->all();
        $this->assertSame([], $alerts());
        $amc->update(['request_date' => today()->subMonthsNoOverflow(12)->addDays(20)->toDateString()]);
        $this->assertSame(["amc_renewal:{$amc->id}:due"], $alerts());
        $this->get(route('alerts.index', ['type' => 'amc_renewal']))->assertOk()->assertSee($amc->request_id);
        $this->get(route('amcs-lists.index', ['renewal' => 'renewal_due']))->assertOk()->assertSee($amc->request_id);
        $this->artisan('alerts:daily')->assertSuccessful();
        $told = fn () => $this->owner->notifications()->get()->filter(fn ($x) => str_contains(json_encode($x->data), $amc->request_id))->count();
        $this->assertSame(1, $told());
        $this->artisan('alerts:daily')->assertSuccessful();
        $this->assertSame(1, $told()); // each alert once

        $renew = fn (array $d = []) => $this->post(route('amcs-request.renew', $amc->id), $d + ['amc_plan_id' => $amc->amc_plan_id]);
        $renew(['start_date' => today()->toDateString()])->assertSessionHasErrors('renew'); // overlaps
        $amc->update(['status' => 'cancelled']);
        $renew()->assertSessionHasErrors('renew');
        $this->page($amc)->assertDontSee('Create renewal');
        $amc->update(['status' => 'active']);
        $renew()->assertSessionHasNoErrors();
        $new = Amc::with('amcPlan')->find($amc->refresh()->renewed_to_id);
        $this->assertSame([$amc->contractEnd()->addDay()->toDateString(), 1, 4], [$new->contractStart()->toDateString(), $new->amcProducts()->count(), count($this->visits($new))]);
        $this->assertLessThanOrEqual($new->contractEnd()->toDateString(), max($this->visits($new)));
        $this->assertSame([[1180.0, 0.0, 'sent']], $this->invoiced($new));
        $renew()->assertSessionHasErrors('renew');
        $this->assertSame([], $alerts());
        $this->page($new)->assertSee($amc->request_id);
        $this->get(route('amc-reports.index', ['tab' => 'renewals']))->assertOk();
    }
}
