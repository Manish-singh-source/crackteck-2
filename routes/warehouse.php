<?php

use App\Http\Controllers\LowStockController;
use App\Http\Controllers\OpeningStockImportController;
use App\Http\Controllers\ProductListController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\StockReportController;
use App\Http\Controllers\TrackProductController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VendorPurchaseBillController;
use App\Http\Controllers\Warehouse\ScrapItemController;
use App\Http\Controllers\Warehouse\WarrantyController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseDashboardController;
use App\Http\Controllers\WarehouseRackController;
use Illuminate\Support\Facades\Route;

// *******************************************************************************************************************************************************
// *******************************************************************************************************************************************************
// **************************************************************      Warehouse       *******************************************************************
// *******************************************************************************************************************************************************
// *******************************************************************************************************************************************************

Route::prefix('demo/warehouse')->group(function () {
    Route::get('/index', [\App\Http\Controllers\Warehouse\DashboardController::class, 'index'])->name('warehouse/index');
    Route::controller(WarehouseDashboardController::class)->group(function () {
        Route::get('/analytics', 'index')->name('warehouse.analytics');
        Route::get('/dashboard-data', 'data')->name('warehouse.dashboard.data');
    });

    // ------------------------------------------------------------ Warehouse Page ------------------------------------------------------------

    Route::controller(WarehouseController::class)->group(function () {
        // Warehouses List Page
        Route::get('/warehouses-list', 'index')->name('warehouses-list.index');
        // Create Warehouse Page
        Route::get('/create-warehouse', 'create')->name('warehouse-list.create');
        // Store Warehouse Page
        Route::post('/store-warehouse', 'store')->name('warehouse.store');
        // View Warehouse Page
        Route::get('/view-warehouse-list/{id}', 'view')->name('warehouses-list.view');
        // Edit Warehouse Page
        Route::get('/edit-warehouse/{id}', 'edit')->name('warehouses-list.edit');
        // Update Warehouse Page
        Route::put('/update-warehouse/{id}', 'update')->name('warehouse.update');
        // Update Status Of Warehouse from view page
        Route::put('/update-status/{id}', 'updateStatus')->name('warehouse.updateStatus');
        // Delete Warehouse Page
        Route::delete('/delete-warehouse/{id}', 'delete')->name('warehouse.delete');
    });

    // ------------------------------------------------------------ Vendor Purchase Page -------------------------------------------------------------

    Route::controller(VendorController::class)->group(function () {
        // Vendor Index Page
        Route::get('/vendor', 'index')->name('vendor_list.index');
        // Create Vendor Page
        Route::get('/create-vendor', 'create')->name('vendor_list.create');
        // Store Vendor
        Route::post('/create-vendor', 'store')->name('vendor_list.store');
        // View Vendor Page
        Route::get('/view-vendor/{id}', 'view')->name('vendor_list.view');
        // Edit Vendor Page
        Route::get('/edit-vendor/{id}', 'edit')->name('vendor_list.edit');
        // Update Vendor
        Route::put('/edit-vendor/{id}', 'update')->name('vendor_list.update');
        // Activate / Deactivate Vendor
        Route::put('/vendor-status/{id}', 'updateStatus')->name('vendor_list.update-status');
        // Delete Vendor
        Route::delete('/vendor/{id}', 'destroy')->name('vendor_list.destroy');
    });

    // ------------------------------------------------------------ Vendor Purchase Page -------------------------------------------------------------

    Route::controller(VendorPurchaseBillController::class)->group(function () {
        // Vendor Purchase Bills Index Page
        Route::get('/vendor-purchase-bills', 'index')->name('vendor.index');
        // Create Vendor Purchase Bill Page
        Route::get('/create-vendor-purchase-bill', 'create')->name('vendor.create');
        // View Vendor Purchase Bill Page
        Route::get('/view-vendor-purchase-bill/{id}', 'view')->name('vendor.view');
        // Edit Vendor Purchase Bill Page
        Route::get('/edit-vendor-purchase-bill/{id}', 'edit')->name('vendor.edit');
        // Update Vendor Purchase Bill
        Route::put('/edit-vendor-purchase-bill/{id}', 'update')->name('vendor.update');
        // Delete Vendor Purchase Bill
        Route::delete('/vendor-purchase-bill/{id}', 'destroy')->name('vendor.destroy');
    });

    // ------------------------------------------------------------ Products List -------------------------------------------------------------

    Route::controller(ProductListController::class)->group(function () {
        // Products List Page
        Route::get('/product-list', 'index')->name('products.index');
        // Create Product Page
        Route::get('/create-product', 'create')->name('product-list.create');
        // Store Product
        Route::post('/create-product', 'store')->name('product-list.store');
        // View Product Page
        Route::get('/view-product-list/{id}', 'view')->name('product-list.view');
        // Edit Products Page
        Route::get('/edit-product-list/{id}', 'edit')->name('product-list.edit');
        // Update Product
        Route::put('/edit-product-list/{id}', 'update')->name('product-list.update');
        // Delete Product
        Route::delete('/product-list/{id}', 'destroy')->name('product-list.destroy');

        // Need to check
        // Save Serial Number
        Route::post('/save-serial', 'saveSerial')->name('product-list.save-serial');
        // Get Serial Data
        Route::get('/get-serial-data/{id}', 'getSerialData')->name('product-list.get-serial-data');
        // Update Serial Number
        Route::post('/update-serial', 'updateSerial')->name('product-list.update-serial');
        // AJAX SKU Validation
        Route::get('/check-sku-unique', 'checkSkuUnique')->name('product-list.check-sku');

        Route::get('/get-vendor-purchase-orders-by-vendor', 'getVendorPurchaseOrdersByVendor')->name('product-list.get-vendor-purchase-orders-by-vendor');
        Route::get('/get-sub-categories', 'getSubCategories')->name('product-list.get-sub-categories');
        // Print selected/all generated barcode labels for a product.
        Route::get('/product-list/{id}/print-barcodes', 'printBarcodes')->name('product-list.print-barcodes');
    });

    Route::controller(OpeningStockImportController::class)->group(function () {
        Route::get('/opening-stock/import', 'create')->name('opening-stock.create');
        Route::get('/opening-stock/template', 'downloadTemplate')->name('opening-stock.template');
        Route::post('/opening-stock/import', 'store')->name('opening-stock.store');
        Route::delete('/opening-stock/import', 'destroy')->name('opening-stock.destroy');
    });

    Route::get('/warehouse-dependent', [WarehouseRackController::class, 'getDependentData']);
    Route::get('/category-dependent', [ProductListController::class, 'getSubcategoriesByParent']);

    // ------------------------------------------------------------ Scrap Items List -------------------------------------------------------------
    Route::controller(ScrapItemController::class)->group(function () {
        // Scrap Items List Page
        Route::get('/scrap-items', 'index')->name('scrap-items.index');
        // Add to Scrap
        Route::post('/add-to-scrap', 'addToScrap')->name('scrap-items.add-to-scrap');
        // Add Scrap Product: goes to approval, scrap is final
        Route::get('/scrap-items/create', 'create')->name('scrap-items.create');
        Route::post('/scrap-items', 'store')->name('scrap-items.store');
    });

    // ------------------------------------------------------------ Warranty Master -------------------------------------------------------------
    Route::controller(WarrantyController::class)->prefix('/warranty-master')->group(function () {
        Route::get('/', 'index')->name('warranty-master.index');
        // Row 127: all claims with turnaround / overdue tracking
        Route::get('/claims', 'claims')->name('warranty-master.claims');
        Route::get('/{id}', 'show')->whereNumber('id')->name('warranty-master.show');
        // Printable barcode label of the unit's current serial
        Route::get('/{id}/barcode', 'barcodeLabel')->whereNumber('id')->name('warranty-master.barcode');
        Route::post('/{id}/serial', 'updateSerial')->whereNumber('id')->name('warranty-master.serial');
        // Customer sends the unit to the service center
        Route::post('/{id}/claims', 'storeClaim')->whereNumber('id')->name('warranty-master.claims.store');
        // Unit sent to a service center for repair (starts the repair / changes the center)
        Route::post('/claims/{claimId}/service-center', 'updateServiceCenter')->whereNumber('claimId')->name('warranty-master.claims.service-center');
        Route::post('/claims/{claimId}/status', 'updateClaimStatus')->whereNumber('claimId')->name('warranty-master.claims.status');
        // Repair done: new serial number, warranty keeps its end date
        // Cannot be repaired: damaged unit goes to Scrap Items, customer gets a replacement
        Route::post('/claims/{claimId}/scrap-replace', 'scrapAndReplace')->whereNumber('claimId')->name('warranty-master.claims.scrap-replace');
        Route::post('/claims/{claimId}/repair', 'completeRepair')->whereNumber('claimId')->name('warranty-master.claims.repair');
    });

    // ------------------------------------------------------------ Track Product List -------------------------------------------------------------

    Route::controller(TrackProductController::class)->group(function () {
        // Track Product List Page
        Route::get('/track-product-list', 'index')->name('track-product.index');
        Route::get('/track-product/{serial}', 'show')->whereNumber('serial')->name('track-product.show');
        // Track Product Search
        Route::post('/track-product-search', 'search')->name('track-product.search');
    });

    // ------------------------------------------------------------ Spare Parts List -------------------------------------------------------------

    Route::controller(\App\Http\Controllers\Warehouse\PartRequestController::class)->prefix('/spare-parts')->name('spare-parts.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('view');
        Route::post('/{id}/decide', 'decide')->whereNumber('id')->name('decide');
        Route::post('/{id}/prepare', 'prepare')->whereNumber('id')->name('prepare');
    });
    Route::controller(SparePartController::class)->group(function () {
        // Assign Delivery Man/Engineer
        Route::put('/assign-person/{id}', 'assignPerson')->name('spare-parts.assign-person');
        // Admin Approval/Rejection
        // Route::put('/spare-parts/{id}/admin-approval', 'adminApproval')->name('spare-parts.admin-approval');
        // Warehouse Approval/Rejection
        // Route::put('/spare-parts/{id}/warehouse-approval', 'warehouseApproval')->name('spare-parts.warehouse-approval');
        // Picked by Engineer
        // Route::put('/spare-parts/{id}/picked', 'picked')->name('spare-parts.picked');
    });

    // ------------------------------------------------------------ Stock Requests Page -------------------------------------------------------------

    Route::controller(StockReportController::class)->group(function () {
        // Stock Reports
        Route::get('/stock-reports', 'index')->name('stock-reports.index');
    });

    // ------------------------------------------------------------ Low Stock Page -------------------------------------------------------------

    Route::controller(LowStockController::class)->group(function () {
        // Low Stock Page
        Route::get('/low-stock-alert', 'warehouseIndex')->name('warehouse.low-stock.index');
        // export low stock products
        Route::get('/export-low-stock', 'exportLowStock')->name('low-stock.export');
    });

    // ------------------------------------------------------------ Not Needed/Future Functionality Warehouse Rack Page -------------------------------------------------------------

    Route::controller(WarehouseRackController::class)->group(function () {
        // Warehouse Rack Page
        Route::get('/rack', 'index')->name('rack.index');
        // Create Warehouse Rack Page
        Route::get('/create-rack', 'create')->name('rack.create');
        // Store Warehouse Rack Page
        Route::post('/store-rack', 'store')->name('rack.store');
        // Edit Warehouse Rack Page
        Route::get('/edit-rack/{id}', 'edit')->name('rack.edit');
        // Update Warehouse Rack Page
        Route::put('/update-rack/{id}', 'update')->name('rack.update');
        // Delete Warehouse Rack Page
        Route::delete('/delete-rack/{id}', 'delete')->name('rack.delete');
    });
// ------------------------------------------------------------ Round 5: branches, branch stock, transfers, barcodes, purchase -----------
    Route::controller(\App\Http\Controllers\Warehouse\BranchStockController::class)->group(function () {
        Route::get('/branches', 'branches')->name('branches.index');
        Route::post('/branches', 'storeBranch')->name('branches.store');
        Route::put('/branches/{branch}', 'updateBranch')->name('branches.update');
        Route::post('/branches/assign-warehouse', 'assignWarehouse')->name('branches.assign-warehouse');
        Route::get('/branch-stock', 'stock')->name('branch-stock.index');
        Route::get('/branch-report', 'report')->name('branch-report.index');
    });
    Route::controller(\App\Http\Controllers\Warehouse\StockTransferController::class)->prefix('/stock-transfers')->group(function () {
        Route::get('/', 'index')->name('stock-transfers.index');
        Route::get('/create', 'create')->name('stock-transfers.create');
        Route::post('/', 'store')->name('stock-transfers.store');
        Route::get('/{transfer}', 'show')->whereNumber('transfer')->name('stock-transfers.show');
        Route::get('/{transfer}/print', 'print')->whereNumber('transfer')->name('stock-transfers.print');
        Route::post('/{transfer}/approve', 'approve')->whereNumber('transfer')->name('stock-transfers.approve');
        Route::post('/{transfer}/dispatch', 'send')->whereNumber('transfer')->name('stock-transfers.dispatch');
        Route::post('/{transfer}/receive', 'receive')->whereNumber('transfer')->name('stock-transfers.receive');
        Route::post('/{transfer}/cancel', 'cancel')->whereNumber('transfer')->name('stock-transfers.cancel');
    });
    Route::controller(\App\Http\Controllers\Warehouse\BarcodeController::class)->prefix('/barcode')->group(function () {
        Route::get('/scan', 'scan')->name('barcode.scan');
        Route::get('/lookup', 'lookup')->name('barcode.lookup');
        Route::get('/report', 'report')->name('barcode.report');
        Route::post('/generate', 'generateMissing')->name('barcode.generate');
        Route::get('/labels', 'labels')->name('barcode.labels');
    });
    Route::controller(\App\Http\Controllers\Warehouse\PurchaseRequestController::class)->prefix('/purchase-requests')->group(function () {
        Route::get('/', 'index')->name('purchase-requests.index');
        Route::post('/', 'store')->name('purchase-requests.store');
        Route::put('/{purchaseRequest}', 'update')->whereNumber('purchaseRequest')->name('purchase-requests.update');
    });
    // ------------------------------------------------------------ Warehouse module: purchases, GRN, stock, engineer stock, serials, damage, reports
    Route::controller(\App\Http\Controllers\Warehouse\PurchaseController::class)->prefix('/purchases')->name('purchases.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::prefix('/orders')->name('orders.')->group(function () {
            Route::get('/create', 'createOrder')->name('create');
            Route::post('/', 'storeOrder')->name('store');
            Route::get('/{order}', 'showOrder')->whereNumber('order')->name('show');
            Route::get('/{order}/edit', 'editOrder')->whereNumber('order')->name('edit');
            Route::put('/{order}', 'updateOrder')->whereNumber('order')->name('update');
            Route::post('/{order}/submit', 'submitOrder')->whereNumber('order')->name('submit');
            Route::post('/{order}/cancel', 'cancelOrder')->whereNumber('order')->name('cancel');
            Route::get('/{order}/print', 'printOrder')->whereNumber('order')->name('print');
        });
        Route::prefix('/direct')->name('direct.')->group(function () {
            Route::get('/create', 'createDirect')->name('create');
            Route::post('/', 'storeDirect')->name('store');
            Route::get('/{bill}', 'showDirect')->whereNumber('bill')->name('show');
            Route::get('/{bill}/edit', 'editDirect')->whereNumber('bill')->name('edit');
            Route::put('/{bill}', 'updateDirect')->whereNumber('bill')->name('update');
            Route::get('/{bill}/print', 'printDirect')->whereNumber('bill')->name('print');
        });
    });
    Route::controller(\App\Http\Controllers\Warehouse\GrnController::class)->prefix('/grn')->name('grn.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{receipt}', 'show')->whereNumber('receipt')->name('show');
        Route::get('/{receipt}/edit', 'edit')->whereNumber('receipt')->name('edit');
        Route::put('/{receipt}', 'update')->whereNumber('receipt')->name('update');
        Route::post('/{receipt}/delete', 'destroy')->whereNumber('receipt')->name('destroy');
        Route::get('/{receipt}/print', 'print')->whereNumber('receipt')->name('print');
    });
    Route::controller(\App\Http\Controllers\Warehouse\StockController::class)->group(function () {
        Route::get('/stock', 'index')->name('stock.index');
        Route::get('/stock/history', 'history')->name('stock.history');
        Route::get('/stock/{product}', 'show')->whereNumber('product')->name('stock.show');
        Route::post('/stock/{product}/place', 'place')->whereNumber('product')->name('stock.place');
        Route::post('/stock/{product}/minimum', 'minimum')->whereNumber('product')->name('stock.minimum');
        Route::get('/stock-adjustments', 'adjustments')->name('stock-adjustments.index');
        Route::get('/stock-adjustments/create', 'createAdjustment')->name('stock-adjustments.create');
        Route::post('/stock-adjustments', 'storeAdjustment')->name('stock-adjustments.store');
        Route::get('/stock-adjustments/{adjustment}', 'showAdjustment')->whereNumber('adjustment')->name('stock-adjustments.show');
        Route::post('/stock-adjustments/{adjustment}/decide', 'decideAdjustment')->whereNumber('adjustment')->name('stock-adjustments.decide');
    });
    Route::controller(\App\Http\Controllers\Warehouse\StockCountController::class)->prefix('/stock-counts')->name('stock-counts.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{count}', 'show')->whereNumber('count')->name('show');
        Route::get('/{count}/enter', 'edit')->whereNumber('count')->name('edit');
        Route::put('/{count}', 'update')->whereNumber('count')->name('update');
        Route::post('/{count}/products', 'addProduct')->whereNumber('count')->name('add-product');
        Route::post('/{count}/submit', 'submit')->whereNumber('count')->name('submit');
        Route::post('/{count}/decide', 'decide')->whereNumber('count')->name('decide');
        Route::post('/{count}/cancel', 'cancel')->whereNumber('count')->name('cancel');
    });
    Route::controller(\App\Http\Controllers\Warehouse\EngineerStockController::class)->prefix('/engineer-stock')->name('engineer-stock.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/requests', 'requestList')->name('requests');
        Route::get('/handovers', 'handoverList')->name('handovers');
        Route::get('/handovers/{handover}', 'handover')->whereNumber('handover')->name('handover');
        Route::post('/handovers/{handover}', 'handoverStep')->whereNumber('handover')->name('handover-step');
        Route::post('/requests/{part}/decline', 'decline')->whereNumber('part')->name('decline');
        Route::get('/returns', 'returns')->name('returns');
        Route::get('/returns/{log}', 'verifyForm')->whereNumber('log')->name('verify-form');
        Route::post('/returns/{log}', 'verify')->whereNumber('log')->name('verify');
        Route::get('/issue', 'create')->name('create');
        Route::post('/issue', 'store')->name('store');
        Route::get('/{stock}', 'show')->whereNumber('stock')->name('show');
        Route::post('/{stock}/consume', 'consume')->whereNumber('stock')->name('consume');
        Route::post('/{stock}/return', 'returnStock')->whereNumber('stock')->name('return');
    });
    Route::controller(\App\Http\Controllers\Warehouse\SerialController::class)->prefix('/serials')->name('serials.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/check', 'check')->name('check');
        Route::get('/units', 'units')->name('units');
        Route::get('/{serial}', 'show')->whereNumber('serial')->name('show');
        Route::post('/{serial}', 'update')->whereNumber('serial')->name('update');
        Route::post('/{serial}/remove', 'remove')->whereNumber('serial')->name('remove');
    });
    Route::controller(\App\Http\Controllers\Warehouse\DamagedStockController::class)->prefix('/damaged-stock')->name('damaged-stock.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{damaged}', 'show')->whereNumber('damaged')->name('show');
        Route::post('/{damaged}/move', 'move')->whereNumber('damaged')->name('move');
    });
    Route::controller(\App\Http\Controllers\Warehouse\DeliveryController::class)->prefix('/deliveries')->name('stock-deliveries.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{delivery}', 'show')->whereNumber('delivery')->name('show');
        Route::post('/{delivery}/scan', 'scan')->whereNumber('delivery')->name('scan');
        Route::post('/{delivery}/dispatch', 'dispatch')->whereNumber('delivery')->name('dispatch');
        Route::post('/{delivery}/otp', 'otp')->whereNumber('delivery')->name('otp');
        Route::post('/{delivery}/complete', 'complete')->whereNumber('delivery')->name('complete');
        Route::post('/{delivery}/complete-office', 'completeOffice')->whereNumber('delivery')->name('complete-office');
        Route::post('/{delivery}/cancel', 'cancel')->whereNumber('delivery')->name('cancel');
    });
    Route::controller(\App\Http\Controllers\Warehouse\InstallationController::class)->prefix('/installations')->name('installations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{installation}', 'show')->whereNumber('installation')->name('show');
        Route::post('/{installation}', 'complete')->whereNumber('installation')->name('complete');
    });
    Route::controller(\App\Http\Controllers\Warehouse\StockReturnController::class)->prefix('/returns')->name('stock-returns.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{return}', 'show')->whereNumber('return')->name('show');
        Route::post('/{return}/inspect', 'inspect')->whereNumber('return')->name('inspect');
    });
    Route::get('/reports', [\App\Http\Controllers\Warehouse\ReportController::class, 'index'])->name('warehouse-reports.index');
});
