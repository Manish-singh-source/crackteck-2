<?php

namespace Tests\Feature;

use App\Models\AssignedEngineer;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Customer;
use App\Models\ServiceRequest;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** GPS and photo on punch-in / out, job start place and time log, shown in the CRM. */
class EngineerFieldEvidenceTest extends TestCase
{
    use DatabaseTransactions;

    private Staff $admin;

    private Staff $engineer;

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
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\SendFcmNotification::class]);
        $this->seed(PermissionSeeder::class);
        $this->admin = $this->staff('Asha', 'staff')->assignRole('Super Admin');
        $this->engineer = $this->staff('Eng', 'engineer');
    }

    public function test_punch_in_and_out_keep_position_and_photo(): void
    {
        $gps = ['role_id' => 1, 'latitude' => '18.5204300', 'longitude' => '73.8567400'];

        $this->api('check-in', $this->engineer, $gps + ['photo' => UploadedFile::fake()->image('me.jpg')])->assertOk();
        $day = StaffAttendance::where('staff_id', $this->engineer->id)->sole();
        $this->assertEquals(18.52043, (float) $day->check_in_latitude);
        Storage::disk('public')->assertExists($day->check_in_photo);

        $this->api('check-out', $this->engineer, ['role_id' => 1, 'latitude' => '19.0000000', 'longitude' => '73.0000000'])->assertOk();
        $this->assertEquals(19.0, (float) $day->refresh()->check_out_latitude);

        // A later punch-in the same day does not replace the first one
        $this->api('check-in', $this->engineer, ['role_id' => 1, 'latitude' => '10', 'longitude' => '10'])->assertOk();
        $this->assertEquals(18.52043, (float) $day->refresh()->check_in_latitude);

        $this->be($this->admin, 'staff_web');
        $this->get(route('attendance.index'))->assertOk()->assertSee('18.5204300,73.8567400', false);
    }

    public function test_old_app_without_position_still_punches_in_and_bad_values_are_refused(): void
    {
        $this->api('check-in', $this->engineer, ['role_id' => 1, 'latitude' => '200', 'longitude' => '10'])->assertStatus(422);
        $this->api('check-in', $this->engineer, ['role_id' => 1])->assertOk();
        $this->assertNull(StaffAttendance::where('staff_id', $this->engineer->id)->sole()->check_in_latitude);
    }

    public function test_job_start_and_completion_are_logged(): void
    {
        $sr = $this->serviceRequest();
        $sr->forceFill(['status' => 'engineer_approved', 'otp' => '4321', 'otp_expiry' => now()->addMinutes(5)])->save();
        AssignedEngineer::forceCreate(['service_request_id' => $sr->id, 'engineer_id' => $this->engineer->id, 'status' => 'active', 'assignment_type' => 'individual', 'assigned_at' => now()]);

        $this->api("service-request/{$sr->id}/verify-otp", $this->engineer, ['role_id' => 1, 'otp' => '4321', 'latitude' => '18.5', 'longitude' => '73.8'])->assertOk();
        $sr->refresh();
        $this->assertNotNull($sr->work_started_at);
        $this->assertNull($sr->work_completed_at);
        $this->assertEquals(18.5, (float) $sr->start_latitude);

        $sr->status = 'completed';
        $sr->save();
        $this->assertNotNull($sr->refresh()->work_completed_at);

        $html = view('crm.service-request.partials.field-log', ['sr' => $sr])->render();
        $this->assertStringContainsString('Job Time Log', $html);
        $this->assertStringContainsString('18.5000000,73.8000000', $html);
    }

    private function staff(string $name, string $role): Staff
    {
        $n = random_int(100000, 999999);

        return Staff::forceCreate(['staff_code' => "TST-{$n}", 'staff_role' => $role, 'first_name' => $name, 'last_name' => 'Test', 'email' => "tst{$n}@example.test", 'phone' => "8000{$n}", 'status' => 'active']);
    }

    private function serviceRequest(): ServiceRequest
    {
        $n = random_int(100000, 999999);
        $c = Customer::forceCreate(['customer_code' => "CT-{$n}", 'first_name' => 'Cust', 'email' => "c{$n}@example.test"]);

        return ServiceRequest::forceCreate(['request_id' => "SR-T{$n}", 'customer_id' => $c->id, 'request_date' => today(), 'request_source' => 'system', 'status' => 'active']);
    }

    private function api(string $uri, Staff $as, array $data): \Illuminate\Testing\TestResponse
    {
        auth('staff_api')->forgetUser();

        return $this->post("/api/v1/{$uri}?user_id={$as->id}", $data + ['user_id' => $as->id], ['Accept' => 'application/json', 'Authorization' => 'Bearer '.auth('staff_api')->login($as)]);
    }
}
