<?php

namespace Tests\Feature;

use App\Http\Controllers\ServiceRequestController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RecordServiceRequestPartUsageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('service_request_product_request_parts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('requested_quantity');
            $table->unsignedInteger('used_quantity')->default(0);
            $table->string('status');
            $table->timestamp('used_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        DB::table('service_request_product_request_parts')->insert([
            'id' => 1,
            'request_id' => 10,
            'product_id' => 20,
            'requested_quantity' => 5,
            'used_quantity' => 0,
            'status' => 'delivered',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_records_partial_and_complete_part_usage_without_changing_requested_quantity(): void
    {
        $controller = app(ServiceRequestController::class);

        Model::withoutEvents(fn () => $controller->recordPartUsage(Request::create('/', 'POST', [
            'request_part_id' => 1,
            'used_quantity' => 2,
        ]), 10, 20));

        $part = DB::table('service_request_product_request_parts')->find(1);
        $this->assertSame('delivered', $part->status);
        $this->assertSame(5, (int) $part->requested_quantity);
        $this->assertSame(2, (int) $part->used_quantity);
        $this->assertNotNull($part->used_at);

        Model::withoutEvents(fn () => $controller->recordPartUsage(Request::create('/', 'POST', [
            'request_part_id' => 1,
            'used_quantity' => 3,
        ]), 10, 20));

        $part = DB::table('service_request_product_request_parts')->find(1);
        $this->assertSame(5, (int) $part->used_quantity);
        $this->assertSame('used', $part->status);
        $this->assertSame(5, (int) $part->requested_quantity);
        $this->assertSame(5, (int) $part->used_quantity);
    }

    public function test_rejects_usage_greater_than_the_remaining_quantity(): void
    {
        DB::table('service_request_product_request_parts')
            ->where('id', 1)
            ->update(['used_quantity' => 4]);

        Model::withoutEvents(fn () => app(ServiceRequestController::class)->recordPartUsage(Request::create('/', 'POST', [
            'request_part_id' => 1,
            'used_quantity' => 2,
        ]), 10, 20));

        $part = DB::table('service_request_product_request_parts')->find(1);
        $this->assertSame(4, (int) $part->used_quantity);
        $this->assertSame('delivered', $part->status);
    }

    public function test_migration_backfills_quantity_for_existing_used_parts(): void
    {
        Schema::drop('service_request_product_request_parts');
        Schema::create('service_request_product_request_parts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('requested_quantity')->nullable();
            $table->string('status');
        });
        DB::table('service_request_product_request_parts')->insert([
            'id' => 1,
            'requested_quantity' => 3,
            'status' => 'used',
        ]);

        $migration = require database_path('migrations/2026_12_21_170000_add_used_quantity_to_service_request_product_request_parts_table.php');
        $migration->up();

        $part = DB::table('service_request_product_request_parts')->find(1);
        $this->assertSame(3, (int) $part->used_quantity);
    }
}
