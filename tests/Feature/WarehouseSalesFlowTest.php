<?php

namespace Tests\Feature;

use App\Models\DamagedStock;
use App\Models\EngineerHandover;
use App\Models\EngineerStock;
use App\Models\Installation;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Staff;
use App\Models\StockDelivery;
use App\Models\StockReturn;
use App\Models\Warranty;
use App\Models\WarehouseRack;
use App\Services\Warehouse\StockFigures;
use Illuminate\Support\Facades\DB;

/** From invoice to delivery, installation, return and inspection; racks, serial tools, low stock and the staff app. Run like WarehouseModuleTest. */
class WarehouseSalesFlowTest extends WarehouseTestCase
{
    private ?Staff $owner = null;

    private function customer(): int
    {
        return $this->serviceRequest()->customer_id;
    }

    private function invoice(Product $p, int $qty, array $codes, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->asOwner(fn () => $this->post(route('accounts.invoices.store'), $extra + ['customer_id' => $this->customer(), 'billing_address' => '1 Test Road, Pune', 'invoice_date' => today()->toDateString(), 'due_date' => today()->toDateString(), 'kind' => 'Product', 'save_as' => 'issue',
            'items' => [['product_id' => $p->id, 'description' => $p->product_name, 'quantity' => $qty, 'unit_price' => 150, 'tax_rate' => 18, 'warehouse_id' => $this->wh, 'serials' => implode("\n", $codes)]]]));
    }

    /** Invoices belong to Accounts, which the warehouse admin of these tests may not open. */
    private function asOwner(\Closure $do): mixed
    {
        $this->be($this->owner ??= $this->staff('Owner')->assignRole('Super Admin'), 'staff_web');
        try {
            return $do();
        } finally {
            $this->be($this->admin, 'staff_web');
        }
    }

    /** Issued invoice for the given units, with its delivery. */
    private function delivery(Product $p, array $codes, string $payment = 'credit'): StockDelivery
    {
        $this->invoice($p, max(1, count($codes)), $codes)->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->get(route('stock-deliveries.create', ['invoice' => $invoice->id]))->assertOk()->assertSee('1 Test Road');
        $this->post(route('stock-deliveries.store'), ['invoice_id' => $invoice->id, 'delivery_person_id' => $this->engineer->id, 'address' => '1 Test Road, Pune', 'payment_type' => $payment])->assertSessionHasNoErrors();

        return StockDelivery::latest('id')->first();
    }

