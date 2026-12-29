<?php

namespace Tests\Feature;

use App\Models\AssignedEngineer;
use App\Models\Customer;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Support\PanelPermission;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** Problems found while running "Crackteck Test Cases.xlsx". See WarehouseTestCase for how to run it. */
class TestCaseFixesTest extends WarehouseTestCase
{
    private function job(Staff $engineer): ServiceRequest
    {
        $case = $this->serviceRequest();
        $case->forceFill(['service_type' => 'quick_service', 'status' => 'assigned_engineer', 'is_engineer_assigned' => 'assigned'])->save();
        ServiceRequestProduct::forceCreate(['service_requests_id' => $case->id, 'name' => 'Real PC', 'description' => 'Fan is noisy', 'service_charge' => 0, 'status' => 'pending']);
        AssignedEngineer::create(['service_request_id' => $case->id, 'engineer_id' => $engineer->id, 'assignment_type' => 'individual', 'assigned_at' => now(), 'status' => 'active']);

        return $case->refresh();
    }

    private function app_(Staff $by, string $path, array $data = [])
    {
        $r = $this->withoutMiddleware()->postJson('/api/v1/'.$path, ['role_id' => 1, 'user_id' => $by->id] + $data);
        $this->withMiddleware();

        return $r;
    }

    /** A staff member whose role has only these permissions. */
    private function limited(array $permissions): Staff
    {
        $role = Role::create(['name' => 'Limited '.(++$this->n), 'guard_name' => 'web'])->givePermissionTo($permissions);

        return $this->staff('Limited')->assignRole($role);
    }

    public function test_only_the_assigned_engineer_can_change_a_job(): void
    {
        $other = $this->staff('Second', 'engineer');
        $case = $this->job($this->engineer);
        $device = $case->products()->first();
        $calls = ['accept' => [], 'send-otp' => [], 'verify-otp' => ['otp' => '1234'], 'case-transfer' => ['engineer_reason' => 'x'],
            'reschedule' => ['reschedule_date' => today()->addDay()->toDateString(), 'engineer_reason' => 'x']];
        foreach ($calls as $path => $data) {
            $this->app_($other, "service-request/{$case->id}/{$path}", $data)->assertStatus(403);
        }
        $this->assertSame(['assigned_engineer', null], [$case->refresh()->status, $case->reschedule_date]);
        $this->app_($this->engineer, "service-request/{$case->id}/accept")->assertOk();
        $this->assertSame('engineer_approved', $case->refresh()->status);

        // The job moved to someone else: the first engineer can no longer change it and the new one is the one who accepts.
        AssignedEngineer::where('service_request_id', $case->id)->update(['status' => 'inactive', 'is_approved_by_engineer' => 0]);
        $new = AssignedEngineer::create(['service_request_id' => $case->id, 'engineer_id' => $other->id, 'assignment_type' => 'individual', 'assigned_at' => now(), 'status' => 'active']);
        $this->app_($this->engineer, "service-request/{$case->id}/accept")->assertStatus(403);
        $this->app_($this->engineer, "service-request/{$case->id}/{$device->id}/submit-diagnosis", ['diagnosis_list' => [['name' => 'Fan', 'status' => 'working']]])->assertStatus(403);
        $this->assertSame(0, DB::table('engineer_diagnosis_details')->where('service_request_id', $case->id)->count());
        $this->app_($other, "service-request/{$case->id}/accept")->assertOk();
        $this->assertTrue($new->refresh()->is_approved_by_engineer);
    }

    public function test_engineer_clock_in_and_out_are_in_the_attendance_list(): void
    {
        $this->app_($this->engineer, 'check-in')->assertOk();
        $row = StaffAttendance::where('staff_id', $this->engineer->id)->sole();
        $this->assertSame('present', $row->status);
        $this->assertNotNull($row->check_in);
        $this->app_($this->engineer, 'check-out')->assertOk();
        $this->assertNotNull($row->refresh()->check_out);
        $this->assertNull($row->session_started_at);
    }

