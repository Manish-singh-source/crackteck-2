<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RepairEstimate;
use App\Services\RepairEstimateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Customer app: review in-house repair estimates and approve or reject them.
 * Same request convention as the other customer service APIs: role_id=4 and user_id (customer id).
 */
class RepairEstimateApiController extends Controller
{
    public function __construct(private RepairEstimateService $repairs) {}

    /** GET /api/v1/repair-estimates?role_id=4&user_id=..&status=sent */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'status' => 'nullable|in:sent,approved,rejected,cancelled',
            'service_request_id' => 'nullable|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $estimates = RepairEstimate::with(['serviceRequest', 'product'])
            ->whereHas('serviceRequest', fn ($q) => $q->where('customer_id', $request->user_id))
            ->where('status', '!=', 'draft') // drafts are internal
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('service_request_id'), fn ($q) => $q->where('service_request_id', $request->service_request_id))
            ->latest('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $estimates->map->toCustomerArray()->values(),
            'awaiting_approval' => $estimates->where('status', 'sent')->count(),
        ]);
    }

    /** GET /api/v1/repair-estimates/{id}?role_id=4&user_id=.. */
    public function show(Request $request, $id)
    {
        [$estimate, $error] = $this->findForCustomer($request, $id);

        return $error ?? response()->json(['success' => true, 'data' => $estimate->toCustomerArray()]);
    }

    /** POST /api/v1/repair-estimates/{id}/approve  {role_id, user_id, message?} */
    public function approve(Request $request, $id)
    {
        return $this->decide($request, $id, true);
    }

    /** POST /api/v1/repair-estimates/{id}/reject  {role_id, user_id, reason} */
    public function reject(Request $request, $id)
    {
        return $this->decide($request, $id, false);
    }

    private function decide(Request $request, $id, bool $approve)
    {
        $noteField = $approve ? 'message' : 'reason';
        $validator = Validator::make($request->all(), [
            $noteField => ($approve ? 'nullable' : 'required').'|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        [$estimate, $error] = $this->findForCustomer($request, $id);
        if ($error) {
            return $error;
        }

        try {
            $estimate = $this->repairs->respond($estimate, $approve, 'customer_app', $request->input($noteField));
            $request->attributes->set('crm_notified', true); // the service sent the specific staff notice
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $approve ? 'Estimate approved. The repair will start now.' : 'Estimate rejected. Our team will contact you.',
            'data' => $estimate->load(['serviceRequest', 'product'])->toCustomerArray(),
        ]);
    }

    /** @return array{0: ?RepairEstimate, 1: ?\Illuminate\Http\JsonResponse} */
    private function findForCustomer(Request $request, $id): array
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);
        if ($validator->fails()) {
            return [null, response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422)];
        }

        $estimate = RepairEstimate::with(['serviceRequest', 'product'])
            ->where('status', '!=', 'draft')
            ->find($id);

        if (! $estimate) {
            return [null, response()->json(['success' => false, 'message' => 'Repair estimate not found.'], 404)];
        }
        if ((int) $estimate->serviceRequest?->customer_id !== (int) $request->user_id) {
            return [null, response()->json(['success' => false, 'message' => 'This estimate does not belong to this customer.'], 403)];
        }

        return [$estimate, null];
    }
}