    private function deliver(StockDelivery $d, array $codes, array $with = []): void
    {
        foreach (['dispatch', 'complete'] as $round) {
            foreach ($codes as $code) {
                $this->post(route('stock-deliveries.scan', $d->id), ['code' => $code])->assertSessionHasNoErrors();
            }
            if ($round === 'dispatch') {
                $this->post(route('stock-deliveries.dispatch', $d->id))->assertSessionHasNoErrors();
            }
        }
        $this->post(route('stock-deliveries.otp', $d->id))->assertSessionHasNoErrors();
        $this->post(route('stock-deliveries.complete', $d->id), $with + ['otp' => $d->refresh()->otp])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $d->refresh()->status);
    }

    public function test_invoice_reserves_and_stock_goes_down_at_dispatch(): void
    {
        $p = $this->stocked(4, 'serialized', ['company_warranty' => '1 year']);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $this->invoice($p, 2, [$s(1)])->assertSessionHasErrors();
        $this->invoice($p, 9, [])->assertSessionHasErrors();
        $d = $this->delivery($p, [$s(1), $s(2)]);
        $this->check($p, 4);
        $this->assertSame([2, 'reserved'], [StockFigures::available($p->id, $this->wh), $this->serial($s(1))->status]);
        // Reserved units cannot be used for anything else.
        $this->invoice($p, 1, [$s(1)])->assertSessionHasErrors();
        $this->post(route('damaged-stock.store'), ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 1, 'serials' => $s(1), 'damage_date' => today()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors();
        $this->post(route('stock-deliveries.store'), ['invoice_id' => $d->invoice_id, 'delivery_person_id' => $this->engineer->id, 'address' => 'x', 'payment_type' => 'credit'])->assertSessionHasErrors();

        $scan = fn (string $code) => $this->post(route('stock-deliveries.scan', $d->id), ['code' => $code]);
        $scan($s(3))->assertSessionHasErrors();      // not on this invoice
        $scan('NOPE')->assertSessionHasErrors();
        $scan($s(1))->assertSessionHasNoErrors();
        $scan($s(1))->assertSessionHasErrors();      // twice
        $this->post(route('stock-deliveries.dispatch', $d->id))->assertSessionHasErrors(); // one unit missing
        $scan($this->serial($s(2))->final_serial)->assertSessionHasNoErrors(); // the SRB number works too
        $this->get(route('stock-deliveries.show', $d->id))->assertOk()->assertSee('Confirm Dispatch');
        $this->post(route('stock-deliveries.dispatch', $d->id))->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->assertSame('dispatched', $this->serial($s(1))->status);

        $this->post(route('stock-deliveries.otp', $d->id))->assertSessionHasErrors(); // scan at the customer first
        $scan($s(1))->assertSessionHasNoErrors();
        $scan($s(2))->assertSessionHasNoErrors();
        $this->post(route('stock-deliveries.otp', $d->id))->assertSessionHasNoErrors();
        $this->post(route('stock-deliveries.complete', $d->id), ['otp' => '0000'])->assertSessionHasErrors();
        $this->post(route('stock-deliveries.complete', $d->id), ['otp' => $d->refresh()->otp])->assertSessionHasNoErrors();
        $this->assertSame(['delivered', 'otp', 'delivered', 'delivered'], [$d->refresh()->status, $d->confirmation, $d->invoice->refresh()->fulfilment, $this->serial($s(1))->status]);
        $this->check($p, 2);
        $w = Warranty::where('product_serial_id', $this->serial($s(1))->id)->sole();
        $this->assertSame([today()->toDateString(), $d->invoice_id], [$w->start_date->toDateString(), $w->invoice_id]);
        foreach ([route('warranty-master.show', $w->id), route('track-product.show', $this->serial($s(1))->id), route('stock-deliveries.show', $d->id), route('stock-deliveries.index', ['tab' => 'delivered'])] as $url) {
            $this->get($url)->assertOk()->assertSee($d->invoice->invoice_number);
        }
        foreach (['sales' => $s(1), 'deliveries' => $s(1)] as $report => $see) {
            $this->get(route('warehouse-reports.index', ['report' => $report, 'serial' => $s(1)]))->assertOk()->assertSee($see)->assertDontSee($s(2));
        }
    }

    public function test_website_orders_cannot_take_reserved_units(): void
    {
        $p = $this->stocked(4, 'non_serialized');
        $other = (int) \App\Models\Warehouse::where('id', '!=', $this->wh)->value('id');
        \App\Services\BranchStockService::change($p->id, $other, 2, 'in', null, 'test');
        $this->invoice($p, 3, [])->assertSessionHasNoErrors();
        $this->assertSame(3, StockFigures::free($p->refresh()));

        $place = function (int $qty) use ($p) {
            $order = new \App\Models\Order(['order_number' => 'ORD-TEST']);
            $order->id = \App\Models\Order::max('id');
            $order->setRelation('orderItems', collect([(new \App\Models\OrderItem(['product_id' => $p->id, 'quantity' => $qty]))]));
            (new \ReflectionMethod(\App\Http\Controllers\CheckoutController::class, 'updateProductQuantities'))->invoke(app(\App\Http\Controllers\CheckoutController::class), $order);
        };
        try {
            $place(4);
            $this->fail('A reserved unit was sold.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Only 3 of', $e->getMessage());
        }
        // Three free units: one in the invoice's warehouse, two in the other one. The reserved three stay.
        $place(3);
        $this->assertSame([3, 3, 0, 0], [(int) $p->refresh()->stock_quantity, $this->at($p, $this->wh), $this->at($p, $other), StockFigures::free($p)]);
    }

    public function test_undelivered_goods_come_back_reserved_and_cancelled_invoice_frees_them(): void
    {
        $p = $this->stocked(3);
        $d = $this->delivery($p, [$p->sku.'-1']);
        $cancel = fn () => $this->asOwner(fn () => $this->post(route('accounts.invoices.cancel', ['manual', $d->invoice_id]), ['reason' => 'Customer changed mind']));
        $this->post(route('stock-deliveries.scan', $d->id), ['code' => $p->sku.'-1']);
        $this->post(route('stock-deliveries.dispatch', $d->id))->assertSessionHasNoErrors();
        $this->check($p, 2);
        $cancel()->assertSessionHasErrors();
        $this->post(route('stock-deliveries.cancel', $d->id), ['reason' => 'Door locked'])->assertSessionHasNoErrors();
        $this->check($p, 3);
        $this->assertSame(['returned', 'reserved', 'reserved'], [$d->refresh()->status, $this->serial($p->sku.'-1')->status, $d->invoice->refresh()->fulfilment]);
        $cancel()->assertSessionHasNoErrors();
        $this->check($p, 3);
        $this->assertSame([3, 'active'], [StockFigures::available($p->id, $this->wh), $this->serial($p->sku.'-1')->status]);
    }

    public function test_products_without_serials_and_cash_on_delivery(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $d = $this->delivery($p, [], 'cod');
        $this->assertSame(4, StockFigures::available($p->id, $this->wh));
        $this->post(route('stock-deliveries.dispatch', $d->id))->assertSessionHasNoErrors();
        $this->check($p, 4);
        $this->post(route('stock-deliveries.otp', $d->id));
        $this->post(route('stock-deliveries.complete', $d->id), ['otp' => $d->refresh()->otp])->assertSessionHasErrors(); // how was it paid?
        $this->post(route('stock-deliveries.complete-office', $d->id), ['payment_mode' => 'cash'])->assertSessionHasErrors(); // a note is needed
        $this->post(route('stock-deliveries.complete-office', $d->id), ['payment_mode' => 'cash', 'note' => 'Signed paper'])->assertSessionHasNoErrors();
        $this->assertSame(['delivered', 'office', 0.0], [$d->refresh()->status, $d->confirmation, round(\App\Services\Warehouse\Deliveries::balance($d->invoice->fresh()), 2)]);
    }

    public function test_installation_needs_the_unit_of_the_invoice(): void
    {
        $p = $this->stocked(3, 'serialized', ['company_warranty' => '1 year']);
        $d = $this->delivery($p, [$p->sku.'-1']);
        $this->deliver($d, [$p->sku.'-1']);
        $this->get(route('installations.create', ['invoice' => $d->invoice_id]))->assertOk()->assertSee($this->serial($p->sku.'-1')->final_serial);
        $form = ['engineer_id' => $this->engineer->id, 'scheduled_date' => today()->toDateString(), 'address' => '1 Test Road'];
        $this->post(route('installations.store'), ['code' => $p->sku.'-2'] + $form)->assertSessionHasErrors(); // still in the warehouse
        $this->post(route('installations.store'), ['code' => $p->sku.'-1'] + $form)->assertSessionHasNoErrors();
        $job = Installation::latest('id')->first();
        $step = fn (array $x) => $this->post(route('installations.complete', $job->id), $x);
        $step(['do' => 'complete'])->assertSessionHasErrors();
        $step(['do' => 'scan', 'code' => $p->sku.'-2'])->assertSessionHasErrors();
        $step(['do' => 'scan', 'code' => $p->sku.'-1'])->assertSessionHasNoErrors();
        $step(['do' => 'complete', 'remarks' => 'Fine'])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 'installed'], [$job->refresh()->status, $this->serial($p->sku.'-1')->status]);
        $this->assertSame(today()->toDateString(), Warranty::where('product_serial_id', $job->product_serial_id)->sole()->installed_on->toDateString());
        $this->get(route('installations.show', $job->id))->assertOk()->assertSee($d->invoice->invoice_number);
        $this->check($p, 2);
    }

    public function test_return_waits_in_quarantine_until_inspected(): void
    {
        $p = $this->stocked(4, 'serialized', ['company_warranty' => '1 year']);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $codes = [$s(1), $s(2), $s(3)];
        $d = $this->delivery($p, $codes);
        $this->deliver($d, $codes);
        $this->check($p, 1);
        $return = fn (string $code) => $this->post(route('stock-returns.store'), ['code' => $code, 'return_date' => today()->toDateString(), 'warehouse_id' => $this->wh, 'reason' => 'Not working']);
        $return($s(4))->assertSessionHasErrors(); // never sold
        foreach ($codes as $c) {
            $return($c)->assertSessionHasNoErrors();
        }
        $return($s(1))->assertSessionHasErrors();
        $this->check($p, 1); // quarantine is not stock
        [$a, $b, $c] = StockReturn::where('product_id', $p->id)->orderBy('id')->get()->all();
        $this->assertSame([$d->invoice_id, 'returned'], [$a->invoice_id, $this->serial($s(1))->status]);
        $this->invoice($p, 1, [$s(1)])->assertSessionHasErrors();
        $this->get(route('stock-returns.show', $a->id))->assertOk()->assertSee($d->invoice->invoice_number)->assertSee('Approve Restock');

        $inspect = fn (StockReturn $x, string $result) => $this->post(route('stock-returns.inspect', $x->id), ['result' => $result, 'notes' => 'Checked']);
        $inspect($a, 'restocked')->assertSessionHasNoErrors();
        $this->check($p, 2);
        $inspect($a, 'restocked')->assertSessionHasErrors();
        $this->assertSame('active', $this->serial($s(1))->status);
        $inspect($b, 'repair')->assertSessionHasNoErrors();
        $inspect($c, 'scrap')->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->assertSame(['repair', 'scrap_requested'], [DamagedStock::find($b->refresh()->damaged_stock_id)->status, DamagedStock::find($c->refresh()->damaged_stock_id)->status]);
        $this->get(route('warehouse-reports.index', ['report' => 'returns']))->assertOk()->assertSee($a->return_number);
        // The restocked unit can be sold again and gets a new warranty.
        $again = $this->delivery($p, [$s(1)]);
        $this->deliver($again, [$s(1)]);
        $this->assertSame(2, Warranty::where('product_serial_id', $this->serial($s(1))->id)->count());
    }

    public function test_grn_creates_srb_numbers_and_checks_manufacturer_serials(): void
    {
        $p = $this->product('serialized', ['manufacturer_serial_required' => true]);
        $o = $this->order([[$p, 3]]);
        $this->receive(['po' => $o->id], $p, 1, [], 0, 'submit', ['auto_serials' => 1])->assertSessionHasErrors();
        $this->receive(['po' => $o->id], $p, 2, ['MF-1', 'MF-1'])->assertSessionHasErrors();
        $rack = WarehouseRack::create(['warehouse_id' => $this->wh, 'rack_name' => 'T', 'zone_area' => 'Z', 'rack_no' => 'T9', 'level_no' => '1', 'position_no' => '1', 'floor' => '1', 'quantity' => 2, 'filled_quantity' => 0, 'status' => 'active']);
        $this->receive(['po' => $o->id], $p, 2, ['MF-1', 'MF-2'], 0, 'submit', ['warehouse_rack_id' => $rack->id])->assertSessionHasNoErrors();
        $unit = $this->serial('MF-1');
        $this->assertMatchesRegularExpression('/^SRB-\d{6,}$/', $unit->final_serial);
        $this->assertSame([$rack->id, 2], [$unit->warehouse_rack_id, (int) $rack->refresh()->filled_quantity]);
        $this->receive(['po' => $o->id], $p, 1, ['MF-3'], 0, 'submit', ['warehouse_rack_id' => $rack->id])->assertSessionHasErrors(); // the rack is full
        $this->get(route('rack.index', ['warehouse_id' => $this->wh]))->assertOk()->assertSee('T9');
        $this->get(route('warehouse-reports.index', ['report' => 'racks', 'product_id' => $p->id]))->assertOk()->assertSee('T9');
        foreach (['MF-1', $unit->final_serial, $p->sku] as $q) {
            $this->followingRedirects()->get(route('track-product.index', ['q' => $q]))->assertOk()->assertSee($unit->final_serial);
        }
        $check = $this->postJson(route('serials.check'), ['codes' => "MF-1\nMF-9", 'mode' => 'new', 'product_id' => $p->id])->assertOk()->json('results');
        $this->assertCount(2, $check);
        $this->getJson(route('serials.units', ['product_id' => $p->id, 'warehouse_id' => $this->wh]))->assertOk()->assertSee($unit->final_serial);
        $this->get(route('barcode.labels', ['serial' => $unit->id]))->assertOk()->assertSee($unit->final_serial);
    }

    public function test_spare_part_request_is_decided_and_issued(): void
    {
        $p = $this->stocked(3);
        $sr = $this->serviceRequest();
        $make = fn () => \App\Models\ServiceRequestProductRequestPart::forceCreate(['request_id' => $sr->id, 'product_id' => null, 'engineer_id' => $this->engineer->id, 'part_id' => $p->id, 'requested_quantity' => 1, 'request_type' => 'request_part', 'status' => 'pending', 'justification' => 'Broken', 'required_date' => today()]);
        $no = $make();
        $this->get(route('spare-parts.index'))->assertOk()->assertSee('#'.$no->id);
        $this->post(route('spare-parts.decide', $no->id), ['decision' => 'reject'])->assertSessionHasErrors();
        $this->post(route('spare-parts.decide', $no->id), ['decision' => 'reject', 'reason' => 'Use the old one'])->assertSessionHasNoErrors();
        $this->assertSame('Use the old one', $no->refresh()->rejection_reason);
        $r = $make();
        $this->post(route('spare-parts.decide', $r->id), ['decision' => 'approve', 'warehouse_id' => $this->wh])->assertSessionHasNoErrors();
        $this->check($p, 3);
        $this->assertSame(2, StockFigures::available($p->id, $this->wh));
        $r->refresh()->update(['customer_approved_at' => now(), 'payment_status' => 'not_required']);
        $this->get(route('spare-parts.view', $r->id))->assertOk();
        $this->post(route('spare-parts.prepare', $r->id), ['warehouse_id' => $this->wh, 'serials' => $p->sku.'-1', 'issue_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->check($p, 3);
        $this->handOver();
        $this->check($p, 2);
        $this->assertNotNull($r->refresh()->issued_at);
        $this->assertSame([1, 'with_engineer'], [EngineerStock::where('request_part_id', $r->id)->sole()->held(), $this->serial($p->sku.'-1')->status]);
    }

    public function test_low_stock_minimum_per_warehouse_and_prefilled_order(): void
    {
        $p = $this->stocked(10, 'non_serialized', ['min_stock_alert' => 2, 'reorder_quantity' => 20]);
        $this->get(route('warehouse.low-stock.index', ['q' => $p->sku]))->assertOk()->assertDontSee('Create Purchase Order');
        $this->post(route('stock.minimum', $p->id), ['min' => [$this->wh => 15]])->assertSessionHasNoErrors();
        $this->get(route('warehouse.low-stock.index', ['q' => $p->sku]))->assertOk()->assertSee('Create Purchase Order')->assertSee('quantity=20', false);
        $this->get(route('purchases.orders.create', ['product_id' => $p->id, 'quantity' => 20, 'warehouse_id' => $this->wh]))->assertOk()->assertSee('"quantity":20', false);
        $this->get(route('warehouse/index'))->assertOk()->assertSee('Total Inventory Value')->assertSee('Out of Stock Products');
    }

    public function test_scrap_form_and_product_warranty_fields(): void
    {
        $p = $this->stocked(2);
        $this->get(route('scrap-items.create'))->assertOk();
        $this->post(route('scrap-items.store'), ['serials' => $p->sku.'-1', 'scrap_type' => 'not_repairable', 'reason' => 'Burnt'])->assertSessionHasNoErrors();
        $this->check($p, 1);
        $row = DamagedStock::where('product_id', $p->id)->sole();
        $this->assertSame(['scrap_requested', 'not_repairable'], [$row->status, $row->scrap_type]);
        $this->post(route('scrap-items.store'), ['serials' => $p->sku.'-1', 'scrap_type' => 'other', 'reason' => 'x'])->assertSessionHasErrors();

        $form = ['warranty_type' => 'company', 'warranty_unit' => 'years', 'manufacturer_serial_required' => 1, 'reorder_quantity' => 7] + collect($p->fresh()->getAttributes())->only(['brand_id', 'parent_category_id', 'warehouse_id', 'product_name', 'hsn_code', 'sku', 'model_no', 'weight', 'cod', 'installation', 'cost_price', 'selling_price', 'unit', 'product_type', 'status'])->all();
        $this->put(route('product-list.update', $p->id), $form)->assertSessionHasErrors('warranty_duration');
        $this->put(route('product-list.update', $p->id), ['warranty_duration' => 2] + $form)->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['2 years', 7, 24], [$p->company_warranty, (int) $p->reorder_quantity, (int) $p->company_warranty_months]);
        foreach (['product-list.create' => [], 'product-list.edit' => [$p->id], 'product-list.view' => [$p->id], 'warehouses-list.view' => [$this->wh]] as $name => $id) {
            $this->get(route($name, $id))->assertOk();
        }
    }

    public function test_warranty_repair_keeps_the_serial_and_replacement_scraps_after_approval(): void
    {
        $p = $this->stocked(3, 'serialized', ['company_warranty' => '1 year']);
        $d = $this->delivery($p, [$p->sku.'-1']);
        $this->deliver($d, [$p->sku.'-1']);
        $unit = $this->serial($p->sku.'-1');
        $w = Warranty::where('product_serial_id', $unit->id)->sole();
        $claim = function () use ($w) {
            $this->post(route('warranty-master.claims.store', $w->id), ['received_date' => today()->toDateString(), 'issue_description' => 'No display'])->assertSessionHasNoErrors();
            $c = $w->claims()->first();
            $this->post(route('warranty-master.claims.service-center', $c->id), ['service_center_name' => 'Fix It', 'sent_for_repair_date' => today()->toDateString()])->assertSessionHasNoErrors();
            $this->get(route('warranty-master.show', $w->id))->assertOk()->assertSee('Mark as Repaired')->assertDontSee('new_serial_number');

            return $c;
        };
        $this->post(route('warranty-master.claims.repair', $claim()->id), ['repaired_date' => today()->toDateString(), 'repair_notes' => 'Cable'])->assertSessionHasNoErrors();
        $this->assertSame([$unit->final_serial, 1], [$w->refresh()->serial_number, (int) $w->repair_count]);
        $this->check($p, 2);
        $this->post(route('warranty-master.claims.scrap-replace', $claim()->id), ['scrap_reason' => 'Board burnt', 'replacement_source' => 'stock', 'replacement_serial_id' => $this->serial($p->sku.'-2')->id, 'replaced_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->check($p, 1);
        $this->assertSame([$this->serial($p->sku.'-2')->id, 'delivered'], [$w->refresh()->product_serial_id, $this->serial($p->sku.'-2')->status]);
        $this->assertSame('scrap_requested', DamagedStock::where('product_id', $p->id)->sole()->status);
        $this->assertSame(0, \App\Models\ScrapItem::where('product_id', $p->id)->count());
        $this->get(route('warranty-master.show', $w->id))->assertOk();
    }

    public function test_return_entered_on_the_invoice_goes_to_quarantine(): void
    {
        $p = $this->stocked(2);
        $d = $this->delivery($p, [$p->sku.'-1']);
        $send = fn () => $this->asOwner(fn () => $this->post(route('sales.return.store', $d->invoice_id), ['return_date' => today()->toDateString(), 'refund_method' => 'credit_note', 'reason' => 'Wrong item', 'items' => [['invoice_item_id' => $d->invoice->items()->value('id'), 'quantity' => 1, 'condition' => 'good']]]));
        $send()->assertStatus(422); // not delivered yet
        $this->deliver($d, [$p->sku.'-1']);
        $send()->assertSessionHasNoErrors()->assertRedirect();
        $this->check($p, 1);
        $r = StockReturn::where('product_id', $p->id)->sole();
        $this->assertSame(['pending', $d->invoice_id, 'returned'], [$r->status, $r->invoice_id, $this->serial($p->sku.'-1')->status]);
    }

    // ------------------------------------------------------------ staff app

    private function app(string $method, string $uri, Staff $as, array $data = []): \Illuminate\Testing\TestResponse
    {
        auth('staff_api')->forgetUser();
        $token = auth('staff_api')->login($as);

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, '/api/v1/'.$uri, $data + ['role_id' => 1, 'user_id' => $as->id]);
    }

    public function test_staff_app_handover_delivery_and_installation(): void
    {
        $p = $this->stocked(3, 'serialized', ['company_warranty' => '1 year']);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $rival = $this->staff('Rival', 'engineer');
        $this->post(route('engineer-stock.store'), ['engineer_id' => $this->engineer->id, 'product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 1, 'issue_date' => today()->toDateString(), 'serials' => $s(1)])->assertSessionHasNoErrors();
        $h = EngineerHandover::latest('id')->first();
        $this->app('GET', 'stock-handovers', $this->engineer)->assertOk()->assertJsonPath('data.0.id', $h->id)->assertDontSee('"otp"', false);
        $this->app('POST', "stock-handovers/{$h->id}/confirm", $rival, ['otp' => $h->otp])->assertNotFound();
        $this->app('POST', "stock-handovers/{$h->id}/confirm", $this->engineer, ['otp' => '0000'])->assertStatus(422);
        $this->app('POST', "stock-handovers/{$h->id}/confirm", $this->engineer, ['otp' => $h->otp])->assertOk();
        $this->be($this->admin, 'staff_web');
        $this->post(route('engineer-stock.handover-step', $h->id), ['do' => 'confirm'])->assertSessionHasNoErrors();
        $this->app('GET', 'my-stock', $this->engineer)->assertOk()->assertJsonPath('data.0.units.0.manufacturer_serial', $s(1));
        $this->app('GET', 'my-stock', $rival)->assertOk()->assertJsonCount(0, 'data');

        $this->be($this->admin, 'staff_web');
        $d = $this->delivery($p, [$s(2)], 'cod');
        $url = "stock-deliveries/{$d->id}";
        $this->app('GET', $url, $rival)->assertNotFound();
        $this->app('POST', "{$url}/scan", $this->engineer, ['serial_number' => $s(3)])->assertStatus(422);
        $this->app('POST', "{$url}/scan", $this->engineer, ['serial_number' => $s(2)])->assertOk()->assertJsonPath('data.units_to_scan', 0);
        $this->app('POST', "{$url}/dispatch", $this->engineer)->assertOk()->assertJsonPath('data.status', 'dispatched');
        $this->app('POST', "{$url}/scan", $this->engineer, ['serial_number' => $s(2)])->assertOk();
        $this->app('POST', "{$url}/send-otp", $this->engineer)->assertOk();
        $this->app('POST', "{$url}/complete", $this->engineer, ['otp' => $d->refresh()->otp])->assertStatus(422);
        $this->app('POST', "{$url}/complete", $this->engineer, ['otp' => $d->otp, 'payment_mode' => 'cash'])->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->check($p, 1);

        $this->be($this->admin, 'staff_web');
        $this->post(route('installations.store'), ['code' => $s(2), 'engineer_id' => $this->engineer->id, 'scheduled_date' => today()->toDateString(), 'address' => 'x'])->assertSessionHasNoErrors();
        $id = Installation::latest('id')->value('id');
        $this->app('GET', 'installations', $this->engineer)->assertOk()->assertJsonPath('data.0.unit', null);
        $this->app('POST', "installations/{$id}/scan", $this->engineer, ['serial_number' => $s(2)])->assertOk()->assertJsonPath('data.status', 'scanned');
        $this->app('POST', "installations/{$id}/complete", $this->engineer)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame('installed', ProductSerial::code($s(2))->value('status'));
    }
}
