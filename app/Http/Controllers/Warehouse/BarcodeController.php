<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\AmcProduct;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Warehouse;
use App\Models\Warranty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Milon\Barcode\Facades\DNS1DFacade;
use Milon\Barcode\Facades\DNS2DFacade;

/**
 * Row 110: barcode scanning (camera or USB scanner) to identify a unit / product.
 * Row 238: barcode report (which units have labels, where they are, what state they are in).
 */
class BarcodeController extends Controller
{
    public function scan()
    {
        return view('warehouse.barcode.scan');
    }

    /** JSON look-up for a scanned code: serial, SKU / model, AMC device barcode or warranty number. */
    public function lookup(Request $request)
    {
        $code = trim((string) $request->input('code'));
        if ($code === '') {
            return response()->json(['found' => false, 'message' => 'Nothing scanned.'], 422);
        }
        $results = [];

        $serial = ProductSerial::with(['product.brand', 'warehouse.branch'])
            ->where(fn ($q) => $q->where('auto_generated_serial', $code)->orWhere('manual_serial', $code))->first();
        if ($serial) {
            $warranty = Warranty::where('product_serial_id', $serial->id)->orWhere('serial_number', $code)->latest('id')->first();
            $results[] = [
                'type' => 'Product unit (serial)',
                'title' => $serial->product?->product_name ?? 'Unknown product',
                'lines' => array_filter([
                    'SRB serial' => $serial->final_serial,
                    'Manufacturer serial' => $serial->manual_serial,
                    'Rack / bin' => $serial->rack?->label(),
                    'SKU' => $serial->product?->sku,
                    'Brand' => $serial->product?->brand?->name,
                    'Status' => ProductSerial::STATUSES[$serial->status][0] ?? $serial->status,
                    'Warehouse' => $serial->warehouse ? $serial->warehouse->name.($serial->warehouse->branch ? ' · '.$serial->warehouse->branch->name : '') : null,
                    'Selling price' => $serial->final_price ? '₹'.number_format((float) $serial->final_price, 2) : null,
                    'Warranty' => $warranty ? $warranty->warranty_number.' (until '.optional($warranty->end_date)->format('d M Y').')' : null,
                ]),
                'links' => array_filter([
                    'Track' => route('track-product.show', $serial->id),
                    'Product' => route('product-list.view', $serial->product_id),
                    'Warranty' => $warranty ? route('warranty-master.show', $warranty->id) : null,
                ]),
            ];
        }

        foreach (Product::with('brand')->where('sku', $code)->orWhere('model_no', $code)->limit(5)->get() as $p) {
            $results[] = [
                'type' => 'Product (SKU / model)',
                'title' => $p->product_name,
                'lines' => array_filter(['SKU' => $p->sku, 'Model' => $p->model_no, 'Brand' => $p->brand?->name, 'Stock (all warehouses)' => (string) (int) $p->stock_quantity,
                    'By warehouse' => $p->warehouseStocks()->with('warehouse')->get()->map(fn ($w) => ($w->warehouse?->name ?? '?').': '.$w->quantity)->implode(', ')]),
                'links' => ['Product' => route('product-list.view', $p->id)],
            ];
        }

        // The same label serves every term of a renewed AMC: show the term that runs now, else the latest one.
        $devices = AmcProduct::with(['amc.customer', 'amc.amcPlan'])->where('barcode', $code)->orderByDesc('id')->get();
        $device = $devices->first(fn ($d) => $d->amc && $d->amc->contractStart()?->lte(today()) && $d->amc->contractEnd()?->gte(today())) ?? $devices->first();
        if ($device) {
            $results[] = [
                'type' => 'AMC device',
                'title' => $device->name,
                'lines' => array_filter([
                    'Barcode' => $device->barcode, 'Model' => $device->model_no, 'Brand' => $device->brand, 'MAC / serial' => $device->mac_address,
                    'AMC' => $device->amc?->request_id, 'Customer' => $device->amc?->customer ? trim($device->amc->customer->first_name.' '.$device->amc->customer->last_name) : null,
                    'Contract' => $device->amc ? $device->amc->contractStart()?->format('d M Y').' – '.$device->amc->contractEnd()?->format('d M Y') : null,
                ]),
                'links' => $device->amc ? ['AMC' => route('amcs-request.view', $device->amc_id)] : [],
            ];
        }

        $warranty = Warranty::where('warranty_number', $code)->first();
        if ($warranty && ! $serial) {
            $results[] = [
                'type' => 'Warranty',
                'title' => $warranty->warranty_number,
                'lines' => array_filter(['Serial' => $warranty->serial_number, 'Customer' => $warranty->customer_name, 'Valid until' => optional($warranty->end_date)->format('d M Y')]),
                'links' => ['Warranty' => route('warranty-master.show', $warranty->id)],
            ];
        }

        return response()->json([
            'found' => (bool) $results,
            'code' => $code,
            'results' => $results,
            'message' => $results ? null : "No unit, product, AMC device or warranty matches “{$code}”.",
        ]);
    }

