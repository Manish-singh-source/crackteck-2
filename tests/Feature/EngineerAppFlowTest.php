<?php

namespace Tests\Feature;

use App\Models\AssignedEngineer;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\Staff;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Every call the engineer app makes, in the order a working day goes. */
class EngineerAppFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function createApplication()
    {
        $app = parent::createApplication();
        if ($db = getenv('WAREHOUSE_TEST_DB')) {
            $app['config']->set(['database.default' => 'mysql', 'database.connections.mysql.database' => $db]);
        }

        return $app;
    }

    public function test_a_working_day_in_the_engineer_app(): void
    {
        if (! getenv('WAREHOUSE_TEST_DB')) {
            $this->markTestSkipped('Set WAREHOUSE_TEST_DB to a migrated copy of the MySQL database.');
        }
        Storage::fake('public');
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\SendFcmNotification::class]);
        $this->seed(PermissionSeeder::class);

        $n = random_int(100000, 999999);
        $eng = Staff::forceCreate(['staff_code' => "E-{$n}", 'staff_role' => 'engineer', 'first_name' => 'Eng', 'last_name' => 'T', 'email' => "e{$n}@example.test", 'phone' => "8111{$n}", 'status' => 'active', 'password' => Hash::make('secret-123')]);
        $other = Staff::forceCreate(['staff_code' => "F-{$n}", 'staff_role' => 'engineer', 'first_name' => 'Other', 'last_name' => 'T', 'email' => "f{$n}@example.test", 'phone' => "8222{$n}", 'status' => 'active']);
        $c = Customer::forceCreate(['customer_code' => "C-{$n}", 'first_name' => 'Cust', 'email' => "c{$n}@example.test", 'phone' => "8333{$n}"]);
        $part = Product::first();

        $case = function (string $status) use ($c, $eng) {
            $sr = ServiceRequest::forceCreate(['request_id' => 'SR-'.random_int(100000, 999999), 'customer_id' => $c->id, 'request_date' => today(), 'visit_date' => today(), 'request_source' => 'system', 'status' => $status, 'service_type' => 'quick_service', 'is_engineer_assigned' => 'assigned']);
            AssignedEngineer::forceCreate(['service_request_id' => $sr->id, 'engineer_id' => $eng->id, 'status' => 'active', 'assignment_type' => 'individual', 'assigned_at' => now()]);
            $p = ServiceRequestProduct::forceCreate(['service_requests_id' => $sr->id, 'name' => 'Laptop', 'status' => 'processing']);

            return [$sr, $p];
        };
        [$a, $ap] = $case('assigned_engineer');
        [$b] = $case('assigned_engineer');
        [$d] = $case('assigned_engineer');
        [$done] = $case('completed');

        // expected status is checked for every call, with the body shown when it differs
        $say = function (string $label, $r, int $expect = 200) {
            $this->assertSame($expect, $r->status(), $label.': '.mb_substr((string) $r->getContent(), 0, 300));

            return $r;
        };
        $call = function (string $method, string $uri, array $data = [], ?Staff $as = null) use ($eng) {
            $as ??= $eng;
            auth('staff_api')->forgetUser();
            $q = http_build_query(['user_id' => $as->id, 'role_id' => 1]);
            $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer '.auth('staff_api')->login($as)];
            $url = "/api/v1/{$uri}".(str_contains($uri, '?') ? '&' : '?').$q;

            return $method === 'GET' ? $this->get($url, $headers) : $this->post($url, $data + ['user_id' => $as->id, 'role_id' => 1], $headers);
        };

        $say('login', $this->postJson('/api/v1/email-pass-login', ['email' => $eng->email, 'password' => 'secret-123', 'role_id' => 1]));
        $say('dashboard', $call('GET', 'dashboard'));
        $say('profile', $call('GET', 'profile'));
        $say('jobs', $call('GET', 'service-requests'));
        $say('job detail', $call('GET', "service-request/{$a->id}"));
        $say('job detail (another engineer)', $call('GET', "service-request/{$a->id}", [], $other), 403);
        $say('product (another engineer)', $call('GET', "service-request/{$a->id}/{$ap->id}", [], $other), 403);
        $say('product detail', $call('GET', "service-request/{$a->id}/{$ap->id}"));
        $say('accept', $call('POST', "service-request/{$a->id}/accept"));
        $say('reschedule', $call('POST', "service-request/{$b->id}/reschedule", ['reschedule_date' => today()->addDay()->toDateString(), 'engineer_reason' => 'Customer asked']));
        $say('case transfer', $call('POST', "service-request/{$d->id}/case-transfer", ['engineer_reason' => 'Out of my area']));
        // The SMS gateway is not configured locally, so the code is set directly.
        $a->refresh()->forceFill(['otp' => '4321', 'otp_expiry' => now()->addMinutes(5)])->save();
        $say('verify job OTP', $call('POST', "service-request/{$a->id}/verify-otp", ['otp' => '4321']));
        $say('diagnosis list', $call('GET', "service-request/{$a->id}/{$ap->id}/diagnosis-list"));
        $say('request part', $call('POST', "service-request/{$a->id}/{$ap->id}/request-part", ['part_id' => $part?->id, 'quantity' => 1, 'justification' => 'Screen is cracked badly']), 201);
        $say('submit diagnosis', $call('POST', "service-request/{$a->id}/{$ap->id}/submit-diagnosis", ['diagnosis_list' => [['name' => 'Earthing check', 'status' => 'working', 'report' => 'ok']], 'work_performed' => 'Cleaned', 'before_photos' => ['device' => UploadedFile::fake()->image('b.jpg')], 'after_photos' => ['device' => UploadedFile::fake()->image('a.jpg')], 'diagnosis_videos' => [UploadedFile::fake()->create('v.mp4', 100, 'video/mp4')]]));
        $open = $say('open jobs', $call('GET', 'service-requests'))->json('serviceRequests.*.id');
        $this->assertNotContains($done->id, $open);
        $all = $say('all jobs', $call('GET', 'service-requests?include_completed=1'))->json('serviceRequests.*.id');
        $this->assertContains($done->id, $all);
        // A pickup keeps the engineer's reason, taken from the last diagnosis item too.
        [$pk, $pkp] = $case('in_progress');
        $say('pickup diagnosis', $call('POST', "service-request/{$pk->id}/{$pkp->id}/submit-diagnosis", ['diagnosis_list' => [['name' => 'Fan', 'status' => 'working', 'report' => 'ok'], ['name' => 'Motherboard', 'status' => 'picking', 'report' => 'needs bench repair']]]));
        $this->assertSame('Motherboard: needs bench repair', \App\Models\ServiceRequestProductPickup::where('request_id', $pk->id)->value('reason'));
        $say('field issue create', $call('POST', 'field-issue', ['service_request_id' => $a->id, 'service_request_product_id' => $ap->id, 'issue_type' => 'Software', 'issue_description' => 'Need help', 'priority' => 'high']));
        $say('field issue create (no notes)', $call('POST', 'field-issue', ['service_request_id' => $a->id, 'service_request_product_id' => $ap->id, 'issue_type' => 'Software']));
        $say('field issue list', $call('GET', 'field-issues'));
        $issue = \App\Models\FieldIssue::where('field_executive_id', $eng->id)->value('id');
        $say('field issue (another engineer)', $call('GET', "field-issue/{$issue}", [], $other), 404);
        $say('product list', $call('GET', 'products'));
        $say('stock request', $call('POST', 'stock-in-hand/request', ['part_id' => $part?->id, 'requested_quantity' => 2]), 201);
        $say('stock in hand', $call('GET', 'stock-in-hand/list'));
        $say('my stock', $call('GET', 'my-stock'));
        $say('handovers', $call('GET', 'stock-handovers'));
        $say('check-in', $call('POST', 'check-in', ['role_id' => 1]));
        $say('check-out', $call('POST', 'check-out', ['role_id' => 1]));
        $say('attendance history', $call('GET', 'attendance'));
        $say('reimbursement add', $call('POST', 'staff-reimbursements/', ['amount' => 100, 'reason' => 'Travel', 'receipt' => UploadedFile::fake()->image('r.jpg')]), 201);
        $say('reimbursement list', $call('GET', 'staff-reimbursements'));
        $id = \App\Models\StaffWallet::where('staff_id', $eng->id)->value('id');
        $say('reimbursement detail', $call('GET', "staff-reimbursements/{$id}"));
        $say('reimbursement (another engineer)', $call('GET', "staff-reimbursements/{$id}", [], $other), 404);
        \App\Models\Feedback::forceCreate(['customer_id' => $c->id, 'service_id' => $a->id, 'rating' => 5, 'comments' => 'Good']);
        $fb = $say('feedback list', $call('GET', 'get-all-feedback'))->json('data');
        $this->assertCount(1, $fb);
        $say('feedback detail', $call('GET', "get-feedback/{$fb[0]['id']}"));
        $say('feedback (another engineer)', $call('GET', "get-feedback/{$fb[0]['id']}", [], $other), 404);
        $say('cash received list', $call('GET', 'cash-received'));
        $say('pickup list', $call('GET', 'pickup-requests'));
        $say('return list', $call('GET', 'return-requests'));
        $say('part request list', $call('GET', 'part-requests'));
        $say('orders', $call('GET', 'orders'));
        $say('notifications', $call('GET', 'notifications'));
        $say('customer chats', $call('GET', 'staff-chats'));
        $say('logout', $call('POST', 'logout'));
    }
}
