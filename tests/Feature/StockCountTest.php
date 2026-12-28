<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Staff;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockCountItem;

/** Stock report per warehouse, and counting a warehouse. See WarehouseTestCase for how to run it. */
class StockCountTest extends WarehouseTestCase
{
    private function report(array $filter, Product $p): ?Product
    {
        return $this->get(route('stock-report.index', $filter))->assertOk()->viewData('stockReports')->firstWhere('id', $p->id);
    }

    private function start(): StockCount
    {
        StockCount::whereIn('status', StockCount::OPEN)->update(['status' => 'cancelled']);
        $this->post(route('stock-counts.store'), ['warehouse_id' => $this->wh])->assertSessionHasNoErrors();

        return StockCount::latest('id')->first();
    }

    private function item(StockCount $c, Product $p): StockCountItem
    {
        return $c->items()->where('product_id', $p->id)->firstOrFail();
    }

    private function enter(StockCount $c, Product $p, array $line)
    {
        return $this->put(route('stock-counts.update', $c->id), ['items' => [$this->item($c, $p)->id => $line]]);
    }

    private function send(StockCount $c)
    {
        return $this->post(route('stock-counts.submit', $c->id), ['partial' => 1]);
    }

    private function approve(StockCount $c, ?Staff $by = null)
    {
        $this->be($by ?? $this->other, 'staff_web');
        $r = $this->post(route('stock-counts.decide', $c->id), ['decision' => 'approve']);
        $this->be($this->admin, 'staff_web');

        return $r;
    }

    public function test_stock_report_shows_the_stock_of_the_chosen_warehouse(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $t = $this->transfer("w:{$this->wh}", "w:{$this->wh2}", $p, 2);
        $this->post(route('stock-transfers.dispatch', $t->id), []);
        $this->post(route('stock-transfers.receive', $t->id), ['items' => [$t->items()->first()->id => ['received' => 2, 'damaged' => 0]]]);

        $this->assertSame(5, (int) $this->report([], $p)->stock_quantity);
        $this->assertStringContainsString(': 3', $this->report([], $p)->report_warehouse);
        foreach ([$this->wh => 3, $this->wh2 => 2] as $wh => $units) {
            $row = $this->report(['warehouse_id' => $wh], $p);
            $this->assertSame($units, (int) $row->stock_quantity);
            $this->assertEquals($units * 150, $row->stock_value);
            $all = $this->get(route('stock-report.index', ['warehouse_id' => $wh]));
            $sum = \DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->whereNull('p.deleted_at')->where('s.warehouse_id', $wh)->sum('s.quantity');
            $this->assertSame((int) $sum, $all->viewData('summary')['Units in Stock']);
            $this->get(route('stock-report.export', ['warehouse_id' => $wh]))->assertOk()->assertDownload();
            $this->get(route('warehouse.stock-report.index', ['warehouse_id' => $wh]))->assertOk()->assertSee($p->sku);
            foreach (['in', 'low', 'out', 'inactive', 'scrap'] as $level) {
                foreach ($this->get(route('stock-report.index', ['warehouse_id' => $wh, 'level' => $level]))->assertOk()->viewData('stockReports') as $q) {
                    $this->assertSame($level, $q->report_level);
                }
            }
        }
        $this->assertSame(5, (int) $p->refresh()->stock_quantity); // the report changes nothing
    }

    public function test_differences_change_stock_only_after_someone_else_approves(): void
    {
        [$less, $more, $same] = [$this->stocked(5, 'non_serialized'), $this->stocked(3, 'non_serialized'), $this->stocked(4, 'non_serialized')];
        $c = $this->start();
        $this->post(route('stock-counts.store'), ['warehouse_id' => $this->wh])->assertSessionHasErrors(); // one open count per warehouse
        $this->send($c)->assertSessionHasErrors(); // nothing counted
        $this->enter($c, $less, ['counted' => 'x'])->assertSessionHasErrors();
        $this->enter($c, $less, ['counted' => 2])->assertSessionHasNoErrors();
        $this->enter($c, $more, ['counted' => 7, 'note' => 'Behind the door'])->assertSessionHasNoErrors();
        $this->enter($c, $same, ['counted' => 4])->assertSessionHasNoErrors();
        $this->get(route('stock-counts.edit', ['count' => $c->id, 'q' => $less->sku]))->assertOk()->assertSee($less->product_name);
        $this->get(route('stock-counts.show', $c->id))->assertOk()->assertSee('Behind the door')->assertSee('-3')->assertSee('+4');
        $this->post(route('stock-counts.submit', $c->id))->assertSessionHasErrors(); // other products are not counted
        $this->send($c)->assertSessionHasNoErrors();
        $this->check($less, 5);
        $this->enter($c, $less, ['counted' => 1])->assertSessionHasErrors(); // locked while waiting
        $this->approve($c, $this->admin)->assertSessionHasErrors(); // own count
        $this->check($less, 5);
        $this->approve($c)->assertSessionHasNoErrors();
        $this->check($less, 2);
        $this->check($more, 7);
        $this->check($same, 4);
        $this->assertSame(2, StockAdjustment::where(['stock_count_id' => $c->id, 'status' => 'approved'])->count());
        $this->approve($c)->assertSessionHasErrors(); // not twice
        $this->check($less, 2);
        $this->get(route('stock-counts.show', $c->id))->assertOk()->assertSee('Stock corrections made');
        $this->get(route('stock-counts.show', ['count' => $c->id, 'export' => 'excel']))->assertDownload();
        foreach ([[], ['status' => 'approved'], ['export' => 'excel']] as $q) {
            $this->get(route('stock-counts.index', $q))->assertOk();
        }
        $this->get(route('stock-counts.create'))->assertOk();
    }