    /** Row 238: every serial-tracked unit with its barcode, product, warehouse and state. */
    public function report(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $query = ProductSerial::query()->from('product_serials as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->leftJoin('branches as b', 'b.id', '=', 'w.branch_id')
            ->whereNull('s.deleted_at')
            ->when($request->integer('product_id'), fn ($q, $v) => $q->where('s.product_id', $v))
            ->when($request->input('status'), fn ($q, $v) => $q->where('s.status', $v))
            ->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('s.warehouse_id', $v))
            ->when($request->input('label') === 'missing', fn ($q) => $q->where(fn ($w) => $w->whereNull('s.barcode_url')->orWhere('s.barcode_url', '')))
            ->when($request->input('label') === 'has', fn ($q) => $q->whereNotNull('s.barcode_url')->where('s.barcode_url', '!=', ''))
            ->when(trim((string) $request->input('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('s.auto_generated_serial', 'like', "%{$v}%")->orWhere('s.manual_serial', 'like', "%{$v}%")));

        $summary = (clone $query)->selectRaw("p.id, p.product_name, p.sku,
                COUNT(*) total, SUM(s.status IN ('active','reserved')) in_stock, SUM(s.status IN ('sold','delivered','installed','used')) sold, SUM(s.status='scrap') scrap, SUM(s.status IN ('inactive','in_transit','dispatched')) transit,
                SUM(s.barcode_url IS NULL OR s.barcode_url='') no_label")
            ->groupBy('p.id', 'p.product_name', 'p.sku')->orderBy('p.product_name')->get();

        $rows = (clone $query)->select('s.*', 'p.product_name', 'p.sku', 'w.name as warehouse', 'b.name as branch')->orderBy('p.product_name')->orderBy('s.id');

        if ($request->input('export') === 'csv') {
            $data = $rows->get();

            return response()->streamDownload(function () use ($data) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['SRB serial / barcode', 'Manufacturer serial', 'Product', 'SKU', 'Status', 'Warehouse', 'Branch', 'Label image', 'Added']);
                foreach ($data as $r) {
                    fputcsv($out, [$r->final_serial, $r->manual_serial, $r->product_name, $r->sku, $r->status, $r->warehouse, $r->branch, $r->barcode_url ? 'yes' : 'missing', $r->created_at]);
                }
                fclose($out);
            }, 'barcode-report.csv', ['Content-Type' => 'text/csv']);
        }

        // AMC devices have their own barcodes (row 155)
        $amcDevices = DB::table('amc_products')->whereNull('deleted_at')
            ->selectRaw('COUNT(*) total, SUM(barcode IS NOT NULL) labelled')->first();

        return view('warehouse.barcode.report', [
            'summary' => $summary,
            'rows' => $rows->paginate(50)->withQueryString(),
            'products' => Product::whereIn('id', ProductSerial::distinct()->pluck('product_id'))->orderBy('product_name')->get(['id', 'product_name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'amcDevices' => $amcDevices,
        ]);
    }

    /** Create the missing label images for the units in the report filter. */
    public function generateMissing(Request $request)
    {
        $serials = ProductSerial::where(fn ($q) => $q->whereNull('barcode_url')->orWhere('barcode_url', ''))
            ->when($request->integer('product_id'), fn ($q, $v) => $q->where('product_id', $v))->limit(500)->get();
        $dir = public_path('uploads/products/barcodes');
        File::ensureDirectoryExists($dir);
        foreach ($serials as $s) {
            $code = $s->final_serial;
            if (! $code) {
                continue;
            }
            $file = 'barcode_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $code).'_'.time().'.png';
            File::put($dir.'/'.$file, base64_decode(DNS1DFacade::getBarcodePNG($code, 'C128')));
            $s->update(['barcode_url' => 'uploads/products/barcodes/'.$file]);
        }

        return back()->with('success', $serials->count().' label image(s) created.');
    }

    /** Printable sheet of labels for the filtered units (in stock by default). */
    public function labels(Request $request)
    {
        $picked = $request->integer('serial') || $request->integer('receipt') || $request->input('status') || SerialController::like($request, 'srb') || SerialController::like($request, 'manufacturer');
        $query = SerialController::search($request)->with('product')->when($request->integer('serial'), fn ($q, $v) => $q->whereKey($v))->when($request->integer('receipt'), fn ($q, $v) => $q->where('stock_receipt_id', $v))
            // Without a choice: units on the shelf.
            ->when(! $picked, fn ($q) => $q->whereIn('status', ProductSerial::ON_SHELF))->orderBy('id');
        $total = (clone $query)->count();
        $labels = $query->limit(500)->get()->map(fn ($s) => [
            'code' => $s->final_serial, 'maker' => $s->manual_serial, 'name' => $s->product?->product_name,
            'svg' => DNS1DFacade::getBarcodeSVG($s->final_serial, 'C128', 1.4, 45, 'black', false), 'qr' => DNS2DFacade::getBarcodeSVG($s->final_serial, 'QRCODE', 2.4, 2.4),
        ]);
        return view('warehouse.barcode.labels', compact('labels', 'total'));
    }
}
