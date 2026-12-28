<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVendorRequest;
use App\Http\Requests\UpdateVendorRequest;
use App\Models\Vendor;
use Illuminate\Http\Request;

class VendorController extends Controller
{
    //
    public function index(Request $request)
    {
        $vendors = Vendor::query();

        if (request()->has('status') && request('status') !== 'all') {
            $vendors->where('status', request('status'));
        }

        $vendors = $vendors->get();

        return view('warehouse/vendor/index', compact('vendors'));
    }

    public function create()
    {
        return view('warehouse/vendor/create');
    }

    public function store(StoreVendorRequest $request)
    {
        $data = $request->validated();

        // Next free vendor code: VD-25-0001 (a count alone repeats a code after a vendor is deleted)
        $n = Vendor::count();
        do {
            $data['vendor_code'] = 'VD-'.date('y').'-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        } while (Vendor::where('vendor_code', $data['vendor_code'])->exists());

        $vendor = Vendor::create($data);

        if (! $vendor) {
            return back()->with('error', 'Something went wrong.');
        }

        return redirect()
            ->route('vendor_list.index')
            ->with('success', 'Vendor added successfully.');
    }

    public function updateStatus($id)
    {
        $vendor = Vendor::findOrFail($id);
        $vendor->update(['status' => $vendor->status === 'active' ? 'inactive' : 'active']);

        return back()->with('success', $vendor->status === 'active' ? 'Vendor activated.' : 'Vendor deactivated.');
    }

    public function view($id)
    {
        $vendor = Vendor::findOrFail($id);
        $orders = \App\Models\PurchaseOrder::where('vendor_id', $id)->latest('id')->get();
        // An invoice entered for a purchase order is the same purchase.
        $bills = \App\Models\VendorPurchaseOrder::where('vendor_id', $id)->whereNull('deleted_at')->latest('purchase_date')->get();
        $receipts = \App\Models\StockReceipt::with(['items.product', 'warehouse'])->where('vendor_id', $id)->where('status', 'submitted')->latest('received_at')->limit(50)->get();

        return view('warehouse/vendor/view', compact('vendor', 'orders', 'bills', 'receipts'));
    }

    public function edit($id)
    {
        $vendor = Vendor::find($id);

        return view('warehouse/vendor/edit', compact('vendor'));
    }

    public function update(UpdateVendorRequest $request, $id)
    {
        $vendor = Vendor::findOrFail($id);

        // Get validated data
        $data = $request->validated();

        $vendor->update($data);

        return redirect()
            ->route('vendor_list.index')
            ->with('success', 'Vendor updated successfully.');
    }

    public function destroy($id)
    {
        $vendor = Vendor::withCount('products')->find($id);
        if (! $vendor) {
            return back()->with('error', 'Vendor not found.');
        }
        if ($vendor->products_count > 0) {
            return back()->with('error', 'Cannot delete vendor with associated products.');
        }
        if (\App\Models\PurchaseOrder::where('vendor_id', $id)->exists() || \App\Models\VendorPurchaseOrder::where('vendor_id', $id)->exists() || \App\Models\StockReceipt::where('vendor_id', $id)->exists()) {
            return back()->with('error', 'This vendor has purchases, so it cannot be deleted. Set the vendor to Inactive instead.');
        }
        $vendor->delete();

        return redirect()->route('vendor_list.index')->with('success', 'Vendor deleted successfully.');
    }
}
