<?php

namespace Tests\Feature;

use App\Jobs\SendFcmNotification;
use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnOrder;
use App\Models\Staff;
use Illuminate\Support\Facades\Bus;

/** Who may deliver an order, and changing that person. See WarehouseTestCase for how to run it. */
class OrderAssignmentTest extends WarehouseTestCase
{
    private function order_(string $status = 'admin_approved', string $installation = 'no', ?Staff $person = null): Order
    {
        $c = Customer::forceCreate(['customer_code' => 'CO-'.(++$this->n), 'first_name' => 'Buyer', 'email' => "o{$this->n}@example.test"]);
        $address = CustomerAddressDetail::forceCreate(['customer_id' => $c->id, 'branch_name' => 'Home', 'address1' => '1 Test Road', 'address2' => 'Near Park', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001'])->id;
        $o = Order::create(['shipping_address_id' => $address, 'billing_address_id' => $address, 'customer_id' => $c->id, 'order_number' => 'TST-ORD-'.$this->n, 'total_items' => 1, 'subtotal' => 150, 'total_amount' => 150, 'payment_status' => 'pending', 'status' => $status, 'source_platform' => 'admin_panel', 'billing_same_as_shipping' => true]
            + ($person ? ['assigned_person_type' => $person->staff_role, 'assigned_person_id' => $person->id] : []));
        $p = $this->product('non_serialized');
        OrderItem::forceCreate(['order_id' => $o->id, 'product_id' => $p->id, 'product_name' => $p->product_name, 'product_sku' => $p->sku, 'hsn_code' => '8471', 'quantity' => 1, 'unit_price' => 150, 'line_total' => 150, 'installation' => $installation]);

        return $o;
    }

    private function assign(Order $o, array $data)
    {
        return $this->putJson(route('order.assign-person', $o->id), $data);
    }

    private function history(Order $o): string
    {
        return $o->statusLogs()->get()->pluck('note')->implode(' | ');
    }

    public function test_wrong_assignments_are_refused(): void
    {
        $man = $this->staff('Dev', 'delivery_man');
        $gone = $this->staff('Gone', 'delivery_man');
        $gone->forceFill(['status' => 'inactive'])->save();
        $o = $this->order_();
        foreach ([['assigned_person_type' => 'delivery_man'], ['assigned_person_type' => 'engineer', 'delivery_man_id' => $man->id], ['person_id' => 999999], ['person_id' => $this->other->id], ['person_id' => $gone->id]] as $data) {
            $this->assign($o, $data)->assertStatus(422)->assertJson(['success' => false]);
        }
        $this->assertSame(['admin_approved', null], [$o->refresh()->status, $o->assigned_person_id]);

        $install = $this->order_('admin_approved', 'yes');
        $this->assign($install, ['person_id' => $man->id])->assertStatus(422);
        $this->assign($install, ['person_id' => $this->engineer->id])->assertOk();
        $this->assertSame('engineer', $install->refresh()->assigned_person_type);

        foreach (['pending', 'product_taken', 'delivered', 'cancelled'] as $status) {
            $x = $this->order_($status);
            $this->assign($x, ['person_id' => $man->id])->assertStatus(422);
            $this->assertSame([$status, null], [$x->refresh()->status, $x->assigned_person_id]);
        }
    }

    public function test_assign_and_change_person_with_history_and_alerts(): void
    {
        [$a, $b] = [$this->staff('First', 'delivery_man'), $this->staff('Second', 'delivery_man')];
        $o = $this->order_();
        $this->get(route('delivery.order', ['q' => $o->order_number]))->assertOk()->assertSee('name="person_id"', false)->assertSee('First Test');
        $this->from(route('delivery.order'))->put(route('order.assign-person', $o->id), ['person_id' => $a->id])->assertRedirect(route('delivery.order'))->assertSessionHasNoErrors();
        $this->assertSame(['assigned_delivery_man', $a->id], [$o->refresh()->status, (int) $o->assigned_person_id]);
        $this->assertStringContainsString('Assigned to First Test', $this->history($o));
        $this->assertStringContainsString($o->order_number, json_encode($a->notifications()->first()?->data));
        Bus::assertDispatched(SendFcmNotification::class);

        $this->assign($o, ['person_id' => $a->id])->assertStatus(422);
        $this->assign($o, ['person_id' => $b->id])->assertStatus(422); // no reason
        $o->update(['status' => 'order_accepted', 'accepted_at' => now()]);
        $this->get(route('delivery.order', ['q' => $o->order_number]))->assertOk()->assertSee('Change person');
        $this->get(route('order.view', $o->id))->assertOk()->assertSee('Change Delivery Person');
        $this->assign($o, ['assigned_person_type' => 'delivery_man', 'delivery_man_id' => $b->id, 'note' => 'First is ill'])->assertOk();
        $o->refresh();
        $this->assertSame(['assigned_delivery_man', $b->id, null], [$o->status, (int) $o->assigned_person_id, $o->accepted_at]);
        $this->assertStringContainsString('Changed from First Test to Second Test: First is ill', $this->history($o));
        $this->assertSame([2, 1], [$a->notifications()->count(), $b->notifications()->count()]);

        // Same stage: the change must be in the history as well.
        $this->assign($o, ['person_id' => $a->id, 'note' => 'Back again'])->assertOk();
        $this->assertStringContainsString('Changed from Second Test to First Test: Back again', $this->history($o));

        $o->update(['status' => 'order_accepted']);
        $this->post(route('delivery.order-status', $o->id), ['status' => 'admin_approved', 'note' => 'Van broken'])->assertSessionHasNoErrors();
        $this->assertSame(['admin_approved', null], [$o->refresh()->status, $o->assigned_person_id]);
        $this->assertSame('Delivery taken back', $a->notifications()->get()->pluck('data.title')->first(fn ($t) => $t === 'Delivery taken back'));
    }

    public function test_status_cannot_skip_the_delivery_person(): void
    {
        $o = $this->order_();
        foreach (['assigned_delivery_man', 'order_accepted', 'product_taken'] as $status) {
            $this->postJson(route('order.update-status', $o->id), ['status' => $status])->assertStatus(422);
        }
        $this->assertSame('admin_approved', $o->refresh()->status);
        $this->postJson(route('order.update-status', $o->id), ['status' => 'admin_approved', 'expected_delivery_date' => today()->addDay()->toDateString()])->assertOk();
        $this->assign($o, ['person_id' => $this->engineer->id])->assertOk();
        $this->postJson(route('order.update-status', $o->id), ['status' => 'order_accepted'])->assertOk();
        $this->get(route('order.edit', $o->id))->assertOk();
    }

    public function test_return_pickup_keeps_the_person_who_delivered(): void
    {
        [$a, $b] = [$this->staff('First', 'delivery_man'), $this->staff('Second', 'delivery_man')];
        $o = $this->order_('delivered', 'no', $a);
        $r = ReturnOrder::forceCreate(['return_order_number' => 'RT-'.$this->n, 'order_number' => $o->order_number, 'customer_id' => $o->customer_id, 'order_item_id' => $o->orderItems()->value('id'), 'product_id' => $o->orderItems()->value('product_id'), 'status' => 'pending']);
        $this->assign($o, ['assigned_person_type' => 'delivery_man'])->assertStatus(422);
        $this->assign($o, ['assigned_person_type' => 'delivery_man', 'delivery_man_id' => $b->id])->assertOk();
        $this->assertSame([$b->id, 'assigned'], [(int) $r->refresh()->delivery_man_id, $r->status]);
        $this->assertSame([$a->id, 'delivered'], [(int) $o->refresh()->assigned_person_id, $o->status]);
        $this->assertSame(1, $b->notifications()->count());
    }
}
