<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WarehouseController extends Controller
{
    //
    public function index(Request $request)
    {
        $warehouses = Warehouse::query();

        if (request()->has('status') && request('status') !== 'all') {
            $warehouses->where('status', request('status'));
        }

        $warehouses = $warehouses->with('branch')->withCount(['stocks as stocked_products' => fn ($q) => $q->where('quantity', '>', 0)])->withSum('stocks as stock_units', 'quantity')->get();

        return view('/warehouse/warehouses-list/index', compact('warehouses'));
    }

    public function create()
    {
        return view('/warehouse/warehouses-list/create');
    }

    public function store(StoreWarehouseRequest $request)
    {
        try {
            DB::beginTransaction();
            $data = $request->validated();

            // Next free warehouse code (a count alone repeats a code after a warehouse is deleted)
            $n = Warehouse::count();
            do {
                $data['warehouse_code'] = 'WH-'.date('y').'-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
            } while (Warehouse::where('warehouse_code', $data['warehouse_code'])->exists());

            // Handle file upload
            if ($request->hasFile('licence_doc')) {
                $file = $request->file('licence_doc');
                $filename = time().'_'.$file->getClientOriginalName();
                $path = $file->storeAs(
                    'uploads/warehouses/licence-docs',
                    $filename,
                    'public'
                );
                $data['licence_doc'] = $path;
            }

            Warehouse::create($data);

            DB::commit();

            return redirect()
                ->route('warehouses-list.index')
                ->with('success', 'Warehouse added successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    public function view($id)
    {
        $warehouse = Warehouse::find($id);

        return view('/warehouse/warehouses-list/view', compact('warehouse'));
    }

    public function edit($id)
    {
        $warehouse = Warehouse::find($id);

        return view('/warehouse/warehouses-list/edit', compact('warehouse'));
    }

    public function update(UpdateWarehouseRequest $request, $id)
    {
        try {
            DB::beginTransaction();

            $warehouse = Warehouse::find($id);
            $data = $request->validated();

            // Handle licence document replacement
            if ($request->hasFile('licence_doc')) {

                // delete old file
                if ($warehouse->licence_doc && Storage::disk('public')->exists($warehouse->licence_doc)) {
                    Storage::disk('public')->delete($warehouse->licence_doc);
                }

                $file = $request->file('licence_doc');
                $filename = time().'_'.$file->getClientOriginalName();

                $data['licence_doc'] = $file->storeAs(
                    'uploads/warehouses/licence-docs',
                    $filename,
                    'public'
                );
            }

            $warehouse->update($data);

            DB::commit();

            return redirect()
                ->route('warehouses-list.index')
                ->with('success', 'Warehouse updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate(['default_warehouse' => 'required|in:yes,no', 'status' => 'required|in:active,inactive', 'verification_status' => 'required|in:pending,verified,rejected']);
        $warehouse = Warehouse::findOrFail($id);
        if ($request->status === 'inactive' && $warehouse->status === 'active') {
            if ($request->default_warehouse === 'yes') {
                return back()->with('error', 'The default warehouse cannot be deactivated. Make another warehouse the default first.');
            }
            if ($warehouse->stocks()->where('quantity', '!=', 0)->exists()) {
                return back()->with('error', 'This warehouse still has stock. Transfer the stock before you deactivate it.');
            }
        }

        if (
            $request->default_warehouse === 'yes' &&
            Warehouse::where('default_warehouse', 'yes')
                ->where('id', '!=', $id)
                ->exists()
        ) {
            return redirect()
                ->back()
                ->with('error', 'Another warehouse is already set as default.');
        }

        $warehouse->default_warehouse = $request->default_warehouse;
        $warehouse->status = $request->status;
        $warehouse->verification_status = $request->verification_status;

        $warehouse->save();

        return redirect()->route('warehouses-list.index')->with('success', 'Warehouse updated successfully.');
    }

    public function delete($id)
    {
        $warehouse = Warehouse::withCount('products')->find($id);
        if (! $warehouse) {
            return redirect()->route('warehouses-list.index')->with('error', 'Warehouse not found.');
        }
        if ($warehouse->products_count > 0) {
            return redirect()->route('warehouses-list.index')->with('error', 'Cannot delete warehouse with associated products.');
        }
        if ($warehouse->stocks()->where('quantity', '!=', 0)->exists() || DB::table('stock_movements')->where('warehouse_id', $id)->exists() || DB::table('stock_receipts')->where('warehouse_id', $id)->exists() || DB::table('stock_transfers')->where(fn ($q) => $q->where('from_warehouse_id', $id)->orWhere('to_warehouse_id', $id))->exists()) {
            return redirect()->route('warehouses-list.index')->with('error', 'This warehouse has stock or stock history, so it cannot be deleted. Deactivate it instead.');
        }
        $warehouse->delete();

        return redirect()->route('warehouses-list.index')->with('success', 'Warehouse deleted successfully.');
    }
}
