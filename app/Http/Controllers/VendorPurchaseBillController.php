<?php

namespace App\Http\Controllers;

use App\Helpers\FileUpload;
use App\Http\Requests\StoreVendorPurchaseOrderRequest;
use App\Http\Requests\UpdateVendorPurchaseOrderRequest;
use App\Models\Vendor;
use App\Models\VendorPurchaseOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Request;

class VendorPurchaseBillController extends Controller
{
    /**
     * Display a listing of the vendor purchase bills.
     */
    public function index(Request $request)
    {
        $vendorPurchaseBills = VendorPurchaseOrder::with('vendor');

        if (request()->has('po_status') && request('po_status') !== 'all') {
            $vendorPurchaseBills->where('po_status', request('po_status'));
        }

        $vendorPurchaseBills = $vendorPurchaseBills->get();

        return view('/warehouse/vendor-purchase-bills/index', compact('vendorPurchaseBills'));
    }

    /**
     * Show the form for creating a new vendor purchase bill.
     */
    public function create()
    {
        $vendors = Vendor::where('status', 'active')->get();

        return view('/warehouse/vendor-purchase-bills/create', compact('vendors'));
    }

    public function store(StoreVendorPurchaseOrderRequest $request)
    {
        try {
            DB::beginTransaction();

            $data = $request->validated();

            // Handle invoice upload
            if ($request->hasFile('invoice_pdf')) {
                $data['invoice_pdf'] = FileUpload::fileUpload($request->file('invoice_pdf'), 'uploads/vendor-purchase-bills/');
            }

            // Calculate pending amount
            $data['po_amount_pending'] = $data['po_amount'] - $data['po_amount_paid'];
            $data['vendor_gstin'] = isset($data['vendor_gstin']) ? strtoupper($data['vendor_gstin']) : null;

            VendorPurchaseOrder::create($data);

            DB::commit();

            return redirect()
                ->route('vendor.index')
                ->with('success', 'Vendor Invoice created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->with('error', 'Failed to create vendor invoice.')
                ->withInput();
        }
    }

    /**
     * Display the specified vendor purchase bill.
     */
    public function view($id)
    {
        $vendorPurchaseBill = VendorPurchaseOrder::findOrFail($id);
        $receipts = \App\Models\StockReceipt::with(['items.product', 'items.rack', 'receiver'])->where('vendor_purchase_order_id', $id)->latest()->get();
        $receiveProducts = \App\Models\Product::orderBy('product_name')->get(['id', 'product_name', 'sku', 'cost_price', 'stock_quantity']);
        $racks = \App\Models\WarehouseRack::orderBy('rack_name')->get();

        return view('/warehouse/vendor-purchase-bills/view', compact('vendorPurchaseBill', 'receipts', 'receiveProducts', 'racks'));
    }

    /**
     * Show the form for editing the specified vendor purchase bill.
     */
    public function edit($id)
    {
        $vendorPurchaseBill = VendorPurchaseOrder::find($id);
        $vendors = Vendor::where('status', 'active')->get();

        if (! $vendorPurchaseBill) {
            return redirect()->route('vendor.index')->with('error', 'Record not found.');
        }

        return view('/warehouse/vendor-purchase-bills/edit', compact('vendorPurchaseBill', 'vendors'));
    }

    /**
     * Update the specified vendor purchase bill in storage.
     */
    public function update(UpdateVendorPurchaseOrderRequest $request, $id)
    {
        try {
            DB::beginTransaction();

            $purchaseOrder = VendorPurchaseOrder::findOrFail($id);
            $data = $request->validated();

            // Replace invoice file if uploaded
            if ($request->hasFile('invoice_pdf')) {
                if ($purchaseOrder->invoice_pdf) {
                    $data['invoice_pdf'] = FileUpload::updateFileUpload(
                        $request->file('invoice_pdf'),
                        $purchaseOrder->invoice_pdf,
                        'uploads/vendor-purchase-bills/'
                    );
                } else {
                    $data['invoice_pdf'] = FileUpload::fileUpload($request->file('invoice_pdf'), 'uploads/vendor-purchase-bills/');
                }
            }

            // Recalculate pending amount
            $data['po_amount_pending'] = $data['po_amount'] - $data['po_amount_paid'];
            $data['vendor_gstin'] = isset($data['vendor_gstin']) ? strtoupper($data['vendor_gstin']) : null;

            $purchaseOrder->update($data);

            DB::commit();

            return redirect()
                ->route('vendor.index')
                ->with('success', 'Vendor Invoice updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->with('error', 'Failed to update vendor invoice.')
                ->withInput();
        }
    }

    /**
     * Remove the specified vendor purchase bill from storage.
     */
    public function destroy($id)
    {
        $vendorPurchaseBill = VendorPurchaseOrder::withCount('products')->find($id);
        if (! $vendorPurchaseBill) {
            return redirect()->route('vendor.index')->with('error', 'Record not found.');
        }
        // Delete attachment file if exists
        if ($vendorPurchaseBill->invoice_pdf && file_exists(public_path($vendorPurchaseBill->invoice_pdf))) {
            unlink(public_path($vendorPurchaseBill->invoice_pdf));
        }

        if ($vendorPurchaseBill->products_count > 0) {
            return redirect()->route('vendor.index')->with('error', 'Cannot delete vendor purchase bill with products.');
        }

        $vendorPurchaseBill->delete();

        if (! $vendorPurchaseBill) {
            return redirect()->route('vendor.index')->with('error', 'Failed to delete vendor purchase bill. Please try again.');
        }

        return redirect()->route('vendor.index')->with('success', 'Vendor Invoice deleted successfully.');
    }
}
