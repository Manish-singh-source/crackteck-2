<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class JobSheetController extends Controller
{
    public function show($id)
    {
        $case = ServiceRequest::with([
            'customer',
            'addressDetail',
            'products.diagnosisDetails.assignedEngineer.engineer',
            'products.recommendedBy',
            'activeAssignment.engineer',
            'remoteSupportJob.engineer',
        ])->find($id);

        if (! $case) {
            return redirect()->route('service-request.index')->with('error', "Service request {$id} was not found. It may have been deleted.");
        }

        // The job sheet is created the first time it is opened; its date never changes after that.
        if (! $case->job_sheet_at) {
            ServiceRequest::whereKey($case->id)->whereNull('job_sheet_at')->toBase()->update(['job_sheet_at' => now()]);
            $case->job_sheet_at = ServiceRequest::whereKey($case->id)->value('job_sheet_at');
        }

        $productIds = $case->products->pluck('id');

        // Fix descriptions entered through remote support, per product
        $remoteFixes = DB::table('remote_support_diagnoses')
            ->whereIn('service_request_product_id', $productIds)
            ->whereNotNull('fix_description')
            ->get()
            ->groupBy('service_request_product_id');

        $parts = DB::table('service_request_product_request_parts')
            ->leftJoin('products', 'products.id', '=', 'service_request_product_request_parts.part_id')
            ->where('request_id', $case->id)
            ->whereNull('service_request_product_request_parts.deleted_at')
            ->whereNotIn('service_request_product_request_parts.status', ['admin_rejected', 'customer_rejected', 'warehouse_rejected', 'cancelled'])
            ->select('service_request_product_request_parts.*', 'products.product_name as part_name')
            ->get();

        $staff = DB::table('staff')
            ->whereIn('id', $case->products->pluck('work_performed_by')->filter())
            ->get()
            ->mapWithKeys(fn ($s) => [$s->id => trim("{$s->first_name} {$s->last_name}")]);

        // Row 82: workshop (in-house repair) details per device: intake, estimate, repair, QC
        $pickups = \App\Models\ServiceRequestProductPickup::where('request_id', $case->id)->whereIn('status', ['picked', 'received', 'completed', 'returned'])
            ->orderByDesc('id')->get()->groupBy('product_id');
        $estimates = DB::table('repair_estimates')->where('service_request_id', $case->id)->orderByDesc('id')->get()->groupBy('service_request_product_id');
        $staffIds = $case->products->pluck('work_performed_by')->merge($case->products->pluck('workshop_engineer_id'))
            ->merge($estimates->flatten()->pluck('repair_completed_by'))->merge($estimates->flatten()->pluck('qc_by'))->filter()->unique();
        $staff = DB::table('staff')->whereIn('id', $staffIds)->get()->mapWithKeys(fn ($s) => [$s->id => trim("{$s->first_name} {$s->last_name}")]);

        $returns = \App\Models\ServiceRequestProductReturn::with('assignedPerson')->where('request_id', $case->id)
            ->where('status', '!=', 'cancelled')->latest('id')->get()->groupBy('product_id');

        return view('crm.service-request.job-sheet', compact('case', 'remoteFixes', 'parts', 'staff', 'pickups', 'estimates', 'returns'));
    }

    public function saveWorkPerformed(Request $request, $id, $productId)
    {
        $data = $request->validate(['work_performed' => 'required|string|max:5000']);

        $product = ServiceRequest::findOrFail($id)->products()->findOrFail($productId);
        $product->update([
            'work_performed' => $data['work_performed'],
            'work_performed_by' => auth('staff_web')->id(),
            'work_performed_at' => now(),
        ]);

        return redirect()->route('service-request.job-sheet', $id)->with('success', "Work performed saved for {$product->name}.");
    }

    /** Record or update the engineer's recommendation for one device of the case. */
    public function saveRecommendation(Request $request, $id, $productId)
    {
        $data = $request->validateWithBag("recommendation{$productId}", [
            'recommendation_type' => ['required', Rule::in(array_keys(ServiceRequestProduct::RECOMMENDATIONS))],
            'recommendation' => 'nullable|required_unless:recommendation_type,no_action|string|max:2000',
        ], [
            'recommendation_type.*' => 'Select what the engineer recommends.',
            'recommendation.required_unless' => 'Enter the details of the recommendation.',
        ]);

        $product = ServiceRequest::findOrFail($id)->products()->findOrFail($productId);
        $product->update([
            'recommendation_type' => $data['recommendation_type'],
            'recommendation' => $data['recommendation'] ?? null,
            'recommendation_by' => auth('staff_web')->id(),
            'recommendation_at' => now(),
        ]);

        return back()->with('success', "Engineer recommendation saved for {$product->name}.");
    }
}
