<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Staff;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Branches, branch-wise stock (row 115) and branch-wise reports (row 239).
 */
class BranchStockController extends Controller
{
    public function branches()
    {
        $branches = Branch::with(['warehouses', 'manager'])->orderBy('name')->get();
        $warehouses = Warehouse::with('branch')->orderBy('name')->get();
        $staff = Staff::where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);

        return view('warehouse.branches.index', compact('branches', 'warehouses', 'staff'));
    }

    public function storeBranch(Request $request)
    {
        $data = $this->validateBranch($request);
        $data['code'] = 'BR-'.str_pad((string) (Branch::max('id') + 1), 3, '0', STR_PAD_LEFT);
        $branch = Branch::create($data);

        return back()->with('success', "Branch {$branch->name} ({$branch->code}) added.");
    }

    public function updateBranch(Request $request, Branch $branch)
    {
        $branch->update($this->validateBranch($request, $branch));

        return back()->with('success', "Branch {$branch->name} updated.");
    }

    /** Put a warehouse under a branch. */
    public function assignWarehouse(Request $request)
    {
        $data = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'branch_id' => 'nullable|exists:branches,id',
        ]);
        Warehouse::whereKey($data['warehouse_id'])->update(['branch_id' => $data['branch_id']]);

        return back()->with('success', 'Warehouse branch updated.');
    }

    /** Row 115: stock of every product in every warehouse, grouped by branch. */
    public function stock(Request $request)
    {
        \App\Support\RequestText::clean($request);
        $branchId = $request->integer('branch_id') ?: null;
        $search = trim((string) $request->input('q'));
        $warehouses = Warehouse::with('branch')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('branch_id')->orderBy('name')->get();

        $qty = DB::table('warehouse_stocks')->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->get()->groupBy('product_id')->map(fn ($g) => $g->pluck('quantity', 'warehouse_id'));
        $serials = DB::table('product_serials')->where('status', 'active')->whereNull('deleted_at')
            ->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->selectRaw('product_id, warehouse_id, COUNT(*) n')->groupBy('product_id', 'warehouse_id')->get()
            ->groupBy('product_id')->map(fn ($g) => $g->pluck('n', 'warehouse_id'));

        $products = Product::with('brand:id,name')->whereNull('deleted_at')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('product_name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
            ->orderBy('product_name')->get(['id', 'product_name', 'sku', 'brand_id', 'stock_quantity', 'cost_price']);

        $rows = $products->map(function ($p) use ($warehouses, $qty, $serials) {
            $per = $warehouses->mapWithKeys(fn ($w) => [$w->id => (int) ($qty[$p->id][$w->id] ?? 0)]);

            return [
                'product' => $p,
                'per' => $per,
                'serials' => $warehouses->mapWithKeys(fn ($w) => [$w->id => (int) ($serials[$p->id][$w->id] ?? 0)]),
                'shown_total' => $per->sum(),
            ];
        })->when($request->input('only') === 'stocked', fn ($c) => $c->filter(fn ($r) => $r['shown_total'] > 0))->values();

        if ($request->input('export') === 'csv') {
            return $this->csv('branch-wise-stock.csv', array_merge(['Product', 'SKU'], $warehouses->map(fn ($w) => $w->name.' ('.($w->branch?->name ?? 'no branch').')')->all(), ['Total']),
                $rows->map(fn ($r) => array_merge([$r['product']->product_name, $r['product']->sku], $r['per']->values()->all(), [$r['shown_total']]))->all());
        }

        $branches = Branch::orderBy('name')->get();
        $totals = $warehouses->mapWithKeys(fn ($w) => [$w->id => $rows->sum(fn ($r) => $r['per'][$w->id])]);

        return view('warehouse.branches.stock', compact('warehouses', 'rows', 'branches', 'branchId', 'search', 'totals'));
    }

    /** Row 239: one line per branch with stock, value, movements and transfers in the period. */
    public function report(Request $request)
    {
        $from = \App\Support\RequestDate::get($request, 'from')?->startOfDay() ?? now()->startOfMonth();
        $to = \App\Support\RequestDate::get($request, 'to')?->endOfDay() ?? now()->endOfDay();

        $branches = Branch::with('warehouses')->orderBy('name')->get();
        $unassigned = Warehouse::whereNull('branch_id')->get();
        $groups = $branches->map(fn ($b) => ['label' => $b->name.' ('.$b->code.')', 'branch' => $b, 'ids' => $b->warehouses->pluck('id')->all()]);
        if ($unassigned->isNotEmpty()) {
            $groups->push(['label' => 'Not in a branch', 'branch' => null, 'ids' => $unassigned->pluck('id')->all()]);
        }

        $report = $groups->map(function ($g) use ($from, $to) {
            $ids = $g['ids'] ?: [0];
            $stock = DB::table('warehouse_stocks as ws')->join('products as p', 'p.id', '=', 'ws.product_id')
                ->whereIn('ws.warehouse_id', $ids)->whereNull('p.deleted_at')
                ->selectRaw('COUNT(DISTINCT CASE WHEN ws.quantity > 0 THEN ws.product_id END) products, COALESCE(SUM(ws.quantity),0) units, COALESCE(SUM(ws.quantity * COALESCE(p.cost_price,0)),0) value')
                ->first();
            $low = DB::table('warehouse_stocks as ws')->join('products as p', 'p.id', '=', 'ws.product_id')->whereIn('ws.warehouse_id', $ids)->whereRaw('ws.quantity <= COALESCE(p.min_stock_alert, '.Product::LOW_STOCK_THRESHOLD.')')->count();
            $moves = DB::table('stock_movements')->whereIn('warehouse_id', $ids)->whereBetween('created_at', [$from, $to])
                ->where('stock_before', '!=', DB::raw('stock_after'))
                ->selectRaw("CASE WHEN movement_type IN ('transfer_in','transfer_out') THEN movement_type WHEN stock_after > stock_before THEN 'in' ELSE 'out' END kind, SUM(quantity) q")->groupBy('kind')->pluck('q', 'kind');
            $transfers = DB::table('stock_transfers')->where(fn ($q) => $q->whereIn('from_warehouse_id', $ids)->orWhereIn('to_warehouse_id', $ids))
                ->whereIn('status', ['requested', 'approved', 'dispatched', 'partial'])->count();

            return $g + [
                'warehouses' => count($g['ids']),
                'products' => (int) $stock->products,
                'units' => (int) $stock->units,
                'value' => round((float) $stock->value, 2),
                'low' => $low,
                'in' => (int) ($moves['in'] ?? 0),
                'out' => (int) ($moves['out'] ?? 0),
                'transfer_in' => (int) ($moves['transfer_in'] ?? 0),
                'transfer_out' => (int) ($moves['transfer_out'] ?? 0),
                'open_transfers' => $transfers,
                'serials' => DB::table('product_serials')->whereIn('warehouse_id', $ids)->where('status', 'active')->whereNull('deleted_at')->count(),
                'assets' => DB::table('company_assets')->where('branch_id', $g['branch']?->id ?? 0)->where('status', '!=', 'disposed')->count(),
            ];
        });

        $movements = DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'm.warehouse_id')->leftJoin('branches as b', 'b.id', '=', 'w.branch_id')
            ->leftJoin('staff as s', 's.id', '=', 'm.created_by')
            ->whereNotNull('m.warehouse_id')->whereBetween('m.created_at', [$from, $to])
            ->when($request->integer('branch_id'), fn ($q, $b) => $q->where('w.branch_id', $b))
            ->orderByDesc('m.id')->limit(300)
            ->get(['m.*', 'p.product_name', 'w.name as warehouse', 'b.name as branch', DB::raw("CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,'')) as staff_name")]);

        if ($request->input('export') === 'csv') {
            return $this->csv('branch-report.csv', ['Branch', 'Warehouses', 'Products in stock', 'Units', 'Stock value (cost)', 'Low/out lines', 'Stock in', 'Stock out', 'Transfer in', 'Transfer out', 'Open transfers', 'Serials in stock', 'Assets'],
                $report->map(fn ($r) => [$r['label'], $r['warehouses'], $r['products'], $r['units'], $r['value'], $r['low'], $r['in'], $r['out'], $r['transfer_in'], $r['transfer_out'], $r['open_transfers'], $r['serials'], $r['assets']])->all());
        }

        return view('warehouse.branches.report', ['report' => $report, 'movements' => $movements, 'from' => $from, 'to' => $to, 'branches' => $branches]);
    }

    private function validateBranch(Request $request, ?Branch $branch = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('branches', 'name')->ignore($branch?->id)],
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:20',
            'manager_staff_id' => 'nullable|exists:staff,id',
            'status' => 'required|in:active,inactive',
        ]);
    }

    private function csv(string $name, array $head, array $rows)
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head);
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
