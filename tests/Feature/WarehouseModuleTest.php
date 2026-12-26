<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DamagedStock;
use App\Models\EngineerStock;
use App\Models\EngineerStockLog;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\PurchaseOrder;
use App\Models\ScrapItem;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProductRequestPart as Part;
use App\Models\Staff;
use App\Models\StockAdjustment;
use App\Models\StockReceipt;
use App\Models\StockTransfer;
use App\Models\Vendor;
use App\Models\VendorPurchaseOrder;
use App\Models\Warehouse;
use App\Services\Warehouse\StockFigures;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The whole warehouse workflow over HTTP. The schema uses MySQL features, so it runs on a migrated copy of the
 * MySQL database and rolls every change back:
 *
 *   WAREHOUSE_TEST_DB=crackteck_wh_test php artisan test tests/Feature/WarehouseModuleTest.php
 */
class WarehouseModuleTest extends TestCase
{
    use DatabaseTransactions;

    private Staff $admin;

    private Staff $other;

    private Staff $engineer;

    private Vendor $vendor;

    private int $wh;

    private int $wh2;

    private int $n = 0;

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
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\SendFcmNotification::class]); // no push messages from tests
        $this->seed(PermissionSeeder::class);
        $this->admin = $this->staff('Asha')->assignRole('Admin');
        $this->other = $this->staff('Bina')->assignRole('Admin');
        $this->engineer = $this->staff('Eng', 'engineer');
        $this->vendor = Vendor::create(['vendor_code' => 'VT-1', 'company_name' => 'Test Vendor', 'first_name' => 'V', 'last_name' => 'T', 'phone' => '9000000001', 'email' => 'vt@example.test', 'address1' => 'x', 'city' => 'x', 'state' => 'x', 'country' => 'x', 'pincode' => '400001', 'pan_no' => 'ABCDE1234F', 'gst_no' => '27ABCDE1234F1Z5', 'status' => 'active']);
        [$this->wh, $this->wh2] = Warehouse::where('status', 'active')->whereNotNull('branch_id')->orderBy('id')->limit(2)->pluck('id')->all();
        $this->be($this->admin, 'staff_web');
    }

    protected function tearDown(): void
    {
        // Every new serial number writes a label image, which the database rollback does not remove.
        array_map('unlink', glob(public_path('uploads/products/barcodes/barcode_PRO-TST-SKU-*')) ?: []);
        parent::tearDown();
    }

    /** A server error must fail the test with its message, not look like a redirect without errors. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $r = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        if ($r->getStatusCode() >= 500) {
            $this->fail("{$method} {$uri}: ".$r->exception?->getMessage().' at '.$r->exception?->getFile().':'.$r->exception?->getLine());
        }

        return $r;
    }

    /** The page library turns success and error messages into toasts. */
    private function assertToast(string $type, \Illuminate\Testing\TestResponse $response): void
    {
        $response->assertRedirect();
        $last = collect(session('flasher::envelopes'))->last();
        $this->assertSame($type, $last?->getType(), (string) $last?->getMessage());
    }

    private function staff(string $name, string $role = 'staff'): Staff
    {
        $n = ++$this->n;

        return Staff::forceCreate(['staff_code' => "TST-{$n}", 'staff_role' => $role, 'first_name' => $name, 'last_name' => 'Test', 'email' => "tst{$n}@example.test", 'phone' => "80000000{$n}", 'status' => 'active']);
    }

    private function product(string $type = 'serialized', array $extra = []): Product
    {
        $like = Product::first();

        return Product::create($extra + ['brand_id' => $like->brand_id, 'parent_category_id' => $like->parent_category_id, 'warehouse_id' => $this->wh, 'product_name' => 'Test '.$type.' '.(++$this->n), 'hsn_code' => '8471', 'sku' => 'TST-SKU-'.$this->n, 'model_no' => 'M1', 'unit' => 'Piece', 'product_type' => $type,
            'brand_warranty' => '1 year', 'weight' => '1kg', 'cod' => 'no', 'installation' => 'no', 'cost_price' => 100, 'selling_price' => 150, 'tax' => 18, 'final_price' => 150, 'stock_quantity' => 0, 'stock_status' => 'out_of_stock', 'status' => 'active']);
    }

    private function order(array $lines): PurchaseOrder
    {
        $this->post(route('purchases.orders.store'), ['vendor_id' => $this->vendor->id, 'po_date' => today()->toDateString(), 'warehouse_id' => $this->wh, 'save_as' => 'submit', 'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'rate' => 100, 'gst_rate' => 18], $lines)])->assertSessionHasNoErrors();

        return PurchaseOrder::latest('id')->first();
    }

    private function receive(array $source, Product $p, int $accepted, array $codes = [], int $damaged = 0, string $as = 'submit', array $extra = [])
    {
        return $this->post(route('grn.store'), $source + ['warehouse_id' => $this->wh, 'received_date' => today()->toDateString(), 'save_as' => $as, 'items' => [['product_id' => $p->id, 'received_quantity' => $accepted + $damaged, 'quantity' => $accepted, 'damaged_quantity' => $damaged, 'serials' => implode("\n", $codes)] + $extra]]);
    }

    /** Product with $qty units in the first warehouse, serials {sku}-1..n. */
    private function stocked(int $qty, string $type = 'serialized', array $extra = []): Product
    {
        $p = $this->product($type, $extra);
        $o = $this->order([[$p, $qty]]);
        $this->receive(['po' => $o->id], $p, $qty, $type === 'serialized' ? array_map(fn ($i) => $p->sku.'-'.$i, range(1, $qty)) : [])->assertSessionHasNoErrors();
        $this->check($p, $qty);

        return $p->refresh();
    }

    private function at(Product $p, int $wh): int
    {
        return (int) DB::table('warehouse_stocks')->where(['product_id' => $p->id, 'warehouse_id' => $wh])->value('quantity');
    }

    /** Company total, warehouse rows, movements and serial numbers must all agree. */
    private function check(Product $p, int $total): void
    {
        $p->refresh();
        $transit = (int) DB::table('stock_transfer_items as i')->join('stock_transfers as t', 't.id', '=', 'i.stock_transfer_id')->whereIn('t.status', ['dispatched', 'partial'])->whereNotNull('t.from_warehouse_id')->whereNotNull('t.to_warehouse_id')->where('i.product_id', $p->id)->sum(DB::raw('i.quantity - i.received_quantity - i.damaged_quantity - i.missing_quantity'));
        $rows = DB::table('warehouse_stocks')->where('product_id', $p->id)->pluck('quantity', 'warehouse_id');
        $this->assertSame($total, (int) $p->stock_quantity, 'company total');
        $this->assertSame($total, (int) $rows->sum() + $transit, 'warehouses + in transit');
        $this->assertSame(Product::stockStatusFor($total, $p->alertLevel()), $p->stock_status);
        foreach ($rows as $wh => $q) {
            $this->assertGreaterThanOrEqual(0, $q);
            $this->assertSame((int) $q, (int) DB::table('stock_movements')->where(['product_id' => $p->id, 'warehouse_id' => $wh])->selectRaw('SUM(CAST(stock_after AS SIGNED) - CAST(stock_before AS SIGNED)) q')->value('q'), 'movements of warehouse '.$wh);
            if ($p->isSerialized()) {
                $this->assertSame((int) $q, ProductSerial::where(['product_id' => $p->id, 'warehouse_id' => $wh, 'status' => 'active'])->count(), 'serials in warehouse '.$wh);
            }
        }
    }

    private function serial(string $code): ProductSerial
    {
        return ProductSerial::code($code)->firstOrFail();
    }

    private function serviceRequest(): ServiceRequest
    {
        $c = Customer::forceCreate(['customer_code' => 'CT-'.(++$this->n), 'first_name' => 'Cust', 'email' => "c{$this->n}@example.test"]);

        return ServiceRequest::forceCreate(['request_id' => 'SR-T'.$this->n, 'customer_id' => $c->id, 'request_date' => today(), 'request_source' => 'system', 'status' => 'active']);
    }

    public function test_adding_or_editing_a_product_never_changes_stock(): void
    {
        $like = Product::first();
        $form = ['brand_id' => $like->brand_id, 'parent_category_id' => $like->parent_category_id, 'warehouse_id' => $this->wh, 'product_name' => 'Catalogue Product', 'hsn_code' => '8471', 'sku' => '', 'model_no' => 'M1', 'weight' => '1kg', 'cod' => 'no', 'installation' => 'no', 'cost_price' => 100, 'selling_price' => 150, 'status' => 'active', 'unit' => 'Box', 'product_type' => 'serialized', 'min_stock_alert' => 3, 'stock_quantity' => 25];
        $this->post(route('product-list.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
        $p = Product::latest('id')->first();
        $this->assertSame(['Catalogue Product', 0, 'out_of_stock', 'Box', 3], [$p->product_name, (int) $p->stock_quantity, $p->stock_status, $p->unit, (int) $p->min_stock_alert]);
        $this->assertStringStartsWith('SKU-', $p->sku);
        $this->assertSame(0, $p->productSerials()->count());

        $this->post(route('product-list.store'), ['sku' => $p->sku] + $form)->assertSessionHasErrors('sku');
        $this->put(route('product-list.update', $p->id), ['sku' => $p->sku, 'product_type' => 'non_serialized'] + $form)->assertSessionHasNoErrors();
        $this->assertSame([0, 'non_serialized'], [(int) $p->refresh()->stock_quantity, $p->product_type]);

        $used = $this->stocked(2);
        $this->put(route('product-list.update', $used->id), ['sku' => $used->sku, 'product_type' => 'non_serialized'] + $form)->assertSessionHasErrors('product_type');
        $this->assertToast('error', $this->delete(route('product-list.destroy', $used->id)));
        $this->assertNotNull($used->fresh());
        $this->assertToast('success', $this->delete(route('product-list.destroy', $p->id)));
        $this->assertNull($p->fresh());
    }

    public function test_purchase_order_partial_receipt_and_damage(): void
    {
        $p = $this->product();
        $loose = $this->product('non_serialized');
        $this->post(route('purchases.orders.store'), ['vendor_id' => $this->vendor->id, 'po_date' => today()->toDateString(), 'save_as' => 'draft', 'items' => [['product_id' => $p->id, 'quantity' => 5, 'rate' => 100, 'gst_rate' => 18], ['product_id' => $loose->id, 'quantity' => 10, 'rate' => 7.5, 'gst_rate' => 0]]])->assertSessionHasNoErrors();
        $o = PurchaseOrder::latest('id')->first();
        $this->assertSame(['draft', 665.0], [$o->status, (float) $o->total_amount]);
        $this->receive(['po' => $o->id], $p, 1, ['X1'])->assertSessionHasErrors();
        $this->post(route('purchases.orders.submit', $o->id))->assertSessionHasNoErrors();
        $this->check($p, 0);

        // A draft GRN changes nothing; submitting it does.
        $this->receive(['po' => $o->id], $p, 2, ['A1', 'A2'], 1, 'draft', ['damage_reason' => 'Broken box', 'damaged_serials' => 'A3'])->assertSessionHasNoErrors();
        $this->check($p, 0);
        $grn = StockReceipt::latest('id')->first();
        $this->get(route('grn.edit', $grn->id))->assertOk()->assertSee('A1');
        $this->put(route('grn.update', $grn->id), ['warehouse_id' => $this->wh, 'received_date' => today()->toDateString(), 'save_as' => 'submit', 'items' => [['product_id' => $p->id, 'received_quantity' => 3, 'quantity' => 2, 'damaged_quantity' => 1, 'serials' => "A1\nA2", 'damaged_serials' => 'A3', 'damage_reason' => 'Broken box']]])->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->assertSame('partial', $o->refresh()->status);
        $damaged = DamagedStock::where('product_id', $p->id)->sole();
        $this->assertSame([1, 'grn', 'Broken box', 'damaged'], [$damaged->quantity, $damaged->source, $damaged->reason, $this->serial('A3')->status]);
        $this->assertSame($this->vendor->id, $this->serial('A1')->vendor_id);
        $this->assertSame(today()->addYear()->toDateString(), $this->serial('A1')->warranty_end_date->toDateString());

        // Submitted GRNs are final, serials are unique, and nobody can receive more than was ordered.
        $this->put(route('grn.update', $grn->id), ['warehouse_id' => $this->wh, 'received_date' => today()->toDateString(), 'save_as' => 'submit', 'items' => [['product_id' => $p->id, 'received_quantity' => 1, 'quantity' => 1, 'serials' => 'A9']]])->assertSessionHasErrors();
        $this->receive(['po' => $o->id], $p, 1, ['A1'])->assertSessionHasErrors();
        $this->receive(['po' => $o->id], $p, 1, [])->assertSessionHasErrors();
        $this->receive(['po' => $o->id], $p, 4, ['B1', 'B2', 'B3', 'B4'])->assertSessionHasErrors();
        $this->check($p, 2);

        $this->receive(['po' => $o->id], $p, 3, [], 0, 'submit', ['auto_serials' => 1])->assertSessionHasNoErrors();
        $this->check($p, 5);
        $this->receive(['po' => $o->id], $loose, 10)->assertSessionHasNoErrors();
        $this->check($loose, 10);
        $this->assertSame('received', $o->refresh()->status);
        $this->receive(['po' => $o->id], $loose, 1)->assertSessionHasErrors();
    }

    public function test_direct_purchase_is_a_bill_and_changes_stock_only_through_the_grn(): void
    {
        $p = $this->product('non_serialized');
        $this->post(route('purchases.direct.store'), ['vendor_id' => $this->vendor->id, 'invoice_number' => 'INV-T1', 'purchase_date' => today()->toDateString(), 'items' => [['product_id' => $p->id, 'quantity' => 4, 'rate' => 50, 'gst_rate' => 18]]])->assertSessionHasNoErrors();
        $bill = VendorPurchaseOrder::where('invoice_number', 'INV-T1')->sole();
        $this->assertSame([236.0, 'pending'], [(float) $bill->po_amount, $bill->po_status]);
        $this->check($p, 0);
        $this->post(route('purchases.direct.store'), ['vendor_id' => $this->vendor->id, 'invoice_number' => 'INV-T1', 'purchase_date' => today()->toDateString(), 'items' => [['product_id' => $p->id, 'quantity' => 4, 'rate' => 50]]])->assertSessionHasErrors('invoice_number');
        foreach (['purchases.direct.edit', 'purchases.direct.show', 'purchases.direct.print'] as $r) {
            $this->get(route($r, $bill->id))->assertOk();
        }
        $this->get(route('grn.index', ['tab' => 'pending']))->assertOk()->assertSee('INV-T1');
        $this->receive(['bill' => $bill->id], $p, 4)->assertSessionHasNoErrors();
        $this->check($p, 4);
        $this->receive(['bill' => $bill->id], $p, 1)->assertSessionHasErrors();
        $this->assertFalse(\App\Http\Controllers\Warehouse\GrnController::pending()->contains('number', 'INV-T1'));
        $this->assertToast('error', $this->delete(route('vendor.destroy', $bill->id)));
    }

    public function test_adjustment_needs_approval_by_someone_else(): void
    {
        $p = $this->stocked(4);
        $d = ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'type' => 'decrease', 'quantity' => 1, 'reason' => StockAdjustment::REASONS[0]];
        $this->post(route('stock-adjustments.store'), $d)->assertSessionHasErrors();
        $this->post(route('stock-adjustments.store'), ['serials' => $p->sku.'-1'] + $d)->assertSessionHasNoErrors();
        $a = StockAdjustment::latest('id')->first();
        $this->check($p, 4);
        $this->post(route('stock-adjustments.decide', $a->id), ['decision' => 'approve'])->assertSessionHasErrors();
        $this->check($p, 4);
        $this->be($this->other, 'staff_web');
        $this->post(route('stock-adjustments.decide', $a->id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->check($p, 3);
        $this->post(route('stock-adjustments.decide', $a->id), ['decision' => 'approve'])->assertSessionHasErrors();
        $this->post(route('stock-adjustments.store'), ['type' => 'increase', 'quantity' => 2] + $d)->assertSessionHasNoErrors();
        $this->be($this->admin, 'staff_web');
        $this->post(route('stock-adjustments.decide', StockAdjustment::latest('id')->value('id')), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->check($p, 5);
    }

    private function transfer(string $from, string $to, Product $p, int $qty): StockTransfer
    {
        $this->post(route('stock-transfers.store'), ['from' => $from, 'to' => $to, 'transfer_date' => today()->toDateString(), 'lines' => [['product_id' => $p->id, 'quantity' => $qty]]])->assertSessionHasNoErrors();
        $t = StockTransfer::latest('id')->first();
        $this->post(route('stock-transfers.approve', $t->id), ['decision' => 'approve'])->assertSessionHasErrors();
        $this->be($this->other, 'staff_web');
        $this->post(route('stock-transfers.approve', $t->id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->be($this->admin, 'staff_web');

        return $t->refresh();
    }

    public function test_transfer_with_partial_damaged_and_missing_units(): void
    {
        $p = $this->stocked(6);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $t = $this->transfer("w:{$this->wh}", "w:{$this->wh2}", $p, 5);
        // Approved stock is reserved: it is still on the shelf but not available.
        $this->assertSame([6, 1], [$this->at($p, $this->wh), StockFigures::available($p->id, $this->wh)]);
        $this->post(route('stock-transfers.store'), ['from' => "w:{$this->wh}", 'to' => "w:{$this->wh2}", 'transfer_date' => today()->toDateString(), 'lines' => [['product_id' => $p->id, 'quantity' => 2]]])->assertSessionHasErrors();
        $this->post(route('damaged-stock.store'), ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 2, 'serials' => $s(5).' '.$s(6), 'damage_date' => today()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors();

        $item = $t->items()->first();
        $this->post(route('stock-transfers.dispatch', $t->id), ['serials' => [$item->id => $s(1)]])->assertSessionHasErrors();
        $this->post(route('stock-transfers.dispatch', $t->id), ['serials' => [$item->id => implode("\n", array_map($s, range(1, 5)))]])->assertSessionHasNoErrors();
        $this->check($p, 6);
        $this->assertSame([1, 0, 5, 'in_transit'], [$this->at($p, $this->wh), $this->at($p, $this->wh2), StockFigures::inTransit()[$p->id], $this->serial($s(1))->status]);

        $this->post(route('stock-transfers.receive', $t->id), ['items' => [$item->id => ['received' => 2, 'serials' => $s(1).' '.$s(2)]]])->assertSessionHasNoErrors();
        $this->assertSame(['partial', 2], [$t->refresh()->status, $this->at($p, $this->wh2)]);
        $this->check($p, 6);
        $this->get(route('stock-transfers.show', $t->id))->assertOk();
        // Missing or damaged units need a note.
        $close = ['items' => [$item->id => ['received' => 1, 'damaged' => 1, 'serials' => $s(3), 'damaged_serials' => $s(4)]], 'close' => 1];
        $this->post(route('stock-transfers.receive', $t->id), $close)->assertSessionHasErrors();
        $this->post(route('stock-transfers.receive', $t->id), $close + ['note' => 'One lost, one broken'])->assertSessionHasNoErrors();
        $this->check($p, 4);
        $this->assertSame(['received', 3, 'damaged', 'lost'], [$t->refresh()->status, $this->at($p, $this->wh2), $this->serial($s(4))->status, $this->serial($s(5))->status]);
        $this->assertSame([3, 1, 1], [$item->refresh()->received_quantity, $item->damaged_quantity, $item->missing_quantity]);
        $this->assertSame(1, (int) DamagedStock::where('product_id', $p->id)->where('warehouse_id', $this->wh2)->sum('quantity'));
        $this->get(route('stock-transfers.print', $t->id))->assertOk();
    }

    public function test_transfer_to_and_from_an_engineer(): void
    {
        $p = $this->stocked(3);
        $t = $this->transfer("w:{$this->wh}", "e:{$this->engineer->id}", $p, 2);
        $item = $t->items()->first();
        $this->post(route('stock-transfers.dispatch', $t->id), ['serials' => [$item->id => "{$p->sku}-1 {$p->sku}-2"]])->assertSessionHasNoErrors();
        $this->check($p, 1);
        $this->post(route('stock-transfers.receive', $t->id), ['items' => [$item->id => ['received' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(2, EngineerStock::where('engineer_id', $this->engineer->id)->sole()->held());

        $back = $this->transfer("e:{$this->engineer->id}", "w:{$this->wh2}", $p, 1);
        $item = $back->items()->first();
        $this->post(route('stock-transfers.dispatch', $back->id), ['serials' => [$item->id => "{$p->sku}-2"]])->assertSessionHasNoErrors();
        $this->post(route('stock-transfers.receive', $back->id), ['items' => [$item->id => ['received' => 1]]])->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->assertSame([1, 1], [$this->at($p, $this->wh2), EngineerStock::where('engineer_id', $this->engineer->id)->sole()->held()]);
        $this->get(route('stock-transfers.create'))->assertOk();
    }

    public function test_engineer_issue_consumption_and_verified_return(): void
    {
        $p = $this->stocked(5);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $issue = ['engineer_id' => $this->engineer->id, 'product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 4, 'issue_date' => today()->toDateString()];
        $this->post(route('engineer-stock.store'), $issue)->assertSessionHasErrors();
        $this->post(route('engineer-stock.store'), ['serials' => implode(' ', array_map($s, range(1, 4)))] + $issue)->assertSessionHasNoErrors();
        $this->check($p, 1);
        $stock = EngineerStock::latest('id')->first();
        $sr = $this->serviceRequest();
        $this->post(route('engineer-stock.consume', $stock->id), ['service_request_id' => $sr->id, 'quantity' => 1, 'serials' => $s(5)])->assertSessionHasErrors();
        $this->post(route('engineer-stock.consume', $stock->id), ['service_request_id' => $sr->id, 'quantity' => 1, 'serials' => $s(1)])->assertSessionHasNoErrors();
        $this->assertSame(['used', 1], [$this->serial($s(1))->status, $stock->refresh()->consumed_quantity]);

        $this->post(route('engineer-stock.return', $stock->id), ['warehouse_id' => $this->wh, 'quantity' => 2, 'serials' => $s(2).' '.$s(3)])->assertSessionHasNoErrors();
        $this->check($p, 1); // not before the warehouse verified it
        $this->post(route('engineer-stock.return', $stock->id), ['warehouse_id' => $this->wh, 'quantity' => 2, 'serials' => $s(3).' '.$s(4)])->assertSessionHasErrors();
        $log = EngineerStockLog::where('type', 'return')->latest('id')->first();
        $this->get(route('engineer-stock.verify-form', $log->id))->assertOk()->assertSee($s(2));
        $this->post(route('engineer-stock.verify', $log->id), ['decision' => 'accept', 'damaged' => 1, 'damaged_serials' => $s(3), 'note' => 'Burnt'])->assertSessionHasNoErrors();
        $this->check($p, 2);
        $stock->refresh();
        $this->assertSame([4, 1, 2, 1], [$stock->issued_quantity, $stock->consumed_quantity, $stock->returned_quantity, $stock->held()]);
        $this->assertSame(['active', 'damaged', 'with_engineer'], [$this->serial($s(2))->status, $this->serial($s(3))->status, $this->serial($s(4))->status]);
        $this->post(route('engineer-stock.verify', $log->id), ['decision' => 'accept', 'damaged' => 0])->assertSessionHasErrors();
        $this->get(route('engineer-stock.show', $stock->id))->assertOk()->assertSee($sr->request_id);
        $this->get(route('serials.show', $this->serial($s(1))->id))->assertOk()->assertSee('Consumed');
    }

    public function test_engineer_stock_request_is_listed_issued_and_declined(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $ask = fn () => Part::forceCreate(['request_id' => null, 'product_id' => null, 'engineer_id' => $this->engineer->id, 'part_id' => $p->id, 'requested_quantity' => 3, 'request_type' => 'stock_in_hand', 'status' => 'pending']);
        $r = $ask();
        $this->get(route('engineer-stock.requests'))->assertOk()->assertSee($p->product_name);
        $this->get(route('engineer-stock.create', ['request' => $r->id]))->assertOk();
        $d = ['request' => $r->id, 'engineer_id' => $this->engineer->id, 'product_id' => $p->id, 'warehouse_id' => $this->wh, 'issue_date' => today()->toDateString()];
        $this->post(route('engineer-stock.store'), ['quantity' => 4] + $d)->assertSessionHasErrors();
        $this->post(route('engineer-stock.store'), ['quantity' => 3] + $d)->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->assertNotNull($r->refresh()->issued_at);
        $this->post(route('engineer-stock.store'), ['quantity' => 1] + $d)->assertNotFound();
        // The app records use on the part request: the engineer's stock follows.
        $r->update(['used_quantity' => 1]);
        $this->assertSame(1, EngineerStock::where('request_part_id', $r->id)->value('consumed_quantity'));
        $r2 = $ask();
        $this->post(route('engineer-stock.decline', $r2->id), ['reason' => 'No stock'])->assertSessionHasNoErrors();
        $this->assertSame('warehouse_rejected', $r2->refresh()->status);
    }

    public function test_damage_repair_scrap_approval_and_restore(): void
    {
        $p = $this->stocked(4);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $this->post(route('damaged-stock.store'), ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 2, 'serials' => $s(1).' '.$s(2), 'damage_date' => today()->toDateString(), 'reason' => 'Water'])->assertSessionHasNoErrors();
        $this->check($p, 2);
        [$a, $b] = DamagedStock::where('product_id', $p->id)->orderBy('id')->get()->all();
        $move = fn (DamagedStock $d, string $to) => $this->post(route('damaged-stock.move', $d->id), ['to' => $to, 'note' => 'n']);
        $move($a, 'scrapped')->assertSessionHasErrors();
        $move($a, 'repair')->assertSessionHasNoErrors();
        $move($a, 'restored')->assertSessionHasNoErrors();
        $this->check($p, 3);
        $move($b, 'scrap_requested')->assertSessionHasNoErrors();
        $move($b, 'scrapped')->assertSessionHasErrors(); // own request
        $this->be($this->other, 'staff_web');
        $move($b, 'scrapped')->assertSessionHasNoErrors();
        $this->check($p, 3);
        $scrap = ScrapItem::where('product_id', $p->id)->sole();
        $this->assertSame('scrap', $this->serial($s(2))->status);
        $this->assertToast('success', $this->post(route('scrap-items.remove-from-scrap', $scrap->id)));
        $this->check($p, 4);
        // Scrap from the product page also waits for approval.
        $this->postJson(route('scrap-items.add-to-scrap'), ['serial_ids' => $s(3), 'reason' => 'Dead'])->assertOk()->assertJson(['success' => true]);
        $this->check($p, 3);
        $this->assertSame('scrap_requested', DamagedStock::where('product_id', $p->id)->latest('id')->value('status'));
        $this->postJson(route('scrap-items.add-to-scrap'), ['serial_ids' => $s(3), 'reason' => 'Dead'])->assertStatus(400);
    }

    public function test_serials_can_only_fill_the_gap_between_stock_and_serials(): void
    {
        $p = $this->stocked(2);
        $d = ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'serials' => 'NEW-1'];
        $this->post(route('serials.store'), $d)->assertSessionHasErrors();
        $extra = ProductSerial::create(['product_id' => $p->id, 'warehouse_id' => $this->wh, 'auto_generated_serial' => 'EXTRA-1', 'cost_price' => 1, 'selling_price' => 1, 'final_price' => 1, 'status' => 'active']);
        $this->get(route('serials.show', $extra->id))->assertOk()->assertSee('Not in the warehouse');
        $this->post(route('serials.remove', $extra->id))->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->post(route('serials.remove', $this->serial($p->sku.'-1')->id))->assertSessionHasErrors();
        $this->serial($p->sku.'-1')->delete();
        $this->post(route('serials.store'), $d)->assertSessionHasNoErrors();
        $this->check($p, 2);
        $this->post(route('product-list.save-serial'), ['serial_id' => $this->serial('NEW-1')->id, 'manual_serial' => $p->sku.'-2'])->assertStatus(422);
        $this->post(route('product-list.save-serial'), ['serial_id' => $this->serial('NEW-1')->id, 'manual_serial' => 'NEW-2'])->assertOk();
        $this->assertSame('NEW-2', $this->serial('NEW-2')->final_serial);
    }

    public function test_every_page_and_export_opens(): void
    {
        $p = $this->stocked(3, 'serialized', ['min_stock_alert' => 5]);
        $this->post(route('engineer-stock.store'), ['engineer_id' => $this->engineer->id, 'product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 1, 'issue_date' => today()->toDateString(), 'serials' => $p->sku.'-1']);
        $this->post(route('damaged-stock.store'), ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 1, 'serials' => $p->sku.'-2', 'damage_date' => today()->toDateString(), 'reason' => 'x']);
        $this->post(route('stock-adjustments.store'), ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'type' => 'increase', 'quantity' => 1, 'reason' => StockAdjustment::REASONS[0]]);
        $ids = ['order' => PurchaseOrder::latest('id')->value('id'), 'receipt' => StockReceipt::latest('id')->value('id'), 'product' => $p->id, 'adjustment' => StockAdjustment::latest('id')->value('id'), 'stock' => EngineerStock::latest('id')->value('id'), 'serial' => $this->serial($p->sku.'-1')->id, 'damaged' => DamagedStock::latest('id')->value('id')];
        $skip = ['barcode.lookup', 'grn.edit', 'purchases.orders.edit', 'engineer-stock.verify-form', 'purchases.direct.edit', 'purchases.direct.show', 'purchases.direct.print', 'stock-transfers.show', 'stock-transfers.print'];
        $opened = 0;
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'demo/warehouse') || in_array($name, $skip, true) || array_diff($route->parameterNames(), array_keys($ids))) {
                continue;
            }
            $r = $this->get(route($name, array_intersect_key($ids, array_flip($route->parameterNames()))));
            $this->assertContains($r->getStatusCode(), [200, 302], $name);
            $opened++;
        }
        $this->assertGreaterThan(45, $opened);
        $this->get(route('product-list.view', $p->id))->assertOk();
        $this->get(route('product-list.edit', $p->id))->assertOk()->assertDontSee('name="stock_quantity"', false);
        $this->get(route('vendor_list.view', $this->vendor->id))->assertOk()->assertSee(PurchaseOrder::latest('id')->value('po_number'));
        foreach (['stock.index', 'stock.history', 'products.index', 'purchases.index', 'grn.index', 'engineer-stock.index', 'serials.index', 'damaged-stock.index', 'stock-transfers.index', 'stock-adjustments.index'] as $name) {
            $this->get(route($name, ['export' => 'excel', 'q' => 'Test']))->assertOk()->assertDownload();
        }
        foreach (['stock', 'purchase', 'ageing', 'valuation'] as $report) {
            $this->get(route('warehouse-reports.index', ['report' => $report, 'q' => $p->sku]))->assertOk()->assertSee($report === 'purchase' ? 'Test Vendor' : $p->sku);
            $this->get(route('warehouse-reports.index', ['report' => $report, 'export' => 'excel']))->assertDownload();
        }
        $this->get(route('stock.index', ['q' => $p->sku, 'level' => 'low']))->assertOk()->assertSee($p->sku);
        $this->get(route('warehouse/index'))->assertOk()->assertSee('Pending Actions')->assertSee('Engineer-held Stock')->assertSee($p->product_name);
    }

    public function test_every_module_route_needs_a_permission(): void
    {
        $viewer = $this->staff('Viewer');
        $role = Role::create(['name' => 'Stock Viewer Test', 'guard_name' => 'web'])->givePermissionTo('Warehouse Stock List', 'Warehouse Damaged Stock List');
        $viewer->assignRole($role);
        $p = $this->stocked(1, 'non_serialized');
        $this->post(route('damaged-stock.store'), ['product_id' => $p->id, 'warehouse_id' => $this->wh, 'quantity' => 1, 'damage_date' => today()->toDateString(), 'reason' => 'x']);
        $damaged = DamagedStock::latest('id')->first();
        $this->be($viewer, 'staff_web');
        $this->get(route('stock.index'))->assertOk()->assertDontSee(route('stock-adjustments.create'));
        $this->get(route('damaged-stock.show', $damaged->id))->assertOk();
        $this->postJson(route('damaged-stock.move', $damaged->id), ['to' => 'repair'])->assertForbidden();
        foreach (['purchases.index', 'grn.create', 'stock-adjustments.create', 'engineer-stock.index', 'serials.index', 'warehouse-reports.index', 'products.index', 'warehouse.analytics'] as $name) {
            $this->assertNotSame(200, $this->get(route($name))->status(), $name);
        }
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (str_starts_with($route->getActionName(), 'App\Http\Controllers\Warehouse\\')) {
                $this->assertNotNull(\App\Support\PanelPermission::forRoute($name, $route->methods()[0]), $name);
            }
        }
    }
}
