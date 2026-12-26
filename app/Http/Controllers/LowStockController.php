<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Warehouse\Listing;
use App\Http\Controllers\Warehouse\ReportController;
use App\Models\Product;
use App\Services\Warehouse\LowStock;
use App\Support\PanelPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;

class LowStockController extends Controller
{
    use Listing;

    /**
     * Display low stock alert page for warehouse.
     */
    public function index()
    {
        $lowStockProducts = Product::with(['brand', 'parentCategorie', 'subCategorie', 'warehouse'])
            ->withLastRestocked()->stockAlert()
            ->orderBy('stock_quantity', 'asc')
            ->get();

        return view('crm/accounts/low-stock-alert', compact('lowStockProducts'));
    }

    /** Warehouse > Low Stock: what to reorder, with the purchase order one click away. */
    public function warehouseIndex(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $q = mb_strtolower(trim((string) $request->input('q')));
        $all = LowStock::rows();
        $rows = $all->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['product']->product_name.' '.$r['product']->sku), $q)))
            ->when($request->integer('warehouse_id'), fn ($c, $w) => $c->filter(fn ($r) => $r['warehouse']?->id === $w))->when($request->integer('category_id'), fn ($c, $v) => $c->filter(fn ($r) => (int) $r['product']->parent_category_id === $v))
            ->when($request->integer('brand_id'), fn ($c, $v) => $c->filter(fn ($r) => (int) $r['product']->brand_id === $v))->when(in_array($request->input('status'), ['low', 'out'], true), fn ($c) => $c->where('status', $request->input('status')))->values();
        $count = fn (string $s) => $all->where('status', $s)->pluck('product.id')->unique()->count();

        return $this->listing($request, [
            'title' => 'Low Stock', 'subtitle' => 'Products at or below their minimum. The minimum is set on the product, or per warehouse on its stock page.', 'export' => 'low-stock', 'rows' => $rows,
            'cards' => [['Low stock products', $count('low'), 'warning', route('warehouse.low-stock.index', ['status' => 'low'])], ['Out of stock products', $count('out'), 'danger', route('warehouse.low-stock.index', ['status' => 'out'])]],
            'filters' => ['q' => ['Product', 'text', 'Name or SKU'], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'category_id' => ['Category', 'select', self::categories()], 'brand_id' => ['Brand', 'select', self::brands()], 'status' => ['Status', 'select', ['low' => 'Low stock', 'out' => 'Out of stock']]],
            'columns' => ReportController::lowColumns(),
            'actions' => fn ($r) => [PanelPermission::allowsRoute('product-list.view') ? ['View Product', route('product-list.view', $r['product']->id)] : null, PanelPermission::allowsRoute('stock.show') ? ['Stock', route('stock.show', $r['product']->id)] : null,
                PanelPermission::allowsRoute('purchases.orders.create') ? ['Create Purchase Order', route('purchases.orders.create', array_filter(['product_id' => $r['product']->id, 'quantity' => $r['suggested'], 'warehouse_id' => $r['warehouse']?->id]))] : null],
            'note' => 'A warehouse is listed on its own when it has its own minimum. Suggested purchase = the reorder quantity, or more when that is needed to reach the minimum.',
        ]);
    }

    public function exportLowStock()
    {
        $lowStockProducts = Product::with(['brand', 'parentCategorie', 'subCategorie', 'warehouse'])
            ->withLastRestocked()->stockAlert()
            ->orderBy('stock_quantity', 'asc')
            ->get();

        // Create a new Excel instance spatie/simple-excel
        $tempXlsxPath = storage_path('app/product_sheet_'.Str::random(8).'.xlsx');
        $writer = SimpleExcelWriter::create($tempXlsxPath);

        // Add data rows
        foreach ($lowStockProducts as $product) {
            $writer->addRow([
                'Product Name' => $product->product_name,
                'SKU' => $product->sku,
                'Brand' => $product->brand?->name ?? 'N/A',
                'Category' => $product->parentCategorie?->name ?? 'N/A',
                'Sub Category' => $product->subCategorie?->name ?? 'N/A',
                'Warehouse' => $product->warehouse?->name ?? 'N/A',
                'Stock Quantity' => $product->stock_quantity,
            ]);
        }

        // Close the writer

        $writer->close();

        return response()->download($tempXlsxPath, 'products_sheet.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
