<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\ParentCategory;
use App\Models\Product;
use App\Models\Warehouse;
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
                $product->warehouse?->name ?? 'N/A',
                $product->parentCategorie?->name ?? 'N/A',
                $product->brand?->name ?? 'N/A',
                (int) $product->stock_quantity,
                self::LEVELS[$product->stockLevel()],
                $product->unit_price,
                $product->stock_value,
                $product->last_restocked_at ? substr($product->last_restocked_at, 0, 10) : '',
            ]);
        }

        $writer->close();

        return response()->download($path, 'stock_report.xlsx')->deleteFileAfterSend(true);
    }

    private function report(Request $request): array
    {
        $filters = $request->only(['warehouse_id', 'parent_category_id', 'brand_id', 'level']);

        $products = Product::with(['brand', 'parentCategorie', 'subCategorie', 'warehouse'])
            ->withLastRestocked()
            ->whereNull('products.deleted_at')
            ->when($filters['warehouse_id'] ?? null, fn ($q, $v) => $q->where('products.warehouse_id', $v))
            ->when($filters['parent_category_id'] ?? null, fn ($q, $v) => $q->where('products.parent_category_id', $v))
            ->when($filters['brand_id'] ?? null, fn ($q, $v) => $q->where('products.brand_id', $v))
            ->orderBy('product_name')
            ->get()
            ->each(function (Product $product) {
                $product->unit_price = (float) ($product->final_price ?: $product->selling_price ?: $product->cost_price);
                $product->stock_value = round($product->unit_price * (int) $product->stock_quantity, 2);
            });

        if (isset(self::LEVELS[$filters['level'] ?? ''])) {
            $products = $products->filter(fn (Product $product) => $product->stockLevel() === $filters['level'])->values();
        }

        return [
            'stockReports' => $products,
            'filters' => $filters,
            'levels' => self::LEVELS,
            'warehouses' => Warehouse::orderBy('name')->pluck('name', 'id'),
            'categories' => ParentCategory::orderBy('name')->pluck('name', 'id'),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'summary' => [
                'Products' => $products->count(),
                'Units in Stock' => (int) $products->sum('stock_quantity'),
                'Stock Value' => '₹'.number_format($products->sum('stock_value'), 2),
                'Low Stock' => $products->filter(fn (Product $product) => $product->stockLevel() === 'low')->count(),
                'Out of Stock' => $products->filter(fn (Product $product) => $product->stockLevel() === 'out')->count(),
            ],
        ];
    }
}
