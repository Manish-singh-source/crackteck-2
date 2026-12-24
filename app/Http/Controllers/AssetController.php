<?php

namespace App\Http\Controllers;

use App\Services\DepreciationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Rows 202 / 203: company asset register with depreciation (SLM / WDV). */
class AssetController extends Controller
{
    public const CATEGORIES = [
        'computer' => 'Computers & laptops',
        'tools' => 'Tools & test equipment',
        'vehicle' => 'Vehicles',
        'furniture' => 'Furniture & fixtures',
        'office' => 'Office equipment',
        'other' => 'Other',
    ];

    public function __construct(private DepreciationService $dep) {}

    public function index(Request $request)
    {
        $assets = DB::table('company_assets as a')->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')->leftJoin('staff as s', 's.id', '=', 'a.assigned_staff_id')
            ->when($request->filled('status'), fn ($q) => $q->where('a.status', $request->input('status')))
            ->when($request->filled('category'), fn ($q) => $q->where('a.category', $request->input('category')))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('a.branch_id', $request->input('branch_id')))
            ->orderBy('a.asset_code')
            ->get(['a.*', 'b.name as branch_name', 's.first_name', 's.last_name'])
            ->each(function ($a) {
                foreach ($this->dep->summary($a) as $k => $v) {
                    $a->{$k} = $v;
                }
            });

        $view = $request->filled('asset') ? $assets->firstWhere('id', (int) $request->input('asset')) : null;
        $schedule = $view ? $this->dep->schedule($view, $view->disposed_on ? null : today()->addYears(15)) : [];

        if ($request->input('export') === 'csv') {
            return response()->streamDownload(function () use ($assets) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Code', 'Name', 'Category', 'Branch', 'Assigned to', 'Purchased', 'Cost', 'Method', 'Life / rate', 'Accumulated depreciation', 'Depreciation this FY', 'Book value', 'Status']);
                foreach ($assets as $a) {
                    fputcsv($out, [$a->asset_code, $a->name, self::CATEGORIES[$a->category] ?? $a->category, $a->branch_name, trim("{$a->first_name} {$a->last_name}"), $a->purchase_date, $a->purchase_cost,
                        strtoupper($a->depreciation_method), $a->depreciation_method === 'wdv' ? $a->wdv_rate.'%' : $a->useful_life_years.' yrs', $a->accumulated, $a->this_year, $a->book_value, $a->status]);
                }
                fclose($out);
            }, 'asset-register.csv', ['Content-Type' => 'text/csv']);
        }

        $live = $assets->where('status', '!=', 'disposed');
        $totals = ['count' => $live->count(), 'cost' => $live->sum('purchase_cost'), 'book' => $live->sum('book_value'), 'accumulated' => $live->sum('accumulated'), 'this_year' => $assets->sum('this_year')];
        $branches = DB::table('branches')->where('status', 'active')->orderBy('name')->get(['id', 'name']);
        $staff = DB::table('staff')->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
        $categories = self::CATEGORIES;

        return view('crm.assets.index', compact('assets', 'totals', 'branches', 'staff', 'categories', 'view', 'schedule'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $prefix = 'AST-'.now()->format('y').'-';
        $last = DB::table('company_assets')->where('asset_code', 'like', $prefix.'%')->orderByDesc('asset_code')->value('asset_code');
        $data['asset_code'] = $prefix.str_pad(((int) substr((string) $last, -4)) + 1, 4, '0', STR_PAD_LEFT);
        $data['created_by'] = auth('staff_web')->id();
        $data['created_at'] = $data['updated_at'] = now();
        $id = DB::table('company_assets')->insertGetId($data);

        return redirect()->route('assets.index', ['asset' => $id])->with('success', "Asset {$data['asset_code']} added.");
    }

    public function update(Request $request, $id)
    {
        $asset = DB::table('company_assets')->find($id);
        abort_unless($asset, 404);
        $data = $this->validated($request, true);
        if ($data['status'] === 'disposed' && empty($data['disposed_on'])) {
            return back()->withErrors(['disposed_on' => 'Enter the disposal date.'])->withInput();
        }
        if ($data['status'] !== 'disposed') {
            $data['disposed_on'] = null;
            $data['disposal_value'] = null;
        }
        $data['updated_at'] = now();
        DB::table('company_assets')->where('id', $id)->update($data);

        return redirect()->route('assets.index', ['asset' => $id])->with('success', "Asset {$asset->asset_code} updated.");
    }

    public function destroy($id)
    {
        $asset = DB::table('company_assets')->find($id);
        abort_unless($asset, 404);
        if (today()->diffInDays($asset->created_at, true) > 1) {
            return back()->withErrors(['asset' => 'Only an asset added by mistake (within a day) can be deleted. Mark it disposed instead, so its history stays.']);
        }
        DB::table('company_assets')->where('id', $id)->delete();

        return redirect()->route('assets.index')->with('success', "Asset {$asset->asset_code} deleted.");
    }

    private function validated(Request $request, bool $editing = false): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'serial_number' => 'nullable|string|max:100',
            'purchase_date' => 'required|date|before_or_equal:today',
            'purchase_cost' => 'required|numeric|min:1',
            'salvage_value' => 'nullable|numeric|min:0|lte:purchase_cost',
            'depreciation_method' => 'required|in:slm,wdv',
            'useful_life_years' => 'required_if:depreciation_method,slm|nullable|integer|min:1|max:50',
            'wdv_rate' => 'required_if:depreciation_method,wdv|nullable|numeric|min:1|max:100',
            'vendor_name' => 'nullable|string|max:255',
            'branch_id' => 'nullable|exists:branches,id',
            'assigned_staff_id' => 'nullable|exists:staff,id',
            'status' => ($editing ? 'required' : 'nullable').'|in:in_use,in_store,under_repair,disposed',
            'disposed_on' => 'nullable|date|after_or_equal:purchase_date|before_or_equal:today',
            'disposal_value' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['salvage_value'] = $data['salvage_value'] ?? 0;
        $data['status'] = $data['status'] ?? 'in_use';

        return $data;
    }
}
