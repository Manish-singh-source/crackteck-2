<?php

namespace Tests\Feature;

use App\Models\AssignedEngineer;
use App\Models\CashReceived;
use App\Models\Customer;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestQuotation;
use App\Models\Staff;
use App\Services\CashHandoverCode;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Customer sign-off before closure, job bill, cash on delivery with OTP and cash handover code. */
class EngineerSignoffCashTest extends TestCase
{
    use DatabaseTransactions;

    private Staff $engineer;

    private Staff $other;

    public function createApplication()
    {
        $app = parent::createApplication();
        if ($db = getenv('WAREHOUSE_TEST_DB')) {
            $app['config']->set(['database.default' => 'mysql', 'database.connections.mysql.database' => $db]);
        }

        return $app;
    }

    protected function setUp(): void
    {
        if (! getenv('WAREHOUSE_TEST_DB')) {
            $this->markTestSkipped('Set WAREHOUSE_TEST_DB to a migrated copy of the MySQL database.');
        }
        parent::setUp();
        Storage::fake('public');
        Http::fake(['*' => Http::response(['return' => true, 'request_id' => 'x'])]);
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\SendFcmNotification::class]);
        $this->seed(PermissionSeeder::class);
        $this->engineer = $this->staff('engineer');
        $this->other = $this->staff('engineer');
    }

    public function test_job_cannot_close_without_sign_off_then_closes_with_it(): void
    {
        config(['engineer.require_customer_signoff' => true]);
        [$case, $device] = $this->job();
        $diagnosis = ['role_id' => 1, 'diagnosis_list' => [['name' => 'Earthing check', 'status' => 'working', 'report' => 'ok']]];

        $this->api("service-request/{$case->id}/{$device->id}/submit-diagnosis", $diagnosis)->assertStatus(422);
        $this->assertSame('in_progress', $case->refresh()->status);

        $signoff = ['signed_by' => 'Ravi', 'signature' => UploadedFile::fake()->image('s.png'), 'rating' => 4, 'final_testing_done' => '1', 'demo_done' => '1'];
        $this->api("engineer/jobs/{$case->id}/signoff", $signoff, $this->other)->assertForbidden();
        $this->api("engineer/jobs/{$case->id}/signoff", ['demo_done' => '0'] + $signoff)->assertStatus(422);
        $this->api("engineer/jobs/{$case->id}/signoff", $signoff)->assertOk()->assertJsonPath('data.rating', 4);

        $this->api("service-request/{$case->id}/{$device->id}/submit-diagnosis", $diagnosis)->assertOk();
        $case->refresh();
        $this->assertSame('completed', $case->status);
        $this->assertNotNull($case->work_completed_at, 'completion time is logged by the real flow');
        $html = view('crm.service-request.partials.field-log', ['sr' => $case])->render();
        $this->assertStringContainsString('Customer Sign-off', $html);
        $this->assertStringContainsString('Ravi', $html);
    }

    public function test_job_records_slip_handover_report_and_history(): void
    {
        [$case, $device] = $this->job();
        $url = "engineer/jobs/{$case->id}";
        $pickup = \App\Models\ServiceRequestProductPickup::create([
            'request_id' => $case->id, 'product_id' => $device->id, 'reason' => 'Board fault', 'status' => 'picked', 'engineer_id' => AssignedEngineer::where('service_request_id', $case->id)->value('id'),
            'assigned_person_type' => 'engineer', 'assigned_person_id' => $this->engineer->id, 'picked_at' => now(),
        ]);
        $this->api("service-request/{$case->id}/{$device->id}/submit-diagnosis", ['role_id' => 1, 'diagnosis_list' => [['name' => 'Earthing check', 'status' => 'working', 'report' => 'ok']]])->assertOk();

        $this->api("{$url}/records", null, $this->other)->assertForbidden();
        $data = $this->api("{$url}/records", null)->assertOk()->json('data');
        $this->assertStringStartsWith('PS-', $data['pickups'][0]['slip_number']);
        $this->assertTrue($data['pickups'][0]['can_hand_over']);
        $this->assertNull($data['amc_visit']);

        foreach ([$data['report_url'], $data['pickups'][0]['slip_url']] as $link) {
            $response = $this->get($link)->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent());
            $this->get(preg_replace('/signature=\w+/', 'signature=bad', $link))->assertForbidden();
        }

        $this->api("{$url}/pickups/{$pickup->id}/handover", ['note' => 'Given to workshop desk'])->assertOk()
            ->assertJsonPath('data.pickups.0.can_hand_over', false);
        $this->assertNotNull($pickup->refresh()->handed_over_at);
        $this->api("{$url}/pickups/{$pickup->id}/handover", ['note' => 'again'])->assertStatus(422);
        $this->api("{$url}/maintenance-log", ['note' => 'Cleaned the filters'])->assertStatus(422);

        \App\Models\AmcScheduleMeeting::forceCreate(['amc_id' => \App\Models\Amc::value('id'), 'service_request_id' => $case->id, 'visits_count' => 1, 'scheduled_at' => now(), 'status' => 'scheduled']);
        $this->api("{$url}/maintenance-log", ['note' => 'Cleaned the filters'])->assertOk();
        $log = $this->api("{$url}/maintenance-log", ['note' => 'Replaced the cable'])->assertOk()->json('data.amc_visit.log');
        $this->assertStringContainsString('Cleaned the filters', $log);
        $this->assertStringContainsString('Replaced the cable', $log);
    }

    public function test_cash_is_collected_with_otp_and_handed_over_with_code(): void
    {
        [$case] = $this->job();
        ServiceRequestQuotation::updateOrCreate(['request_id' => $case->id], ['grand_total' => 500, 'subtotal' => 500, 'paid_amount' => 0]);
        $url = "engineer/jobs/{$case->id}";

        $this->api("{$url}/billing", null)->assertOk()->assertJsonPath('data.due', 500)->assertJsonPath('data.status', 'pending');
        $this->api("{$url}/billing", null, $this->other)->assertForbidden();
        $this->api("{$url}/collect-cash", ['otp' => '1234', 'amount' => 100])->assertStatus(422);
        $otp = $this->api("{$url}/cash-otp", [])->assertOk()->json('otp');
        $this->api("{$url}/collect-cash", ['otp' => $otp === '1111' ? '2222' : '1111', 'amount' => 100])->assertStatus(422);
        $this->api("{$url}/collect-cash", ['otp' => $otp, 'amount' => 900])->assertStatus(422);
        $this->api("{$url}/collect-cash", ['otp' => $otp, 'amount' => 200])->assertOk()->assertJsonPath('data.due', 300)->assertJsonPath('data.status', 'partially_paid');

        $entry = CashReceived::where('service_request_id', $case->id)->sole();
        $code = CashHandoverCode::for($entry);
        $this->api('engineer/cash-in-hand', null)->assertOk()->assertJsonPath('data.in_hand', 200)->assertJsonPath('data.entries.0.handover_code', $code);
        $this->api('engineer/cash-in-hand', null, $this->other)->assertOk()->assertJsonPath('data.in_hand', 0);

        $owner = $this->staff('staff')->assignRole('Super Admin');
        $this->be($owner, 'staff_web');
        $this->post(route('cash-received.mark-received', $entry->id), ['handover_code' => 'wrong']);
        $this->assertSame('customer_paid', $entry->refresh()->status);
        $this->get(route('cash-received.view', $entry->id))->assertOk()->assertSee('handover_code', false);
        $this->post(route('cash-received.mark-received', $entry->id), ['handover_code' => $code]);
        $this->assertSame('received', $entry->refresh()->status);
    }

    /** @return array{ServiceRequest, ServiceRequestProduct} */
    private function job(): array
    {
        $n = random_int(100000, 999999);
        $c = Customer::forceCreate(['customer_code' => "C-{$n}", 'first_name' => 'Cust', 'email' => "c{$n}@example.test", 'phone' => "9{$n}000"]);
        $case = ServiceRequest::forceCreate(['request_id' => "SR-{$n}", 'customer_id' => $c->id, 'request_date' => today(), 'request_source' => 'system', 'status' => 'in_progress', 'service_type' => 'quick_service', 'is_engineer_assigned' => 'assigned']);
        AssignedEngineer::forceCreate(['service_request_id' => $case->id, 'engineer_id' => $this->engineer->id, 'status' => 'active', 'assignment_type' => 'individual', 'assigned_at' => now()]);

        return [$case, ServiceRequestProduct::forceCreate(['service_requests_id' => $case->id, 'name' => 'Laptop', 'status' => 'in_progress'])];
    }

    private function staff(string $role): Staff
    {
        $n = random_int(100000, 999999);

        return Staff::forceCreate(['staff_code' => "T-{$n}", 'staff_role' => $role, 'first_name' => 'T', 'last_name' => 'T', 'email' => "t{$n}@example.test", 'phone' => "8000{$n}", 'status' => 'active']);
    }

    /** POST with $data, GET when it is null. */
    private function api(string $uri, ?array $data, ?Staff $as = null): \Illuminate\Testing\TestResponse
    {
        $as ??= $this->engineer;
        auth('staff_api')->forgetUser();
        $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer '.auth('staff_api')->login($as)];
        $url = "/api/v1/{$uri}?user_id={$as->id}&role_id=1";

        return $data === null ? $this->get($url, $headers) : $this->post($url, $data + ['user_id' => $as->id, 'role_id' => 1], $headers);
    }
}
