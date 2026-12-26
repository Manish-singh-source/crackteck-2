<?php

namespace App\Http\Controllers;

use App\Helpers\FileUpload;
use App\Http\Requests\UpdateVendorPurchaseOrderRequest;
use App\Models\Vendor;
use App\Models\VendorPurchaseOrder;
use Illuminate\Support\Facades\DB;

class VendorPurchaseBillController extends Controller
{
    /** Bills are now listed under Purchases, direct purchases. */
    public function index()
    {
        return redirect()->route('purchases.index', ['tab' => 'direct']);
    }

    public function create()
    {
        return redirect()->route('purchases.direct.create');
    }

    public function view($id)
    {
        return redirect()->route('purchases.direct.show', $id);
    }

    /**
     * Show the form for editing the specified vendor purchase bill.
     */
    public function edit($id)
    {
        $vendorPurchaseBill = VendorPurchaseOrder::find($id);
        $vendors = Vendor::where('status', 'active')->get();

        if (! $vendorPurchaseBill) {
            return redirect()->route('purchases.index', ['tab' => 'direct'])->with('error', 'Record not found.');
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
                ->route('purchases.index', ['tab' => 'direct'])
                ->with('success', 'Vendor Invoice updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->with('error', 'Failed to update vendor invoice.')
                ->withInput();
        }
    }

    /** Remove a bill that has no goods, payments or products. */
    public function destroy($id)
    {
        $bill = VendorPurchaseOrder::withCount(['products', 'receipts'])->find($id);
        $back = redirect()->route('purchases.index', ['tab' => 'direct']);
        if (! $bill) {
            return $back->with('error', 'Record not found.');
        }
        if ($bill->products_count > 0 || $bill->receipts_count > 0 || (float) $bill->po_amount_paid > 0 || $bill->po_status === 'approved') {
            return $back->with('error', 'This purchase is approved, paid or has goods against it, so it cannot be deleted.');
        }
        $file = $bill->invoice_pdf;
        $bill->delete();
        if ($file && is_file(public_path($file))) {
            unlink(public_path($file));
        }

        return $back->with('success', 'Purchase deleted.');
    }
}