    public function test_reschedule_refuses_past_dates_and_keeps_the_reason(): void
    {
        $case = $this->job($this->engineer);
        $path = "service-request/{$case->id}/reschedule";
        $this->app_($this->engineer, $path, ['reschedule_date' => '2020-01-01', 'engineer_reason' => 'x'])->assertStatus(422);
        $this->assertNull($case->refresh()->reschedule_date);
        $this->app_($this->engineer, $path, ['reschedule_date' => today()->toDateString(), 'engineer_reason' => 'Customer is away'])->assertOk();
        $this->get(route('service-request.view-quick-service-request', $case->id))->assertOk()->assertSee('Visit rescheduled')->assertSee('Reason: Customer is away');
    }

    public function test_track_request_shows_the_real_case(): void
    {
        $case = $this->job($this->engineer);
        $track = fn (string $id) => $this->from(route('track-request.index'))->post(route('track-request.track'), ['service_id' => $id]);
        $track('#'.$case->request_id)->assertOk()->assertSee('Real PC')->assertSee('Fan is noisy')->assertSee('Eng Test')->assertSee('No feedback yet')->assertSee('Case created')
            ->assertDontSee('satuap')->assertDontSee('Server level')->assertDontSee('John Doe')->assertDontSee('AMC Details')->assertDontSee('gstatic');
        $track('NOPE-1')->assertRedirect(route('track-request.index'))->assertSessionHasErrors('service_id');
        foreach (ServiceRequest::latest('id')->limit(40)->pluck('request_id') as $id) {
            $track($id)->assertOk()->assertSee('#'.$id);
        }
    }

