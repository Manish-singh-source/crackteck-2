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
 * Shared steps of the warehouse tests. The schema uses MySQL features, so it runs on a migrated copy of the
 * MySQL database and rolls every change back:
 *
 *   WAREHOUSE_TEST_DB=crackteck_wh_test php artisan test tests/Feature/WarehouseModuleTest.php
 */
abstract class WarehouseTestCase extends TestCase
{
    use DatabaseTransactions;

    protected Staff $admin;

    protected Staff $other;

    protected Staff $engineer;

    protected Vendor $vendor;

    protected int $wh;

    protected int $wh2;

    protected int $n = 0;

    /** @var string[] label images that existed before the test */
    protected array $labels = [];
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
        $this->labels = glob(public_path('uploads/products/barcodes/*')) ?: [];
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
        // Several test runs may work side by side, so only labels of this run's own numbers are removed.
        foreach ($this->app ? ProductSerial::where('created_at', '>=', now()->subHour())->pluck('auto_generated_serial')->all() : [] as $code) {
            array_map('unlink', array_diff(glob(public_path('uploads/products/barcodes/barcode_'.$code.'_*')) ?: [], $this->labels));
        }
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
    protected function assertToast(string $type, \Illuminate\Testing\TestResponse $response): void
    {
        $response->assertRedirect();
        $last = collect(session('flasher::envelopes'))->last();
        $this->assertSame($type, $last?->getType(), (string) $last?->getMessage());
    }

    protected function staff(string $name, string $role = 'staff'): Staff
    {
        $n = ++$this->n;

        return Staff::forceCreate(['staff_code' => "TST-{$n}", 'staff_role' => $role, 'first_name' => $name, 'last_name' => 'Test', 'email' => "tst{$n}@example.test", 'phone' => "80000000{$n}", 'status' => 'active']);
    }

    protected function product(string $type = 'serialized', array $extra = []): Product
    {
        $like = Product::first();

        return Product::create($extra + ['brand_id' => $like->brand_id, 'parent_category_id' => $like->parent_category_id, 'warehouse_id' => $this->wh, 'product_name' => 'Test '.$type.' '.(++$this->n), 'hsn_code' => '8471', 'sku' => 'TST-SKU-'.$this->n, 'model_no' => 'M1', 'unit' => 'Piece', 'product_type' => $type,
            'brand_warranty' => '1 year', 'weight' => '1kg', 'cod' => 'no', 'installation' => 'no', 'cost_price' => 100, 'selling_price' => 150, 'tax' => 18, 'final_price' => 150, 'stock_quantity' => 0, 'stock_status' => 'out_of_stock', 'status' => 'active']);
    }

    protected function order(array $lines): PurchaseOrder
    {
        $this->post(route('purchases.orders.store'), ['vendor_id' => $this->vendor->id, 'po_date' => today()->toDateString(), 'warehouse_id' => $this->wh, 'save_as' => 'submit', 'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1], 'rate' => 100, 'gst_rate' => 18], $lines)])->assertSessionHasNoErrors();

        return PurchaseOrder::latest('id')->first();
    }

    protected function receive(array $source, Product $p, int $accepted, array $codes = [], int $damaged = 0, string $as = 'submit', array $extra = [])
    {
        return $this->post(route('grn.store'), $source + ['warehouse_id' => $this->wh, 'received_date' => today()->toDateString(), 'save_as' => $as, 'items' => [['product_id' => $p->id, 'received_quantity' => $accepted + $damaged, 'quantity' => $accepted, 'damaged_quantity' => $damaged, 'serials' => implode("\n", $codes)] + $extra]]);
    }

    /** Product with $qty units in the first warehouse, serials {sku}-1..n. */
    protected function stocked(int $qty, string $type = 'serialized', array $extra = []): Product
    {
        $p = $this->product($type, $extra);
        $o = $this->order([[$p, $qty]]);
        $this->receive(['po' => $o->id], $p, $qty, $type === 'serialized' ? array_map(fn ($i) => $p->sku.'-'.$i, range(1, $qty)) : [])->assertSessionHasNoErrors();
        $this->check($p, $qty);

        return $p->refresh();
    }

    protected function at(Product $p, int $wh): int
    {
        return (int) DB::table('warehouse_stocks')->where(['product_id' => $p->id, 'warehouse_id' => $wh])->value('quantity');
    }

    /** Company total, warehouse rows, movements and serial numbers must all agree. */
    protected function check(Product $p, int $total): void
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
                $this->assertSame((int) $q, ProductSerial::where(['product_id' => $p->id, 'warehouse_id' => $wh, 'deleted_at' => null])->whereIn('status', ProductSerial::ON_SHELF)->count(), 'serials in warehouse '.$wh);
            }
        }
    }

    protected function serial(string $code): ProductSerial
    {
        return ProductSerial::code($code)->firstOrFail();
    }

    protected function serviceRequest(): ServiceRequest
    {
        $c = Customer::forceCreate(['customer_code' => 'CT-'.(++$this->n), 'first_name' => 'Cust', 'email' => "c{$this->n}@example.test"]);

        return ServiceRequest::forceCreate(['request_id' => 'SR-T'.$this->n, 'customer_id' => $c->id, 'request_date' => today(), 'request_source' => 'system', 'status' => 'active']);
    }

    protected function transfer(string $from, string $to, Product $p, int $qty, array $codes = []): StockTransfer
    {
        $this->post(route('stock-transfers.store'), ['reason' => 'Restock', 'from' => $from, 'to' => $to, 'transfer_date' => today()->toDateString(), 'lines' => [['product_id' => $p->id, 'quantity' => $qty, 'serials' => implode("\n", $codes)]]])->assertSessionHasNoErrors();
        $t = StockTransfer::latest('id')->first();
        $this->post(route('stock-transfers.approve', $t->id), ['decision' => 'approve'])->assertSessionHasErrors();
        $this->be($this->other, 'staff_web');
        $this->post(route('stock-transfers.approve', $t->id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->be($this->admin, 'staff_web');

        return $t->refresh();
    }

    /** The engineer gives the OTP, the warehouse confirms the latest issue. */
    protected function handOver(): \App\Models\EngineerHandover
    {
        $h = \App\Models\EngineerHandover::latest('id')->first();
        $step = fn (array $d) => $this->post(route('engineer-stock.handover-step', $h->id), $d);
        $step(['do' => 'confirm'])->assertSessionHasErrors();
        $step(['do' => 'verify', 'otp' => '0000'])->assertSessionHasErrors();
        $step(['do' => 'verify', 'otp' => $h->refresh()->otp])->assertSessionHasNoErrors();
        $step(['do' => 'confirm'])->assertSessionHasNoErrors();

        return $h->refresh();
    }
}
