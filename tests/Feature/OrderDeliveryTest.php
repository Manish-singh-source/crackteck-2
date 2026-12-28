<?php

namespace Tests\Feature;

use App\Models\CashReceived;
use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\EcommerceProduct;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ReturnOrder;
use App\Models\Staff;
use App\Models\StockDelivery;
use App\Models\StockReturn;
use App\Services\BranchStockService;
use App\Services\OrderStock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Delivery of online orders: proof, cash, failed attempts, and the stock they take. See WarehouseTestCase for how to run it. */
class OrderDeliveryTest extends WarehouseTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private Staff $man;

    private Staff $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['return' => true])]);
        $this->man = $this->staff('Man', 'delivery_man');
        $this->owner = $this->staff('Owner')->assignRole('Super Admin');
    }

    private function customer(): Customer
    {
        return Customer::forceCreate(['customer_code' => 'CD-'.(++$this->n), 'first_name' => 'Buyer', 'phone' => (string) (9111100000 + $this->n), 'email' => "d{$this->n}@example.test"]);
    }

    private function newOrder(string $status, ?Product $p = null, string $pay = 'cod', int $qty = 1): Order
    {
        $c = $this->customer();
        $a = CustomerAddressDetail::forceCreate(['customer_id' => $c->id, 'branch_name' => 'Home', 'address1' => 'x', 'address2' => 'y', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001'])->id;
        $o = Order::create(['shipping_address_id' => $a, 'billing_address_id' => $a, 'customer_id' => $c->id, 'order_number' => 'TD-'.$this->n, 'total_items' => 1, 'subtotal' => 150 * $qty, 'total_amount' => 150 * $qty, 'payment_status' => 'pending', 'status' => $status, 'source_platform' => 'admin_panel', 'billing_same_as_shipping' => true, 'assigned_person_type' => 'delivery_man', 'assigned_person_id' => $this->man->id]);
        $real = $p;
        $p ??= $this->product('non_serialized');
        OrderItem::forceCreate(['order_id' => $o->id, 'product_id' => $p->id, 'product_name' => $p->product_name, 'product_sku' => $p->sku, 'hsn_code' => '1', 'quantity' => $qty, 'unit_price' => 150, 'line_total' => 150 * $qty]);
        OrderPayment::forceCreate(['order_id' => $o->id, 'payment_id' => 'P'.$this->n, 'transaction_id' => 'T'.$this->n, 'payment_method' => $pay, 'payment_gateway' => 'cash_on_delivery', 'amount' => 150 * $qty, 'currency' => 'INR', 'status' => 'pending']);
        if ($real) {
            // As when the order is placed on the website or in the panel.
            $take = new \ReflectionMethod(\App\Http\Controllers\OrderController::class, 'updateProductQuantities');
            BranchStockService::forDocument($o, 'order', fn () => $take->invoke(app(\App\Http\Controllers\OrderController::class), $o->load('orderItems.product')));
        }

        return $o->refresh();
    }

    /** A call of the staff app, signed in as $by. */
    private function app_(string $path, array $data = [], ?Staff $by = null)
    {
        $by ??= $this->man;
        $route = collect(\Route::getRoutes()->getRoutes())->first(fn ($r) => str_ends_with($r->uri(), preg_replace('#^order/\d+/#', 'order/{order_id}/', $path)) && in_array('POST', $r->methods(), true));
        $uri = preg_match('#^order/(\d+)/#', $path, $m) ? str_replace('{order_id}', $m[1], $route->uri()) : $route->uri();
        $this->be($by, 'staff_api');
        $r = $this->withoutMiddleware()->call('POST', $uri, ['role_id' => 2, 'user_id' => $by->id] + $data, [], isset($data['photos']) ? ['photos' => $data['photos']] : [], ['HTTP_ACCEPT' => 'application/json']);
        $this->withMiddleware();

        return $r;
    }

    private function asOwner(\Closure $do): mixed
    {
        $this->be($this->owner, 'staff_web');
        try {
            return $do();
        } finally {
            $this->be($this->admin, 'staff_web');
        }
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG));
    }

    private function pickUp(Order $o, array $codes)
    {
        return $this->post(route('order.product-pickup', $o->id), ['pickup_confirmation' => 1, 'serials' => [$o->orderItems()->value('id') => array_map(fn ($c) => $this->serial($c)->id, $codes)]]);
    }

    /** Units 1-3 in the first warehouse, 4 and 5 in the second. */
    private function inTwoBranches(): Product
    {
        $p = $this->stocked(5);
        $codes = [$p->sku.'-4', $p->sku.'-5'];
        $t = $this->transfer("w:{$this->wh}", "w:{$this->wh2}", $p, 2, $codes);
        $item = $t->items()->first()->id;
        $this->post(route('stock-transfers.dispatch', $t->id), ['serials' => [$item => implode("\n", $codes)]])->assertSessionHasNoErrors();
        $this->post(route('stock-transfers.receive', $t->id), ['items' => [$item => ['received' => 2, 'serials' => implode(' ', $codes)]]])->assertSessionHasNoErrors();
        $this->assertSame([3, 2], $this->both($p));

        return $p->refresh();
    }

    private function both(Product $p): array
    {
        return [$this->at($p, $this->wh), $this->at($p, $this->wh2)];
    }

    public function test_otp_signature_and_photo_close_the_delivery(): void
    {
        $o = $this->newOrder('order_accepted');
        $this->app_("order/{$o->id}/otp")->assertStatus(400);
        $o->update(['status' => 'product_taken']);
        $this->app_("order/{$o->id}/otp", [], $this->engineer)->assertStatus(403);
        $this->app_("order/{$o->id}/otp")->assertOk();
        $otp = $o->refresh()->otp;
        $wrong = $otp == '1111' ? '2222' : '1111';
        $this->app_("order/{$o->id}/delivery-proof", ['signature' => 'junk'])->assertStatus(422);
        $this->app_("order/{$o->id}/delivery-proof", ['photos' => [$this->photo()], 'signature' => 'data:image/png;base64,'.self::PNG, 'received_by_name' => 'Guard Ram'])->assertOk();
        $o->refresh();
        Storage::disk('public')->assertExists([$o->delivery_photos[0], $o->delivery_signature]);
        $this->app_("order/{$o->id}/verify-otp", ['otp' => $wrong])->assertStatus(400);
        $o->update(['otp_expiry' => now()->subMinute()]);
        $this->app_("order/{$o->id}/verify-otp", ['otp' => $otp])->assertStatus(400);
        $o->update(['otp_expiry' => now()->addMinute()]);
        $this->app_("order/{$o->id}/verify-otp", ['otp' => $otp])->assertOk();
        $this->assertSame(['delivered', 'otp'], [$o->refresh()->status, $o->delivery_confirmation]);
        $this->get(route('order.view', $o->id))->assertOk()->assertSee('Customer OTP')->assertSee('Guard Ram')->assertSee('alt="Customer signature"', false)->assertSee('alt="Delivery photo"', false);
        $this->get(route('delivery.proof', $o->id))->assertOk()->assertSee('Guard Ram')->assertSee(basename($o->delivery_signature))->assertSee(basename($o->delivery_photos[0]));

        $o = $this->newOrder('product_taken');
        $this->app_("order/{$o->id}/otp");
        $wrong = $o->refresh()->otp == '1111' ? '2222' : '1111';
        $codes = array_map(fn () => $this->app_("order/{$o->id}/verify-otp", ['otp' => $wrong])->status(), range(1, 5));
        $this->assertSame([400, 400, 400, 400, 429], $codes);
        $this->assertNull($o->refresh()->otp);
    }

    public function test_cash_recorded_in_the_office_and_settled(): void
    {
        $o = $this->newOrder('product_taken');
        $this->asOwner(function () use ($o) {
            $collect = fn ($amount) => $this->post(route('delivery.cod-collect', $o->id), ['amount' => $amount]);
            $collect(150)->assertSessionHasErrors(); // not delivered yet
            $o->update(['status' => 'delivered', 'delivered_at' => now()]);
            $collect(100)->assertSessionHasErrors();
            $collect(150)->assertSessionHasNoErrors();
            $collect(150)->assertSessionHasErrors();
            $this->get(route('delivery.order', ['stage' => 'cod']))->assertOk()->assertSee('With staff')->assertSee('Man Test')->assertSee($o->order_number);
            $entry = CashReceived::where('order_id', $o->id)->sole();
            $this->get(route('cash-received.index'))->assertOk();
            $this->get(route('cash-received.view', $entry->id))->assertOk();
            $this->post(route('delivery.cod-settle'), ['staff_id' => $this->man->id])->assertSessionHasNoErrors();
            $this->assertSame(['received', 'completed'], [$entry->refresh()->status, OrderPayment::where('order_id', $o->id)->sole()->status]);
            $this->post(route('delivery.cod-settle'), ['staff_id' => $this->man->id])->assertSessionHasErrors();

            $other = $this->newOrder('delivered');
            $this->post(route('delivery.cod-collect', $other->id), ['amount' => 150]);
            $entry = CashReceived::where('order_id', $other->id)->sole();
            $this->post(route('cash-received.mark-received', $entry->id));
            $this->assertSame('received', $entry->refresh()->status);
        });
    }

    public function test_cash_from_the_app_follows_the_same_rules(): void
    {
        $count = fn (Order $o) => CashReceived::where('order_id', $o->id)->count();
        $early = $this->newOrder('assigned_delivery_man');
        $this->app_('cash-received', ['order_id' => $early->id])->assertStatus(422);
        $prepaid = $this->newOrder('delivered', null, 'online');
        $this->app_('cash-received', ['order_id' => $prepaid->id])->assertStatus(422);
        $o = $this->newOrder('delivered');
        $this->app_('cash-received', ['order_id' => $o->id, 'amount' => 10])->assertStatus(422);
        $this->app_('cash-received', ['order_id' => $o->id, 'staff_id' => $this->engineer->id], $this->engineer)->assertStatus(403);
        $this->assertSame([0, 0, 0, 'pending'], [$count($early), $count($prepaid), $count($o), $o->refresh()->payment_status]);

        // The app cannot confirm its own cash as received by accounts, nor book it on someone else.
        $this->app_('cash-received', ['order_id' => $o->id, 'amount' => 150, 'status' => 'received', 'staff_id' => $this->engineer->id])->assertStatus(201);
        $entry = CashReceived::where('order_id', $o->id)->sole();
        $this->assertSame(['customer_paid', 150.0, $this->man->id, 'completed'], [$entry->status, (float) $entry->amount, (int) $entry->staff_id, $o->refresh()->payment_status]);
        $this->app_('cash-received', ['order_id' => $o->id])->assertStatus(200); // sent again
        $this->assertSame(1, $count($o));
        $this->asOwner(fn () => $this->post(route('cash-received.mark-received', $entry->id)));
        $this->app_('cash-received', ['order_id' => $o->id, 'amount' => 150])->assertStatus(200);
        $this->assertSame([1, 'received'], [$count($o), $entry->refresh()->status]);
    }

    public function test_failed_attempt_reschedule_and_report(): void
    {
        $o = $this->newOrder('product_taken');
        $day = today()->addDays(3)->toDateString();
        $fail = fn (array $d) => $this->app_("order/{$o->id}/delivery-failed", $d + ['reason' => 'customer_unavailable', 'action' => 'reschedule']);
        $fail([])->assertStatus(422);
        $fail(['rescheduled_to' => $day, 'photos' => [$this->photo()]])->assertStatus(201);
        $this->assertSame([$day, 'product_taken'], [$o->refresh()->expected_delivery_date->toDateString(), $o->status]);
        $this->post(route('delivery.attempt', $o->id), ['reason' => 'other', 'next_step' => 'reschedule', 'rescheduled_to' => $day])->assertSessionHasErrors();
        $this->post(route('delivery.attempt', $o->id), ['reason' => 'customer_refused', 'next_step' => 'reschedule', 'rescheduled_to' => $day])->assertSessionHasNoErrors();
        $this->get(route('delivery.failed-report'))->assertOk()->assertSee($o->order_number)->assertSee('Customer not available');
        $this->get(route('delivery.failed-report', ['reason' => 'damaged_in_transit']))->assertOk()->assertDontSee($o->order_number);
        $this->assertStringContainsString($o->order_number, $this->get(route('delivery.failed-report', ['export' => 'csv']))->assertOk()->streamedContent());
    }

    public function test_undelivered_package_needs_approval_to_come_back(): void
    {
        $p = $this->stocked(3);
        $o = $this->newOrder('order_accepted', $p);
        $this->pickUp($o, [$p->sku.'-1']);
        $this->check($p, 2);
        $this->app_("order/{$o->id}/delivery-failed", ['reason' => 'customer_refused', 'action' => 'return'])->assertStatus(201);
        $this->assertSame(['product_taken', 'dispatched'], [$o->refresh()->status, $this->serial($p->sku.'-1')->status]);
        $id = DB::table('order_delivery_attempts')->where('order_id', $o->id)->value('id');
        $review = fn (string $d) => $this->post(route('delivery.attempt-review', $id), ['decision' => $d]);
        $review('reject')->assertSessionHasErrors(); // a note is needed
        $review('approve')->assertSessionHasNoErrors();
        $this->assertSame(['admin_approved', null, 'active'], [$o->refresh()->status, $o->assigned_person_id, $this->serial($p->sku.'-1')->status]);
        $review('approve')->assertSessionHasErrors();
        // Cancelled after that: the unit it still held is free again.
        $this->post(route('delivery.order-status', $o->id), ['status' => 'cancelled', 'note' => 'Refused'])->assertSessionHasNoErrors();
        $this->check($p, 3);
    }

    public function test_stock_goes_down_in_the_branch_the_unit_was_picked_from(): void
    {
        $p = $this->inTwoBranches();
        $home = $this->newOrder('order_accepted', $p);
        $this->pickUp($home, [$p->sku.'-1']);
        $this->assertSame([2, 2], $this->both($p));
        $this->check($p, 4);

        $away = $this->newOrder('order_accepted', $p, 'cod', 2);
        $this->assertSame([0, 2], $this->both($p)); // booked on the home warehouse first
        $this->pickUp($away, [$p->sku.'-2', $p->sku.'-4']);
        $this->assertSame('product_taken', $away->refresh()->status);
        $this->assertSame([1, 1], $this->both($p));
        $this->check($p, 2);
        $this->get(route('stock.history', ['product_id' => $p->id]))->assertOk()->assertSee('Branch corrected at order pickup');
    }

    public function test_cancelled_order_gives_its_stock_back_once(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $o = $this->newOrder('admin_approved', $p, 'cod', 2);
        $this->check($p, 3);
        $this->post(route('delivery.order-status', $o->id), ['status' => 'cancelled', 'note' => 'Changed mind'])->assertSessionHasNoErrors();
        $this->check($p, 5);
        $this->assertFalse(OrderStock::giveBack($o->refresh(), 'again'));
        $this->post(route('delivery.goods-back', $o->id))->assertSessionHasErrors();
        $this->postJson(route('order.update-status', $o->id), ['status' => 'pending'])->assertStatus(422);
        $this->check($p, 5);

        // The customer cancels on the website: the same rule in the order itself.
        $o = $this->newOrder('pending', $p);
        $this->check($p, 4);
        $o->update(['status' => 'cancelled']);
        $this->check($p, 5);

        // Deleted before it left.
        $this->newOrder('pending', $p)->delete();
        $this->check($p, 5);
    }

    public function test_website_and_app_orders_take_stock_and_give_it_back(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $online = EcommerceProduct::create(['product_id' => $p->id, 'sku' => 'EC-'.$p->sku, 'status' => 'active', 'cod' => true]);
        $c = $this->customer();
        $address = CustomerAddressDetail::forceCreate(['customer_id' => $c->id, 'branch_name' => 'Home', 'address1' => 'x', 'address2' => 'y', 'city' => 'Mumbai', 'state' => 'MH', 'country' => 'India', 'pincode' => '400001'])->id;

        $this->be($c, 'customer_web');
        $number = $this->postJson(route('checkout.store'), ['source' => 'buy_now', 'product_id' => $online->id, 'quantity' => 2, 'email' => $c->email, 'payment_method' => 'cod', 'billing_same_as_shipping' => true,
            'shipping_first_name' => 'A', 'shipping_last_name' => 'B', 'shipping_country' => 'India', 'shipping_state' => 'MH', 'shipping_city' => 'Mumbai', 'shipping_zipcode' => '400001', 'shipping_address_line_1' => 'x', 'shipping_address_line_2' => 'y', 'shipping_phone' => $c->phone])
            ->assertOk()->assertJson(['success' => true])->json('order_number');
        $this->check($p, 3);
        $this->postJson(route('order.cancel'), ['order_number' => $number, 'customer_notes' => 'Not needed'])->assertOk()->assertJson(['success' => true]);
        $this->check($p, 5);
        $this->postJson(route('order.cancel'), ['order_number' => $number, 'customer_notes' => 'Not needed'])->assertStatus(422);
        $this->check($p, 5);

        $this->mock(\App\Services\FirebaseFcmService::class); // no push messages from tests
        $this->be($c, 'customer_api');
        $post = function (string $name, int $id, array $data) use ($c) {
            $uri = collect(\Route::getRoutes()->getRoutes())->first(fn ($r) => str_contains($r->uri(), $name))->uri();
            $r = $this->withoutMiddleware()->postJson(preg_replace('/\{\w+\}/', (string) $id, $uri), ['role_id' => 4, 'user_id' => $c->id] + $data);
            $this->withMiddleware();

            return $r;
        };
        $post('buy-product/', $online->id, ['quantity' => 3, 'shipping_address_id' => $address])->assertSuccessful();
        $this->check($p, 2);
        $post('cancel-order/', Order::where('customer_id', $c->id)->latest('id')->value('id'), [])->assertOk();
        $this->check($p, 5);
    }

    public function test_order_cancelled_on_the_way_waits_for_the_goods(): void
    {
        $p = $this->inTwoBranches();
        $o = $this->newOrder('order_accepted', $p);
        $this->pickUp($o, [$p->sku.'-5']);
        $o->refresh()->update(['status' => 'cancelled']);
        $this->check($p, 4);
        $this->assertSame('dispatched', $this->serial($p->sku.'-5')->status);
        $this->assertStringContainsString('bring the goods back', json_encode($this->man->notifications()->get()->pluck('data')));
        $this->get(route('delivery.order', ['stage' => 'cancelled', 'q' => $o->order_number]))->assertOk()->assertSee('Goods are back in the warehouse');
        $this->post(route('delivery.goods-back', $o->id))->assertSessionHasNoErrors();
        $this->check($p, 5);
        $this->assertSame([[3, 2], 'active'], [$this->both($p), $this->serial($p->sku.'-5')->status]);
        $this->get(route('order.view', $o->id))->assertOk()->assertDontSee('Goods are back in the warehouse');
    }

    public function test_older_order_without_a_recorded_branch_can_be_cancelled(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $o = $this->newOrder('admin_approved', $p, 'cod', 2);
        DB::table('stock_movements')->where(['reference_type' => Order::class, 'reference_id' => $o->id])->update(['reference_type' => null, 'reference_id' => null]);
        $o->update(['status' => 'cancelled']);
        $this->check($p, 5);
        $this->assertFalse(OrderStock::isHeld($o));
    }

    public function test_customer_return_is_back_in_stock_after_inspection(): void
    {
        foreach (['serialized' => 'office', 'non_serialized' => 'app'] as $tracking => $by) {
            $p = $this->stocked(3, $tracking);
            $o = $this->newOrder('order_accepted', $p);
            if ($tracking === 'serialized') {
                $this->pickUp($o, [$p->sku.'-1']);
            }
            $o->refresh()->update(['status' => 'delivered', 'delivered_at' => now(), 'is_returnable' => true, 'return_days' => 7]);
            $this->check($p, 2);
            $this->be($o->customer, 'customer_web');
            $this->postJson(route('order.return'), ['order_number' => $o->order_number, 'order_item_id' => $o->orderItems()->value('id'), 'return_reason' => 'Not needed'])->assertOk();
            $ro = ReturnOrder::where('order_number', $o->order_number)->sole();
            $ro->update(['status' => 'picked', 'return_picked_at' => now(), 'delivery_man_id' => $this->man->id]);
            if ($by === 'office') {
                $this->put(route('order.return.receive', $ro->id), ['warehouse_status' => 'received'])->assertSessionHasNoErrors();
            } else {
                $uri = collect(\Route::getRoutes()->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'DeliveryOrderController@receiveReturnOrder'));
                $this->withoutMiddleware()->json($uri->methods()[0], preg_replace('/\{\w+\}/', (string) $ro->id, $uri->uri()), ['role_id' => 2, 'user_id' => $this->man->id])->assertOk();
                $this->withMiddleware();
            }
            $this->assertSame('returned', $o->refresh()->status);
            $back = StockReturn::where('return_order_id', $ro->id)->sole();
            $this->assertSame(['pending', 1], [$back->status, (int) $back->quantity]);
            $this->assertSame(2, (int) $p->refresh()->stock_quantity); // not for sale before the inspection
            $this->get(route('order.view', $o->id))->assertOk()->assertSee($back->return_number)->assertSee('added to stock after the warehouse inspects it');
            $this->post(route('stock-returns.inspect', $back->id), ['result' => 'restocked', 'notes' => 'Good'])->assertSessionHasNoErrors();
            $this->check($p, 3);
            $this->get(route('order.view', $o->id))->assertOk()->assertSee('Good, back in stock');
        }
    }

    public function test_customer_downloads_the_invoice(): void
    {
        $o = $this->newOrder('pending');
        $o->update(['source_platform' => 'website']);
        $o->orderItems()->update(['tax_per_unit' => 18]);
        $pdf = fn (Order $o) => $this->get(route('order-details.invoice', ['orderNumber' => $o->order_number]));
        $this->be($o->customer, 'customer_web');
        $this->get(route('order-details', ['orderNumber' => $o->order_number]))->assertOk()->assertSee('Download Invoice');
        $r = $pdf($o)->assertOk()->assertDownload("invoice-{$o->order_number}.pdf");
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->get(route('order.invoice-download', $o->id))->assertOk()->assertDownload("invoice-{$o->order_number}.pdf");
        $this->get(route('order.invoice', $o->id))->assertOk()->assertSee(config('company.address'));

        $online = $this->newOrder('pending', null, 'online');
        $pdf($online)->assertNotFound(); // someone else's order
        $this->be($online->customer, 'customer_web');
        $pdf($online)->assertRedirect();
        $online->update(['payment_status' => 'completed']);
        $pdf($online)->assertOk();
        $online->update(['status' => 'cancelled']);
        $pdf($online)->assertRedirect();
    }

    public function test_invoice_takes_stock_from_its_own_branch(): void
    {
        $p = $this->inTwoBranches();
        $this->asOwner(fn () => $this->post(route('accounts.invoices.store'), ['customer_id' => $this->customer()->id, 'billing_address' => '1 Test Road', 'invoice_date' => today()->toDateString(), 'due_date' => today()->toDateString(), 'kind' => 'Product', 'save_as' => 'issue',
            'items' => [['product_id' => $p->id, 'description' => $p->product_name, 'quantity' => 1, 'unit_price' => 150, 'tax_rate' => 18, 'warehouse_id' => $this->wh2, 'serials' => $p->sku.'-4']]]))->assertSessionHasNoErrors();
        $this->post(route('stock-deliveries.store'), ['invoice_id' => Invoice::latest('id')->value('id'), 'delivery_person_id' => $this->man->id, 'address' => 'x', 'payment_type' => 'cod'])->assertSessionHasNoErrors();
        $d = StockDelivery::latest('id')->first();
        $this->assertSame([3, 2], $this->both($p)); // reserved only
        $this->post(route('stock-deliveries.scan', $d->id), ['code' => $p->sku.'-4'])->assertSessionHasNoErrors();
        $this->post(route('stock-deliveries.dispatch', $d->id))->assertSessionHasNoErrors();
        $this->assertSame([3, 1], $this->both($p));
        $this->check($p, 4);
        $this->asOwner(function () {
            foreach (['sales.index', 'stock-reports.index', 'warehouse.stock-report.index', 'stock-report.export', 'branch-stock.index'] as $page) {
                $this->get(route($page))->assertOk();
            }
        });
    }
}