    public function test_gst_number_is_checked_and_printed_on_the_amc_invoice(): void
    {
        $data = ['first_name' => 'Gita', 'last_name' => 'Rao', 'phone' => '9111100001', 'email' => 'gita@example.test', 'source_type' => 'admin_panel', 'is_primary' => 0, 'company_name' => 'Gita Traders', 'aadhar_number' => null, 'pan_number' => null,
            'comp_address1' => null, 'comp_address2' => null, 'comp_city' => null, 'comp_state' => null, 'comp_country' => null, 'comp_pincode' => null,
            'branches' => [['branch_name' => 'HO', 'address1' => 'a', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001']]];
        $this->post(route('customer.store'), $data + ['gst_no' => '12345'])->assertSessionHasErrors('gst_no');
        $this->post(route('customer.store'), $data + ['gst_no' => '27ZZZDE1234F1Z5'])->assertSessionHasNoErrors();
        $c = Customer::where('email', 'gita@example.test')->firstOrFail();
        $data['branches'][0]['id'] = DB::table('customer_address_details')->where('customer_id', $c->id)->value('id');
        $this->put(route('customer.update', $c->id), $data + ['gst_no' => '999'])->assertSessionHasErrors('gst_no');
        // An old wrong number does not block other changes.
        DB::table('customer_company_details')->where('customer_id', $c->id)->update(['gst_no' => 'OLD1']);
        $this->put(route('customer.update', $c->id), ['last_name' => 'Shah'] + $data + ['gst_no' => 'OLD1'])->assertSessionHasNoErrors();
        $this->assertSame('Shah', $c->refresh()->last_name);
        DB::table('customer_company_details')->where('customer_id', $c->id)->update(['gst_no' => '27ZZZDE1234F1Z5']);

        $amc = \App\Models\Amc::with(['customerAddress', 'amcPlan', 'amcProducts'])->firstOrFail();
        $amc->setRelation('customer', $c->load('companyDetails'));
        $invoice = new \App\Models\ServiceRequestQuotation;
        $invoice->forceFill(['invoice_type' => 'amc', 'invoice_number' => 'T-1', 'invoice_date' => today(), 'due_date' => today(), 'subtotal' => 1, 'tax_amount' => 1, 'total_amount' => 2, 'paid_amount' => 0, 'notes' => '']);
        $html = view('crm.amc-billing.invoice', compact('invoice', 'amc'))->render();
        $this->assertStringContainsString('27ZZZDE1234F1Z5', $html);
        $this->assertStringContainsString('Gita Traders', $html);
    }

    public function test_every_list_permission_alone_lands_on_a_real_page(): void
    {
        $user = $this->limited(['Customer List', 'Customer View']);
        $this->be($user, 'staff_web');
        $this->assertSame('customer.index', PanelPermission::firstAllowedRoute('CRM'));
        $this->get(route('crm/index'))->assertRedirect(route('customer.index'));

        $bad = $seen = [];
        $role = $user->roles->first();
        foreach (array_keys(config('panel_permissions.modules')) as $module) {
            if (! in_array('List', config("panel_permissions.modules.{$module}"), true)) {
                continue;
            }
            $role->syncPermissions(["{$module} List"]);
            $this->be(Staff::find($user->id), 'staff_web');
            $landing = PanelPermission::firstAllowedRoute(PanelPermission::panelOf($module));
            if (! $landing || isset($seen[$landing])) {
                continue;
            }
            $seen[$landing] = true;
            $r = $this->get(route($landing));
            if ($r->isRedirect() && str_contains($r->headers->get('Location'), '/demo/')) {
                continue; // an old Accounts screen that forwards to its new one
            }
            if ($r->getStatusCode() !== 200 || ! str_contains((string) $r->headers->get('Content-Type'), 'text/html')) {
                $bad[] = "{$module}: {$landing} {$r->getStatusCode()} {$r->headers->get('Content-Type')}";
            }
        }
        $this->assertSame([], $bad);
        $this->assertGreaterThan(30, count($seen));
    }

    public function test_customer_buttons_follow_the_permissions(): void
    {
        preg_match('~/view-customer/(\d+)~', $this->get(route('customer.index'))->assertOk()->getContent(), $m);
        $id = $m[1];
        $edit = route('customer.edit', $id);
        $delete = route('customer.delete', $id);
        $this->be($this->limited(['Customer List', 'Customer View']), 'staff_web');
        $this->get(route('customer.index'))->assertOk()->assertSee(route('customer.view', $id))->assertDontSee($edit)->assertDontSee($delete)->assertDontSee('Add New Customer');
        $this->get(route('customer.view', $id))->assertOk()->assertDontSee($edit);
        $this->be($this->limited(['Customer List', 'Customer View', 'Customer Edit', 'Customer Delete', 'Customer Create']), 'staff_web');
        $this->get(route('customer.index'))->assertOk()->assertSee($edit)->assertSee($delete)->assertSee('Add New Customer');
        $this->get(route('customer.view', $id))->assertOk()->assertSee($edit);
    }

    public function test_part_price_is_sent_only_after_the_warehouse_approved(): void
    {
        $case = $this->job($this->engineer);
        $part = Part::forceCreate(['request_id' => $case->id, 'product_id' => $case->products()->value('id'), 'engineer_id' => $this->engineer->id, 'part_id' => $this->product()->id, 'requested_quantity' => 1, 'request_type' => 'request_part', 'status' => 'pending', 'justification' => 'Broken']);
        $price = ['chargeable' => 1, 'unit_price' => 1000, 'tax_percent' => 18];
        $page = fn () => $this->get(route('spare-parts-requests.view', $part->id))->assertOk();
        $page()->assertSee('Approve the request in the warehouse first')->assertDontSee('Send quotation to customer');
        $this->post(route('spare-parts.quote', $part->id), $price)->assertSessionHasErrors('quote');
        $this->assertNull($part->refresh()->quote_sent_at);
        $part->update(['status' => 'warehouse_approved']);
        $page()->assertSee('Send quotation to customer');
        $this->post(route('spare-parts.quote', $part->id), $price)->assertSessionHasNoErrors();
        $this->assertEquals(1180, $part->refresh()->quoted_amount);
    }
}