    public function test_serial_numbers_show_which_units_are_missing_or_new(): void
    {
        $p = $this->stocked(4);
        $s = fn (int $i) => $p->sku.'-'.$i;
        $c = $this->start();
        $this->enter($c, $p, ['counted' => 3])->assertSessionHasErrors(); // which one is missing?
        $elsewhere = $this->stocked(1);
        $this->enter($c, $p, ['serials' => $s(1)."\n".$elsewhere->sku.'-1'])->assertSessionHasErrors();
        $this->enter($c, $p, ['counted' => 9, 'serials' => $s(1)])->assertSessionHasErrors();
        // Unit 1 scanned with both of its numbers, 2 found, 3 and 4 missing, one unknown unit.
        $this->enter($c, $p, ['serials' => implode("\n", [$s(1), $this->serial($s(1))->auto_generated_serial, $s(2), 'EXTRA-'.$p->sku])])->assertSessionHasNoErrors();
        $this->assertSame(3, $this->item($c, $p)->counted_quantity);
        $this->send($c)->assertSessionHasNoErrors();
        $this->approve($c)->assertSessionHasNoErrors();
        $this->check($p, 3);
        $this->assertSame(['active', 'lost', 'lost', 'active'], [$this->serial($s(2))->status, $this->serial($s(3))->status, $this->serial($s(4))->status, $this->serial('EXTRA-'.$p->sku)->status]);
    }

    public function test_equal_serial_count_needs_no_scan_and_a_swap_is_found(): void
    {
        [$plain, $swap, $gone] = [$this->stocked(2), $this->stocked(2), $this->stocked(2)];
        $c = $this->start();
        $this->enter($c, $plain, ['counted' => 2])->assertSessionHasNoErrors();
        $this->enter($c, $swap, ['serials' => $swap->sku.'-1 SWAP-'.$swap->sku])->assertSessionHasNoErrors();
        $this->enter($c, $gone, ['counted' => 0])->assertSessionHasNoErrors();
        $this->send($c)->assertSessionHasNoErrors();
        $this->approve($c)->assertSessionHasNoErrors();
        $this->check($plain, 2);
        $this->check($swap, 2);
        $this->check($gone, 0);
        $this->assertSame('lost', $this->serial($swap->sku.'-2')->status);
    }

    public function test_goods_moved_after_counting_are_not_undone(): void
    {
        $p = $this->stocked(10, 'non_serialized');
        $c = $this->start();
        $this->enter($c, $p, ['counted' => 8]);
        $t = $this->transfer("w:{$this->wh}", "w:{$this->wh2}", $p, 3);
        $this->post(route('stock-transfers.dispatch', $t->id), [])->assertSessionHasNoErrors();
        $this->get(route('stock-counts.edit', ['count' => $c->id, 'q' => $p->sku]))->assertSee('Now 7');
        $this->enter($c, $p, ['counted' => 8, 'note' => 'same']); // saving the page again keeps the difference
        $this->assertSame(-2, $this->item($c, $p)->difference());
        $this->send($c)->assertSessionHasNoErrors();
        $this->approve($c)->assertSessionHasNoErrors();
        $this->assertSame(5, $this->at($p, $this->wh));
    }

    public function test_send_back_counted_again_add_product_and_cancel(): void
    {
        [$p, $ok, $new] = [$this->stocked(5, 'non_serialized'), $this->stocked(2, 'non_serialized'), $this->product('non_serialized')];
        $c = $this->start();
        $this->post(route('stock-counts.add-product', $c->id), ['product_id' => $new->id])->assertSessionHasNoErrors();
        $this->post(route('stock-counts.add-product', $c->id), ['product_id' => $new->id])->assertSessionHasErrors();
        $this->enter($c, $p, ['counted' => 3]);
        $this->enter($c, $ok, ['counted' => 2]);
        $this->enter($c, $new, ['counted' => 6]);
        $this->send($c);
        $this->be($this->other, 'staff_web');
        $this->post(route('stock-counts.decide', $c->id), ['decision' => 'recount'])->assertSessionHasErrors();
        $this->post(route('stock-counts.decide', $c->id), ['decision' => 'recount', 'note' => 'Check again'])->assertSessionHasNoErrors();
        $this->be($this->admin, 'staff_web');
        $this->assertSame([null, 2], [$this->item($c, $p)->counted_quantity, $this->item($c, $ok)->counted_quantity]);
        $this->get(route('stock-counts.edit', $c->id))->assertOk()->assertSee('Check again');
        $this->enter($c, $p, ['counted' => 5]);
        $this->enter($c, $new, ['counted' => 6]);
        $this->send($c)->assertSessionHasNoErrors();
        $this->approve($c)->assertSessionHasNoErrors();
        $this->check($p, 5);
        $this->check($new, 6);

        $c = $this->start();
        $this->enter($c, $p, ['counted' => 0]);
        $this->post(route('stock-counts.cancel', $c->id))->assertSessionHasNoErrors();
        $this->send($c)->assertSessionHasErrors();
        $this->check($p, 5);
    }

    public function test_reserved_units_cannot_be_counted_away(): void
    {
        $p = $this->stocked(5, 'non_serialized');
        $this->transfer("w:{$this->wh}", "w:{$this->wh2}", $p, 4);
        $c = $this->start();
        $this->enter($c, $p, ['counted' => 2])->assertSessionHasNoErrors();
        $this->send($c)->assertSessionHasErrors();
        $this->check($p, 5);
    }
}
