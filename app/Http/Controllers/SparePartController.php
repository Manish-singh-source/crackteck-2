<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequestProductRequestPart;
use App\Models\Staff;
use App\Services\SparePartWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SparePartController extends Controller
{
    /**
     * Display a listing of all spare part requests.
     */
    public function index(Request $request)
    {
        $status = $request->get('status', 'all');

        $stockRequests = ServiceRequestProductRequestPart::query();

        if ($status !== 'all') {
            $stockRequests->where('status', $status);
        }

        $stockRequests = $stockRequests
            ->withCount('requestedPart')
            ->with([
                'serviceRequest',
                'serviceRequestProduct',
                // 'fromEngineer',
                'assignedEngineer',
                'requestedPart',
            ])
            // ->where('request_type', 'stock_in_hand')
            ->orderByDesc('created_at')
            ->get();

        if ($request->is('demo/crm/spare-parts-requests')) {
            return view('crm.spare-parts-requests.index', compact('stockRequests'));
        }

        if ($request->is('demo/warehouse/spare-parts')) {
            return view('warehouse.spare-parts-requests.index', compact('stockRequests'));
        }

        abort(404);
    }

    /**
     * Display a specific spare part request.
     */
    // public function view($id)
    // {
    //     $stockRequests = ServiceRequestProductRequestPart::with([
    //         'serviceRequest.customer',
    //         'serviceRequest.customer.primaryAddress',
    //         'serviceRequestProduct',
    //         'fromEngineer',
    //         'assignedEngineer',
    //         'requestedPart.product',
    //         'requestedPart.product.parentCategorie',
    //         'requestedPart.product.brand',
    //         'requestedPart.product.subCategorie',
    //     ])
    //         ->findOrFail($id);
    //     // dd($stockRequests);
    //     $deliveryMen = Staff::where('staff_role', 'delivery_man')->get();
    //     $engineers = Staff::where('staff_role', 'engineer')->get();
    //     return view('crm.spare-parts-requests.view', compact('stockRequests', 'deliveryMen', 'engineers'));
    // }

    public function view(Request $request, $id)
    {
        $stockRequests = ServiceRequestProductRequestPart::with([
            'serviceRequest.customer',
            'serviceRequest.customer.primaryAddress',
            'serviceRequestProduct',
            // 'fromEngineer',
            'assignedEngineer',
            'requestedPart.product',
            'requestedPart.product.parentCategorie',
            'requestedPart.product.brand',
            'requestedPart.product.subCategorie',
            'product',
            'issuedBy',
            'paymentConfirmedBy',
        ])->findOrFail($id);
        // dd($stockRequests);
        $deliveryMen = Staff::where('staff_role', 'delivery_man')->get();
        $engineers = Staff::where('staff_role', 'engineer')->get();

        if ($request->routeIs('spare-parts-requests.view')) {
            return view('crm.spare-parts-requests.view', compact('stockRequests', 'deliveryMen', 'engineers'));
        }

        if ($request->routeIs('spare-parts.view')) {
            return view('warehouse.spare-parts-requests.view', compact('stockRequests', 'deliveryMen', 'engineers'));
        }
    }

    public function assignPerson(Request $request, $id)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
            'assigned_person_type' => 'required|in:engineer,delivery_man',
            'delivery_man_id' => 'nullable|exists:staff,id',
            'engineer_id' => 'nullable|exists:staff,id',
        ]);

        // dd($request->all());
        if ($request->assigned_person_type == 'engineer') {
            $data = [
                'quantity' => $request->quantity,
                'assigned_person_type' => $request->assigned_person_type,
                'assigned_person_id' => $request->engineer_id,
                'status' => 'approved',
            ];
        } else {
            $data = [
                'quantity' => $request->quantity,
                'assigned_person_type' => $request->assigned_person_type,
                'assigned_person_id' => $request->delivery_man_id,
                'status' => 'approved',
            ];
        }

        $sparePartRequest = ServiceRequestProductRequestPart::findOrFail($id);
        $sparePartRequest->update($data);

        return redirect()->route('spare-parts-requests.view', $id)
            ->with('success', 'Person assigned successfully.');
    }

    /**
     * Stock availability check before a part leaves the warehouse.
     * Returns an error message when stock is short, or null when the request can be approved.
     * Parts the engineer already holds (stock_in_hand) do not use warehouse stock.
     */
    private function stockShortage(ServiceRequestProductRequestPart $part): ?string
    {
        if ($part->request_type === 'stock_in_hand' || ! $part->product) {
            return null;
        }

        $available = (int) $part->product->stock_quantity;
        $needed = max(1, (int) $part->requested_quantity);

        return $available < $needed
            ? "Not enough stock for {$part->product->product_name}: {$available} available, {$needed} requested."
            : null;
    }

    /**
     * Handle admin approval/rejection for stock_in_hand requests
     */
    public function adminApproval(Request $request, $id)
    {
        $request->validate([
            'admin_status' => 'required|in:admin_approved,admin_rejected',
        ]);

        $sparePartRequest = ServiceRequestProductRequestPart::with('product')->findOrFail($id);

        if ($sparePartRequest->issued_at || ! in_array($sparePartRequest->status, ['pending', 'admin_approved', 'admin_rejected'], true)) {
            return redirect()->route('spare-parts-requests.view', $id)->with('error', 'This request has moved on (status: '.str_replace('_', ' ', $sparePartRequest->status).'); the admin decision can no longer be changed.');
        }

        if ($request->admin_status === 'admin_approved' && ($shortage = $this->stockShortage($sparePartRequest))) {
            return redirect()->route('spare-parts-requests.view', $id)->with('error', $shortage);
        }

        if ($request->admin_status === 'admin_approved') {
            $data = [
                'status' => 'admin_approved',
                'admin_approved_at' => now(),
            ];
        } else {
            $data = [
                'status' => 'admin_rejected',
                'admin_rejected_at' => now(),
            ];
        }

        $sparePartRequest->update($data);

        return redirect()->route('spare-parts-requests.view', $id)
            ->with('success', 'Request '.str_replace('_', ' ', $request->admin_status).' successfully.');
    }

    /**
     * Handle warehouse approval/rejection for stock_in_hand requests
     */
    public function warehouseApproval(Request $request, $id)
    {
        $request->validate([
            'warehouse_status' => 'required|in:warehouse_approved,warehouse_rejected',
        ]);

        $sparePartRequest = ServiceRequestProductRequestPart::with('product')->findOrFail($id);

        if ($sparePartRequest->issued_at || in_array($sparePartRequest->status, ['admin_rejected', 'customer_rejected', 'picked', 'in_transit', 'delivered', 'used'], true)) {
            return redirect()->route('spare-parts-requests.view', $id)->with('error', 'The warehouse decision can no longer be changed (status: '.str_replace('_', ' ', $sparePartRequest->status).').');
        }

        if ($request->warehouse_status === 'warehouse_approved' && ($shortage = $this->stockShortage($sparePartRequest))) {
            return redirect()->route('spare-parts-requests.view', $id)->with('error', $shortage);
        }

        if ($request->warehouse_status === 'warehouse_approved') {
            $data = [
                'status' => 'warehouse_approved',
                'warehouse_approved_at' => now(),
            ];
        } else {
            $data = [
                'status' => 'warehouse_rejected',
                'warehouse_rejected_at' => now(),
            ];
        }

        $sparePartRequest->update($data);

        return redirect()->route('spare-parts-requests.view', $id)
            ->with('success', 'Request '.str_replace('_', ' ', $request->warehouse_status).' successfully.');
    }

    /**
     * Handle picked status for stock_in_hand requests
     */
    public function picked(Request $request, $id)
    {
        $sparePartRequest = ServiceRequestProductRequestPart::findOrFail($id);

        if ($blocker = app(SparePartWorkflowService::class)->pickBlocker($sparePartRequest)) {
            return redirect()->route('spare-parts-requests.view', $id)->with('error', $blocker);
        }

        $data = [
            'status' => 'picked',
            'picked_at' => now(),
        ];

        $sparePartRequest->update($data);

        return redirect()->route('spare-parts-requests.view', $id)
            ->with('success', 'Request marked as picked successfully.');
    }

    public function sendQuote(Request $request, $id)
    {
        $data = $request->validate([
            'chargeable' => 'required|boolean',
            'unit_price' => 'required_if:chargeable,1|nullable|numeric|min:0',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'quote_note' => 'nullable|string|max:1000',
        ]);
        $part = ServiceRequestProductRequestPart::with(['product', 'serviceRequest.customer'])->findOrFail($id);

        return $this->workflow($id, fn (SparePartWorkflowService $s) => $s->sendQuote($part, (float) ($data['unit_price'] ?? 0), (float) ($data['tax_percent'] ?? 0), (bool) $data['chargeable'], $data['quote_note'] ?? null),
            'Quotation sent to the customer.');
    }

    public function customerDecision(Request $request, $id)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'decision_note' => 'required|string|max:1000',
        ], ['decision_note.required' => 'Note how the customer confirmed (e.g. approved on call).']);
        $part = ServiceRequestProductRequestPart::findOrFail($id);

        return $this->workflow($id, fn (SparePartWorkflowService $s) => $s->recordCustomerDecision($part, $data['decision'] === 'approved', $data['decision_note']),
            'Customer decision recorded.');
    }

    public function confirmPayment(Request $request, $id)
    {
        $data = $request->validate([
            'payment_mode' => ['required', Rule::in(array_keys(ServiceRequestProductRequestPart::PAYMENT_MODES))],
            'payment_reference' => 'nullable|string|max:100',
            'paid_amount' => 'required|numeric|min:0',
        ]);
        $part = ServiceRequestProductRequestPart::with(['product', 'serviceRequest.customer'])->findOrFail($id);

        return $this->workflow($id, fn (SparePartWorkflowService $s) => $s->confirmPayment($part, $data['payment_mode'], $data['payment_reference'] ?? null, (float) $data['paid_amount'], auth('staff_web')->id()),
            'Payment confirmed.');
    }

    public function issue(Request $request, $id)
    {
        $data = $request->validate(['serials' => 'nullable|string|max:5000', 'warehouse_id' => 'nullable|integer|exists:warehouses,id']);
        $part = ServiceRequestProductRequestPart::findOrFail($id);
        $serials = preg_split('/[\s,]+/', (string) ($data['serials'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);

        return $this->workflow($id, fn (SparePartWorkflowService $s) => $s->issue($part, $serials, auth('staff_web')->id(), isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null),
            'Part issued from the warehouse. Serials verified and stock deducted.');
    }

    private function workflow($id, callable $action, string $message)
    {
        try {
            $action(app(SparePartWorkflowService::class));
        } catch (ValidationException $e) {
            return redirect()->route('spare-parts-requests.view', $id)->withErrors($e->errors())->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('spare-parts-requests.view', $id)->with('success', $message);
    }
}
