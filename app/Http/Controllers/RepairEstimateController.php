<?php

namespace App\Http\Controllers;

use App\Models\RepairEstimate;
use App\Models\ServiceRequestProduct;
use App\Services\RepairEstimateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Web panel actions for in-house repair estimates (shown on the service request page).
 */
class RepairEstimateController extends Controller
{
    public function __construct(private RepairEstimateService $repairs) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'service_request_product_id' => 'required|exists:service_request_products,id',
            'items' => 'required|array|min:1',
            'items.*.type' => 'required|in:part,labour',
            'items.*.product_id' => 'nullable|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.quantity' => 'nullable|integer|min:1|max:1000',
            'items.*.unit_price' => 'nullable|numeric|min:0|max:10000000',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'valid_until' => 'nullable|date|after_or_equal:today',
            'notes' => 'nullable|string|max:2000',
            'send_now' => 'nullable|boolean',
        ]);

        $product = ServiceRequestProduct::findOrFail($data['service_request_product_id']);

        return $this->attempt(function () use ($product, $data, $request) {
            $estimate = $this->repairs->create($product, $data['items'], $data, Auth::id(), $request->boolean('send_now'));

            return $estimate->status === 'sent'
                ? "Estimate {$estimate->estimate_number} sent to the customer for approval."
                : "Estimate {$estimate->estimate_number} saved as draft.";
        });
    }

    public function send($id)
    {
        $estimate = RepairEstimate::findOrFail($id);

        return $this->attempt(function () use ($estimate) {
            $this->repairs->send($estimate);

            return "Estimate {$estimate->estimate_number} sent to the customer for approval.";
        });
    }

    /** Customer's decision taken by phone / in person and recorded by staff. */
    public function recordApproval(Request $request, $id)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'response_note' => 'required|string|max:1000',
        ], [
            'response_note.required' => 'Note how the customer gave this decision (e.g. "approved on call with Mr. X").',
        ]);

        $estimate = RepairEstimate::findOrFail($id);

        return $this->attempt(function () use ($estimate, $data) {
            $this->repairs->respond($estimate, $data['decision'] === 'approved', 'staff', $data['response_note'], Auth::id());

            return "Customer decision recorded: estimate {$data['decision']}.";
        });
    }

    public function cancel($id)
    {
        $estimate = RepairEstimate::findOrFail($id);

        return $this->attempt(function () use ($estimate) {
            $this->repairs->cancel($estimate);

            return "Estimate {$estimate->estimate_number} cancelled.";
        });
    }

    public function completeRepair(Request $request, $id)
    {
        $data = $request->validate(['repair_notes' => 'required|string|max:5000']);
        $estimate = RepairEstimate::with('product')->findOrFail($id);

        return $this->attempt(function () use ($estimate, $data) {
            $this->repairs->completeRepair($estimate, $data['repair_notes'], Auth::id());

            return 'Repair marked complete and parts deducted from stock. Run the quality check to release the device for return.';
        });
    }

    /** Testing / QC result for a repaired device. */
    public function qualityCheck(Request $request, $id)
    {
        $data = $request->validate([
            'result' => 'required|in:passed,failed',
            'checks' => 'array',
            'checks.*' => 'in:'.implode(',', array_keys(RepairEstimate::QC_CHECKS)),
            'qc_notes' => 'required|string|max:2000',
        ], ['qc_notes.required' => 'Describe the tests done (and what failed, if anything).']);
        $estimate = RepairEstimate::with('product')->findOrFail($id);

        return $this->attempt(function () use ($estimate, $data) {
            $this->repairs->recordQc($estimate, $data['result'] === 'passed', $data['checks'] ?? [], $data['qc_notes'], Auth::id());

            return $data['result'] === 'passed'
                ? 'QC passed. Invoice updated and the device is ready for return.'
                : 'QC failed. The repair is back in progress for rework.';
        });
    }

    /** Assign the device to an in-house repair engineer. */
    public function assignWorkshopEngineer(Request $request, $productId)
    {
        $data = $request->validate(['workshop_engineer_id' => 'required|exists:staff,id']);
        $product = ServiceRequestProduct::findOrFail($productId);

        return $this->attempt(function () use ($product, $data) {
            $this->repairs->assignWorkshopEngineer($product, (int) $data['workshop_engineer_id'], Auth::id());

            return 'Repair engineer assigned.';
        });
    }

    /** No repair needed, or the customer declined: release the device for return. */
    public function releaseWithoutRepair(Request $request, $productId)
    {
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        $product = ServiceRequestProduct::findOrFail($productId);

        return $this->attempt(function () use ($product, $data) {
            $this->repairs->releaseWithoutRepair($product, $data['reason'], Auth::id());

            return 'Device released without repair and is ready for return.';
        });
    }

    public function print($id)
    {
        $estimate = RepairEstimate::with(['serviceRequest.customer', 'serviceRequest.customerAddress', 'product', 'creator', 'respondedBy'])->findOrFail($id);

        return view('crm.service-request.repair-estimate-print', compact('estimate'));
    }

    private function attempt(callable $action)
    {
        try {
            return back()->with('success', $action());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput()->with('error', collect($e->errors())->flatten()->first());
        }
    }
}
