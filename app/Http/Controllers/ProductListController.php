<?php

namespace App\Http\Controllers;

use App\Helpers\FileUpload;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Brand;
use App\Models\ParentCategory;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariantAttribute;
use App\Models\SubCategory;
use App\Models\Vendor;
use App\Models\VendorPurchaseOrder;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ProductListController extends Controller
{
    use \App\Http\Controllers\Warehouse\Listing;

    /** Product catalogue, the same for every branch. */
    public function index(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $like = self::like($request);
        $status = in_array($request->input('status'), ['active', 'inactive'], true) ? $request->input('status') : null;
        $may = fn (string $r) => \App\Support\PanelPermission::allowsRoute($r);

        return $this->listing($request, [
            'title' => 'Product Catalogue', 'subtitle' => 'Adding a product does not add stock. Stock is received with a GRN.', 'export' => 'products',
            'buttons' => [['Add New Product', route('product-list.create'), 'product-list.create'], ['Opening Stock Import', route('opening-stock.create'), 'opening-stock.create']],
            'rows' => Product::with(['brand', 'parentCategorie', 'subCategorie'])->whereNull('deleted_at')->when($status, fn ($q) => $q->where('status', $status))->when($request->integer('category_id'), fn ($q, $v) => $q->where('parent_category_id', $v))->when($request->integer('brand_id'), fn ($q, $v) => $q->where('brand_id', $v))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('product_name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('model_no', 'like', $like)->orWhere('hsn_code', 'like', $like)))->latest('id'),
            'filters' => ['q' => ['Search', 'text', 'Name, SKU, model or HSN'], 'category_id' => ['Category', 'select', ParentCategory::orderBy('name')->pluck('name', 'id')], 'brand_id' => ['Brand', 'select', Brand::orderBy('name')->pluck('name', 'id')], 'status' => ['Status', 'select', ['active' => 'Active', 'inactive' => 'Inactive']]],
            'columns' => [
                'Product Name' => fn ($p) => new \Illuminate\Support\HtmlString(($p->main_product_image ? '<img src="'.e(asset($p->main_product_image)).'" alt="" width="40" height="40" class="rounded me-2" loading="lazy">' : '').'<a href="'.e(route('product-list.view', $p->id)).'">'.e($p->product_name).'</a>'),
                'SKU' => fn ($p) => $p->sku, 'Category' => fn ($p) => $p->parentCategorie?->name.($p->subCategorie ? ' / '.$p->subCategorie->name : ''), 'Brand' => fn ($p) => $p->brand?->name, 'Model Number' => fn ($p) => $p->model_no, 'HSN Code' => fn ($p) => $p->hsn_code, 'GST %' => fn ($p) => $p->tax !== null ? (float) $p->tax : '', 'Unit' => fn ($p) => $p->unit,
                'Product Type' => fn ($p) => Product::TYPES[$p->product_type] ?? $p->product_type, 'Selling Price (₹)' => fn ($p) => (float) $p->selling_price, 'Total Stock' => fn ($p) => (int) $p->stock_quantity,
                'Status' => fn ($p) => self::badge(['active' => ['Active', 'success'], 'inactive' => ['Inactive', 'danger']], $p->status),
            ],
            'actions' => fn ($p) => [$may('product-list.view') ? ['View', route('product-list.view', $p->id)] : null, $may('product-list.edit') ? ['Edit', route('product-list.edit', $p->id)] : null, $may('stock.show') ? ['Stock', route('stock.show', $p->id)] : null],
        ]);
    }

    /**
     * Create new product
     */
    public function create()
    {
        $vendors = Vendor::selectRaw(
            "id, CONCAT(vendor_code, ' - ', first_name, ' ', last_name) AS name"
        )->where('status', 'active')->pluck('name', 'id');
        $vendorPurchaseOrders = VendorPurchaseOrder::orderBy('invoice_number')
            ->pluck('invoice_number', 'id');
        $brands = Brand::where('status', 'active')->pluck('name', 'id');
        $parentCategories = ParentCategory::where('status', 'active')->pluck('name', 'id');
        // $subCategories = SubCategory::pluck('name', 'id');
        $warehouses = Warehouse::where('status', 'active')->pluck('name', 'id');
        $warehouseRacks = WarehouseRack::pluck('rack_name', 'id');
        $zoneAreas = WarehouseRack::pluck('zone_area', 'id');
        $rackNo = WarehouseRack::pluck('rack_no', 'id');
        $levelNo = WarehouseRack::pluck('level_no', 'id');
        $positionNo = WarehouseRack::pluck('position_no', 'id');
        $variationAttributes = ProductVariantAttribute::where('status', 'active')->with('values')->get();

        $variationAttributeValues = [];
        foreach ($variationAttributes as $attribute) {
            $variationAttributeValues[$attribute->name] = $attribute->values->pluck('value');
        }

        // Initialize empty selectedVariations for create page
        $selectedVariations = [];

        return view('/warehouse/product-list/create', compact('brands', 'vendors', 'vendorPurchaseOrders', 'parentCategories', 'warehouses', 'warehouseRacks', 'zoneAreas', 'rackNo', 'levelNo', 'positionNo', 'variationAttributes', 'variationAttributeValues', 'selectedVariations'));
    }

    /**
     * Store new product
     *
     * @return void
     */
    public function store(StoreProductRequest $request)
    {
        DB::beginTransaction();

        try {
            $data = $request->validated();

            // Process product variations
            // Format: ["Color" => ["Red", "Blue"], "Size" => ["Large"]]
            // Store as: {"Color": ["Red", "Blue"], "Size": ["Large"]}
            if (isset($data['variations']) && is_array($data['variations'])) {
                $data['variation_options'] = $data['variations'];
                unset($data['variations']);
            } else {
                $data['variation_options'] = null;
            }

            // Calculate final price (DO NOT trust client)
            // $data['final_price'] =
            //     ($data['selling_price'] ?? 0)
            //     - ($data['discount_price'] ?? 0)
            //     + (($data['selling_price'] ?? 0) * ($data['tax'] ?? 0) / 100);

            // Main image
            if ($request->hasFile('main_product_image')) {
                $data['main_product_image'] = FileUpload::fileUpload($request->file('main_product_image'), 'uploads/products/images/');
            }

            // Additional images
            if ($request->hasFile('additional_product_images')) {
                $images = [];
                foreach ($request->file('additional_product_images') as $file) {
                    $images[] = FileUpload::fileUpload($file, 'uploads/products/images/');
                }
                $data['additional_product_images'] = json_encode($images);
            }

            // Datasheet
            if ($request->hasFile('datasheet_manual')) {
                $data['datasheet_manual'] = FileUpload::fileUpload($request->file('datasheet_manual'), 'uploads/products/datasheets/');
            }

            $data['sku'] = trim((string) ($data['sku'] ?? '')) ?: self::newSku();
            // A new product has no stock: it comes in with a GRN.
            $data['manufacturer_serial_required'] ??= false;
            $product = new Product($data + ['stock_quantity' => 0, 'stock_status' => 'out_of_stock']);
            $product->applyWarrantyDuration();
            $product->save();

            DB::commit();

            return redirect()
                ->route('products.index')
                ->with('success', 'Product created successfully!');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()
                ->with('error', 'Error creating product.')
                ->withInput();
        }
    }

    /**
     * View product details
     *
     * @param  int  $id
     * @return void
     */
    public function view($id)
    {
        $product = Product::with([
            'brand',
            'parentCategorie',
            'subCategorie',
            'warehouse',
            'warehouseRack',
            'warehouseStocks.warehouse',
            'productSerials' => function ($query) {
                $query->where('status', 'active'); // Only show active serial numbers
            },
        ])->findOrFail($id);

        // Prepare variations for display
        return view('/warehouse/product-list/view', compact('product'));
    }

    /**
     * Render one printable barcode label per selected serial.
     */
    public function printBarcodes(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        $serialIds = array_filter((array) $request->input('serial_ids', []));

        $serials = $product->productSerials()
            ->whereNotNull('barcode_url')
            ->when($serialIds, fn ($query) => $query->whereIn('id', $serialIds))
            ->get();

        abort_if($serials->isEmpty(), 404, 'No printable barcodes were found for this product.');

        return view('warehouse.product-list.barcode-print', compact('product', 'serials'));
    }

    /**
     * Edit product
     *
     * @param  int  $id
     * @return void
     */
    public function edit($id)
    {
        $product = Product::findOrFail($id);

        $vendors = Vendor::selectRaw(
            "id, CONCAT(vendor_code, ' - ', first_name, ' ', last_name) AS name"
        )->where('status', 'active')->pluck('name', 'id');
        $vendorPurchaseOrders = VendorPurchaseOrder::where('vendor_id', $product->vendor_id)
            ->orderBy('invoice_number')
            ->pluck('invoice_number', 'id');
        $brands = Brand::where('status', 'active')->pluck('name', 'id');
        $parentCategories = ParentCategory::where('status', 'active')->pluck('name', 'id');
        $subCategories = SubCategory::where('status', 'active')->where('parent_category_id', $product->parent_category_id)->pluck('name', 'id');
        $warehouses = Warehouse::where('status', 'active')->pluck('name', 'id');

        $variationAttributes = ProductVariantAttribute::where('status', 'active')->with('values')->get();
        $selectedVariations = $product->variation_options;

        return view('warehouse.product-list.edit', compact(
            'product',
            'vendors',
            'vendorPurchaseOrders',
            'brands',
            'parentCategories',
            'subCategories',
            'warehouses',
            'variationAttributes',
            'selectedVariations'
        ));
    }

    /**
     * Update product
     *
     * @param  int  $id
     * @return void
     */
    public function update(UpdateProductRequest $request, $id)
    {
        DB::beginTransaction();

        try {
            $product = Product::whereKey($id)->lockForUpdate()->firstOrFail();
            $data = $request->validated();
            if ($data['product_type'] !== $product->product_type && ((int) $product->stock_quantity !== 0 || $product->productSerials()->exists() || self::hasHistory($product->id))) {
                DB::rollBack();

                return back()->withErrors(['product_type' => 'The product type cannot be changed: this product already has stock or stock history.'])->withInput();
            }

            // Handle variations
            $data['variation_options'] = $data['variations'] ?? null;
            unset($data['variations']);

            // Main image
            if ($request->hasFile('main_product_image')) {
                $data['main_product_image'] = FileUpload::updateFileUpload($request->file('main_product_image'), $product->main_product_image, 'products/images');
            }

            // Additional images
            if ($request->hasFile('additional_product_images')) {
                $additional = [];
                foreach ($request->file('additional_product_images') as $file) {
                    $additional[] = FileUpload::updateFileUpload($file, '', 'products/additional-images');
                }
                $data['additional_product_images'] = $additional;
            }

            // Datasheet manual
            if ($request->hasFile('datasheet_manual')) {
                $data['datasheet_manual'] = FileUpload::updateFileUpload($request->file('datasheet_manual'), $product->datasheet_manual, 'products/datasheets');
            }

            $data['manufacturer_serial_required'] ??= false;
            $product->fill($data);
            $product->applyWarrantyDuration();
            $product->save();

            DB::commit();

            return redirect()->route('products.index')->with('success', 'Product updated successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Error updating product: ' . $e->getMessage())->withInput();
        }
    }

    /** Delete a product that was never used. Products with stock or history are made inactive instead. */
    public function destroy($id)
    {
        $product = Product::findOrFail($id);
        if ((int) $product->stock_quantity !== 0 || $product->productSerials()->exists() || $product->ecommerceProduct()->exists() || self::hasHistory($product->id)) {
            return back()->with('error', 'This product has stock, stock history or an online listing, so it cannot be deleted. Set its status to Inactive instead.');
        }
        $files = array_filter([$product->main_product_image, $product->datasheet_manual, ...(is_array($product->additional_product_images) ? $product->additional_product_images : [])]);
        try {
            $product->delete();
        } catch (\Illuminate\Database\QueryException) {
            return back()->with('error', 'This product is used in other records, so it cannot be deleted. Set its status to Inactive instead.');
        }
        foreach ($files as $file) {
            if (is_file(public_path($file))) {
                unlink(public_path($file));
            }
        }

        return redirect()->route('products.index')->with('success', 'Product deleted successfully.');
    }

    /** Has the product ever been bought, moved, issued, damaged or sold? */
    private static function hasHistory(int $productId): bool
    {
        foreach (['stock_movements', 'purchase_order_items', 'vendor_bill_items', 'stock_receipt_items', 'stock_transfer_items', 'stock_adjustments', 'engineer_stocks', 'damaged_stocks', 'scrap_items', 'order_items', 'warranties'] as $table) {
            if (DB::table($table)->where('product_id', $productId)->exists()) {
                return true;
            }
        }

        return DB::table('service_request_product_request_parts')->where('part_id', $productId)->exists();
    }

    private static function newSku(): string
    {
        $n = (int) Product::max('id') + 1;
        while (Product::where('sku', $sku = 'SKU-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }

        return $sku;
    }

    /** Add the manufacturer serial number of a unit. Once saved it stays: both numbers belong together for good. */
    public function saveSerial(Request $request): JsonResponse
    {
        $d = $request->validate(['serial_id' => 'required|exists:product_serials,id', 'manual_serial' => 'nullable|string|max:255']);
        $serial = ProductSerial::findOrFail($d['serial_id']);
        $code = trim((string) ($d['manual_serial'] ?? '')) ?: null;
        if ($code && ProductSerial::code($code)->whereKeyNot($serial->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Serial number already exists. Please use a unique serial number.'], 422);
        }
        if ($serial->manual_serial && $code !== $serial->manual_serial) {
            return response()->json(['success' => false, 'message' => 'The manufacturer serial number of a unit cannot be changed.'], 422);
        }
        $serial->update(['manual_serial' => $code]);

        return response()->json(['success' => true, 'message' => 'Serial number saved successfully', 'data' => ['final_serial' => $serial->final_serial, 'is_manual' => $serial->is_manual]]);
    }

    /**
     * Get serial data for editing
     */
    public function getSerialData($id)
    {
        try {
            $productSerial = ProductSerial::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $productSerial,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching serial data: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load serial data',
            ], 500);
        }
    }

    /**
     * Update product serial number
     */
    public function updateSerial(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'serial_id' => 'required|exists:product_serials,id',
            'manual_serial' => 'nullable|string|max:255',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'tax' => 'nullable|numeric|min:0',
            'final_price' => 'required|numeric|min:0',
            'main_product_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:5120',
            'additional_product_images.*' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:5120',
            'variations' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();
        try {
            $productSerial = ProductSerial::findOrFail($request->serial_id);

            if ($request->filled('manual_serial') && ProductSerial::code(trim($request->manual_serial))->whereKeyNot($productSerial->id)->exists()) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => ['manual_serial' => ['This serial number already exists.']]], 422);
            }

            // The status is not edited here: it follows the stock steps (issue, transfer, damage, sale).
            if ($productSerial->manual_serial && $request->filled('manual_serial') && trim($request->manual_serial) !== $productSerial->manual_serial) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => 'The manufacturer serial number of a unit cannot be changed.'], 422);
            }
            $productSerial->manual_serial = $productSerial->manual_serial ?: (trim((string) $request->manual_serial) ?: null);
            $productSerial->cost_price = $request->cost_price;
            $productSerial->selling_price = $request->selling_price;
            $productSerial->discount_price = $request->discount_price;
            $productSerial->tax = $request->tax;
            $productSerial->final_price = $request->final_price;

            // Handle variations (JSON)
            if ($request->variations) {
                $variations = json_decode($request->variations, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $productSerial->variations = $variations;
                } else {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid JSON format for variations',
                    ], 422);
                }
            } else {
                $productSerial->variations = null;
            }

            // Handle main product image upload
            if ($request->hasFile('main_product_image')) {
                $mainImage = $request->file('main_product_image');
                $mainImageName = time() . '_main_' . $mainImage->getClientOriginalName();
                $mainImage->move(public_path('uploads/product_serials'), $mainImageName);
                $productSerial->main_product_image = 'uploads/product_serials/' . $mainImageName;
            }

            // Handle additional product images upload
            if ($request->hasFile('additional_product_images')) {
                $additionalImages = [];
                foreach ($request->file('additional_product_images') as $image) {
                    $imageName = time() . '_' . uniqid() . '_' . $image->getClientOriginalName();
                    $image->move(public_path('uploads/product_serials'), $imageName);
                    $additionalImages[] = 'uploads/product_serials/' . $imageName;
                }
                $productSerial->additional_product_images = $additionalImages;
            }

            $productSerial->save();

            // Log activity
            activity()
                ->performedOn($productSerial)
                ->causedBy(Auth::user())
                ->log('Updated product serial number');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Serial number updated successfully',
                'data' => $productSerial,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating serial: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating the serial number: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Check if SKU is unique for warehouse products via AJAX
     */
    public function checkSkuUnique(Request $request): JsonResponse
    {
        $sku = $request->input('sku');
        $productId = $request->input('product_id'); // For updates, exclude current product

        if (empty($sku)) {
            return response()->json([
                'valid' => false,
                'message' => 'SKU is required',
            ]);
        }

        $query = Product::where('sku', $sku);

        // If updating, exclude current product
        if ($productId) {
            $query->where('id', '!=', $productId);
        }

        $exists = $query->exists();

        return response()->json([
            'valid' => ! $exists,
            'message' => $exists ? 'Product with this SKU already exists' : 'SKU is available',
        ]);
    }

    /**
     * Get subcategories based on parent category via AJAX
     */
    public function getSubcategoriesByParent(Request $request): JsonResponse
    {
        // From AJAX: data: { parent_id: parentId }
        $parentId = $request->input('parent_id');

        if (empty($parentId)) {
            return response()->json([]);
        }

        $subcategories = SubCategory::where('parent_category_id', $parentId)
            ->orderBy('name')
            ->pluck('name', 'id');

        return response()->json($subcategories);
    }

    public function getVendorPurchaseOrdersByVendor(Request $request): JsonResponse
    {
        $vendorId = $request->input('vendor_id');
        if (empty($vendorId)) {
            return response()->json([]);
        }

        $vendorPurchaseOrders = VendorPurchaseOrder::where('vendor_id', $vendorId)
            ->orderBy('invoice_number')
            ->pluck('invoice_number', 'id');

        return response()->json($vendorPurchaseOrders);
    }

    public function getSubCategories(Request $request): JsonResponse
    {
        $parentId = $request->input('parent_id');
        if (empty($parentId)) {
            return response()->json([]);
        }

        $subcategories = SubCategory::where('parent_category_id', $parentId)
            ->where('status', 'active')
            ->orderBy('name')
            ->pluck('name', 'id');

        return response()->json($subcategories);
    }

    /** E-commerce "Scrap Items" link: scrap stock is managed in the warehouse list. */
    public function ec_scrapItems()
    {
        return redirect()->route('scrap-items.index');
    }
}
