<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\ParentCategory;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;

class StockReportController extends Controller
{
    private const LEVELS = ['in' => 'In Stock', 'low' => 'Low Stock', 'out' => 'Out of Stock', 'inactive' => 'Inactive', 'scrap' => 'Scrap'];

    public function index(Request $request)
    {
        return view('crm/accounts/stock-request/index', $this->report($request));
    }

    public function warehouseIndex(Request $request)
    {
        return view('warehouse/stock-reports/index', $this->report($request));
    }

    /** The filtered report as an Excel file. */
    public function export(Request $request)
    {
        $path = storage_path('app/stock_report_'.Str::random(8).'.xlsx');
        $writer = SimpleExcelWriter::create($path);
        $writer->addHeader(['Product Name', 'SKU', 'Warehouse', 'Category', 'Brand', 'Quantity', 'Stock Level', 'Unit Price', 'Stock Value', 'Last Restocked']);

        foreach ($this->report($request)['stockReports'] as $product) {
            $writer->addRow([
                $product->product_name,
                $product->sku,
                $product->report_warehouse,
                $product->parentCategorie?->name ?? 'N/A',
                $product->brand?->name ?? 'N/A',
                (int) $product->stock_quantity,
                self::LEVELS[$product->report_level],
                $product->unit_price,
                $product->stock_value,
                $product->last_restocked_at ? substr($product->last_restocked_at, 0, 10) : '',
            ]);
        }

        $writer->close();

        return response()->download($path, 'stock_report.xlsx')->deleteFileAfterSend(true);
    }

    /** With a warehouse chosen, quantity, level, value and restock date are those of that warehouse. */
    private function report(Request $request): array
    {
        $filters = $request->only(['warehouse_id', 'parent_category_id', 'brand_id', 'level']);

        $warehouseId = (int) ($filters['warehouse_id'] ?? 0);
        $names = Warehouse::orderBy('name')->pluck('name', 'id');
        $stocks = WarehouseStock::when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->get(['product_id', 'warehouse_id', 'quantity', 'min_stock'])->groupBy('product_id');
        $restocked = $warehouseId ? StockMovement::where('warehouse_id', $warehouseId)->whereColumn('stock_after', '>', 'stock_before')->groupBy('product_id')->selectRaw('product_id, MAX(created_at) at')->pluck('at', 'product_id') : null;

        $products = Product::with(['brand', 'parentCategorie', 'subCategorie', 'warehouse'])
            ->withLastRestocked()
            ->whereNull('products.deleted_at')
            ->when($warehouseId, fn ($q) => $q->where(fn ($w) => $w->where('products.warehouse_id', $warehouseId)->orWhereIn('products.id', $stocks->keys())))
            ->when($filters['parent_category_id'] ?? null, fn ($q, $v) => $q->where('products.parent_category_id', $v))
            ->when($filters['brand_id'] ?? null, fn ($q, $v) => $q->where('products.brand_id', $v))
            ->orderBy('product_name')
            ->get()
            ->each(function (Product $product) use ($warehouseId, $names, $stocks, $restocked) {
                $rows = $stocks->get($product->id, collect());
                $product->report_level = $product->stockLevel();
                if ($warehouseId) {
                    $quantity = (int) $rows->sum('quantity');
                    if (! in_array($product->report_level, ['scrap', 'inactive'], true)) {
                        // Same rule as Stock Management: without its own minimum a warehouse is low when the company is low.
                        $minimum = $rows->first()?->min_stock;
                        $low = $minimum !== null ? $quantity <= $minimum : $product->report_level !== 'in';
                        $product->report_level = $quantity <= 0 ? 'out' : ($low ? 'low' : 'in');
                    }
                    $product->last_restocked_at = $restocked[$product->id] ?? null;
                    $product->stock_quantity = $quantity;
                    $product->report_warehouse = $names[$warehouseId] ?? 'N/A';
                } else {
                    $held = $rows->where('quantity', '>', 0);
                    $product->report_warehouse = $held->count() > 1 ? $held->map(fn ($s) => ($names[$s->warehouse_id] ?? '?').': '.$s->quantity)->implode(', ') : ($held->isEmpty() ? ($product->warehouse?->name ?? 'N/A') : ($names[$held->first()->warehouse_id] ?? 'N/A'));
                }
                $product->unit_price = (float) ($product->final_price ?: $product->selling_price ?: $product->cost_price);
                $product->stock_value = round($product->unit_price * (int) $product->stock_quantity, 2);
            });

        if (isset(self::LEVELS[$filters['level'] ?? ''])) {
            $products = $products->filter(fn (Product $product) => $product->report_level === $filters['level'])->values();
        }

        return [
            'stockReports' => $products,
            'filters' => $filters,
            'levels' => self::LEVELS,
            'warehouses' => $names,
            'categories' => ParentCategory::orderBy('name')->pluck('name', 'id'),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'summary' => [
                'Products' => $products->count(),
                'Units in Stock' => (int) $products->sum('stock_quantity'),
                'Stock Value' => '₹'.number_format($products->sum('stock_value'), 2),
                'Low Stock' => $products->filter(fn (Product $product) => $product->report_level === 'low')->count(),
                'Out of Stock' => $products->filter(fn (Product $product) => $product->report_level === 'out')->count(),
            ],
        ];
    }
}
