<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Warehouse\Listing;
use App\Http\Controllers\Warehouse\SerialController;
use App\Models\ProductSerial;
use App\Services\Warehouse\SerialHistory;
use App\Support\RequestText;
use Illuminate\Http\Request;

/** Find one physical unit and see everything that happened to it. */
class TrackProductController extends Controller
{
    use Listing;

    public function index(Request $request)
    {
        RequestText::clean($request);
        $term = trim((string) $request->input('q'));
        $exact = $term === '' ? null : ProductSerial::whereNull('deleted_at')->code($term)->first();
        if ($exact) {
            return redirect()->route('track-product.show', $exact->id);
        }
        $like = self::like($request);

        return $this->listing($request, [
            'title' => 'Track Product', 'subtitle' => 'Search by SRB serial number, manufacturer serial number, SKU or product name. An exact serial number opens the unit at once.', 'export' => 'track-product',
            'rows' => ProductSerial::with(['product.brand', 'warehouse.branch', 'rack', 'engineerStock.engineer', 'customerWarranty'])->whereNull('deleted_at')
                ->where(fn ($q) => $like ? $q->where('auto_generated_serial', 'like', $like)->orWhere('manual_serial', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('sku', 'like', $like)->orWhere('product_name', 'like', $like)) : $q->whereRaw('1 = 0'))->latest('id'),
            'filters' => ['q' => ['Serial number, SKU or product name', 'text', 'Scan or type']],
            'columns' => ['SRB Serial' => fn ($s) => self::link(route('track-product.show', $s->id), $s->final_serial), 'Manufacturer Serial' => fn ($s) => $s->manual_serial ?? '—', 'Product' => fn ($s) => $s->product?->product_name, 'Brand / Model' => fn ($s) => implode(' / ', array_filter([$s->product?->brand?->name, $s->product?->model_no])), 'SKU' => fn ($s) => $s->product?->sku,
                'Now with' => fn ($s) => SerialHistory::custodian($s), 'Rack / Bin' => fn ($s) => $s->rack?->label() ?? '—', 'Status' => fn ($s) => self::badge(ProductSerial::STATUSES, $s->status)],
            'actions' => fn ($s) => [['Track', route('track-product.show', $s->id)]],
            'note' => $like ? null : 'Enter something to search for.',
        ]);
    }

    /** Old search form address. */
    public function search(Request $request)
    {
        return redirect()->route('track-product.index', ['q' => $request->input('search_term')]);
    }

    public function show(ProductSerial $serial)
    {
        return view('warehouse.module.show', SerialController::page($serial, route('track-product.index')));
    }
}
