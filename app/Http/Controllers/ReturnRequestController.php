<?php

namespace App\Http\Controllers;

use App\Helpers\StatusUpdateHelper;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductReturn;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Services\Fast2smsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ReturnRequestController extends Controller
{
    /**
     * Helper method to get role name from role_id
     */
    protected function getRoleId($roleId)
    {
        return [
            1 => 'engineer',
            2 => 'delivery_man',
            3 => 'sales_person',
            4 => 'customers',
        ][$roleId] ?? null;
    }

    /**
     * (1) Get return requests based on user_id and role
     * Check if user is delivery man or engineer and return their assigned return requests
     */
    public function getReturnRequests(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roleName = $this->getRoleId($request->role_id);

        if (! $roleName) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // Verify user exists
        $user = Staff::where('id', $request->user_id)->first();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        // Get return requests assigned to this user based on role
        $returnRequests = ServiceRequestProductReturn::with([
            'serviceRequest',
            'serviceRequestProduct',
            'serviceRequest.customer',
            'serviceRequest.addressDetail',
            'serviceRequestProduct.serviceRequest',
            'assignedPerson',
        ])
            ->where('assigned_person_type', $roleName)
            ->where('assigned_person_id', $request->user_id)
            ->when($request->filled('status'), function ($query) use ($request) {
                return $query->where('status', $request->status);
            }, fn ($query) => $query->where('status', '!=', 'cancelled'))
            ->orderBy('created_at', 'desc')
            ->get();

        // Get primary warehouse details
        $primaryWarehouse = Warehouse::where('default_warehouse', 'yes')->first();

        return response()->json([
            'success' => true,
            'message' => 'Return requests retrieved successfully.',
            'return_requests' => $returnRequests,
            'primary_warehouse' => $primaryWarehouse,
            'user' => [
                'id' => $user->id,
                'name' => $user->name ?? $user->first_name,
                'role' => $roleName,
            ],
        ], 200);
    }

    /**
     * (2) Get particular return request details with product information
     */
    public function getReturnRequestDetails(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roleName = $this->getRoleId($request->role_id);

        if (! $roleName) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // Find the return request
        $returnRequest = ServiceRequestProductReturn::with([
            'serviceRequest',
            'serviceRequestProduct',
            'serviceRequest.customer',
            'serviceRequest.addressDetail',
            // 'serviceRequestProduct.product',
            'assignedPerson',
            'pickup',
        ])->find($id);

        if (! $returnRequest) {
            return response()->json(['success' => false, 'message' => 'Return request not found.'], 404);
        }

        // Verify the user has access to this return request
        if ($returnRequest->assigned_person_type !== $roleName ||
            $returnRequest->assigned_person_id != $request->user_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this return request.',
            ], 403);
        }

        // Get primary warehouse details
        $primaryWarehouse = Warehouse::where('default_warehouse', 'yes')->first();

        return response()->json([
            'success' => true,
            'message' => 'Return request details retrieved successfully.',
            'return_request' => $returnRequest,
            'primary_warehouse' => $primaryWarehouse,
        ], 200);
    }

    /**
     * (3) Accept return request - change status to 'accepted'
     */
    public function acceptReturnRequest(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roleName = $this->getRoleId($request->role_id);

        if (! $roleName) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // Find the return request
        $returnRequest = ServiceRequestProductReturn::find($id);

        if (! $returnRequest) {
            return response()->json(['success' => false, 'message' => 'Return request not found.'], 404);
        }

        // Verify the user has access to this return request
        if ($returnRequest->assigned_person_type !== $roleName ||
            $returnRequest->assigned_person_id != $request->user_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this return request.',
            ], 403);
        }

        // Check if already accepted
        if ($returnRequest->status === 'accepted') {
            return response()->json([
                'success' => false,
                'message' => 'Return request is already accepted.',
            ], 400);
        }

        if (! in_array($returnRequest->status, ['pending', 'assigned'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This return can no longer be accepted. Current status: '.$returnRequest->status,
            ], 400);
        }

        DB::beginTransaction();
        try {
            // Update the return request status to 'accepted'
            $returnRequest->status = 'accepted';
            $returnRequest->accepted_at = now();
            $returnRequest->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Return request accepted successfully.',
                'return_request' => $returnRequest,
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error accepting return request: '.$e->getMessage(), [
                'return_request_id' => $id,
                'user_id' => $request->user_id,
                'role_id' => $request->role_id,
                'exception' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while accepting the return request: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * (4) Send OTP for return - generate OTP with 5 min expiry
     * Only send OTP if status is 'picked'
     */
    public function sendReturnOtp(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roleName = $this->getRoleId($request->role_id);

        if (! $roleName) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // Find the return request
        $returnRequest = ServiceRequestProductReturn::with(['serviceRequest.customer'])->find($id);

        if (! $returnRequest) {
            return response()->json(['success' => false, 'message' => 'Return request not found.'], 404);
        }

        // Verify the user has access to this return request
        if ($returnRequest->assigned_person_type !== $roleName ||
            $returnRequest->assigned_person_id != $request->user_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this return request.',
            ], 403);
        }

        // Check if status is 'picked' - only then can OTP be sent
        if ($returnRequest->status !== 'picked') {
            return response()->json([
                'success' => false,
                'message' => 'Return request must be in "picked" status before sending OTP.',
            ], 400);
        }

        try {
            // Generate 4-digit OTP
            $otp = rand(1000, 9999);

            // Update return request with OTP and expiry (5 minutes)
            $returnRequest->otp = $otp;
            $returnRequest->otp_expiry = now()->addMinutes(5);
            $returnRequest->save();

            // Get customer phone number for SMS
            $customer = $returnRequest->serviceRequest->customer;

            if ($customer && $customer->phone) {
                // Send OTP via SMS service
                $fast2sms = new Fast2smsService();
                $smsResponse = $fast2sms->sendOtp($customer->phone, $otp);

                if ($smsResponse['success']) {
                    Log::info('Return OTP SMS sent to customer', [
                        'return_id' => $id,
                        'otp' => $otp,
                        'customer_phone' => $customer->phone,
                    ]);
                } else {
                    Log::error('Failed to send return OTP SMS', [
                        'return_id' => $id,
                        'customer_phone' => $customer->phone,
                        'response' => $smsResponse['message'],
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'OTP sent successfully.',
                'otp' => $otp,
                'otp_expires_in_seconds' => 300, // 5 minutes
            ], 200);

        } catch (\Exception $e) {
            Log::error('Error sending return OTP: '.$e->getMessage(), [
                'return_request_id' => $id,
                'exception' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while sending OTP: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * (5) Verify OTP and change status to 'delivered'
     */
    public function verifyReturnOtp(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
            'otp' => 'required|digits:4',
            // Optional: only for returns with reinstallation, when it is done during the same visit
            'installation_notes' => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roleName = $this->getRoleId($request->role_id);

        if (! $roleName) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // Find the return request
        $returnRequest = ServiceRequestProductReturn::find($id);

        if (! $returnRequest) {
            return response()->json(['success' => false, 'message' => 'Return request not found.'], 404);
        }

        // Verify the user has access to this return request
        if ($returnRequest->assigned_person_type !== $roleName ||
            $returnRequest->assigned_person_id != $request->user_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this return request.',
            ], 403);
        }

        // Check if OTP matches
        if ($returnRequest->otp !== $request->otp) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP.',
            ], 400);
        }

        // Check if OTP has expired
        if (now()->gt($returnRequest->otp_expiry)) {
            return response()->json([
                'success' => false,
                'message' => 'OTP has expired. Please request a new OTP.',
            ], 400);
        }

        DB::beginTransaction();
        try {
            // Clear OTP and expiry, update status to 'delivered'
            $returnRequest->otp = null;
            $returnRequest->otp_expiry = null;
            $returnRequest->status = 'delivered';
            $returnRequest->delivered_at = now();
            if ($returnRequest->reinstallation && $request->filled('installation_notes')) {
                $returnRequest->installation_notes = $request->installation_notes;
                $returnRequest->installed_at = now();
                $returnRequest->installed_by = $returnRequest->assigned_person_id;
            }
            $returnRequest->save();

            // Update the associated pickup status to 'completed' when return is delivered
            if ($returnRequest->pickups_id) {
                $pickup = ServiceRequestProductPickup::find($returnRequest->pickups_id);
                if ($pickup) {
                    $pickup->status = 'completed';
                    $pickup->save();
                }
            }

            // Check and update service request status based on return/pickup/product conditions
            StatusUpdateHelper::checkAllStatusConditions($returnRequest->request_id);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'OTP verified successfully. Return status updated to delivered.',
                'installation_pending' => $returnRequest->awaitingInstallation(),
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error verifying return OTP: '.$e->getMessage(), [
                'return_request_id' => $id,
                'user_id' => $request->user_id,
                'role_id' => $request->role_id,
                'exception' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while verifying OTP: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * (6) Record the reinstallation after the device has been delivered
     */
    public function recordInstallation(Request $request, $id, \App\Services\DeviceReturnService $returns)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
            'installation_notes' => 'required|string|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $returnRequest = ServiceRequestProductReturn::find($id);

        if (! $returnRequest) {
            return response()->json(['success' => false, 'message' => 'Return request not found.'], 404);
        }

        if ($returnRequest->assigned_person_type !== $this->getRoleId($request->role_id) ||
            $returnRequest->assigned_person_id != $request->user_id) {
            return response()->json(['success' => false, 'message' => 'You do not have access to this return request.'], 403);
        }

        try {
            $returnRequest = $returns->recordInstallation($returnRequest, $request->installation_notes, (int) $returnRequest->assigned_person_id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first()], 400);
        }

        return response()->json(['success' => true, 'message' => 'Reinstallation recorded.', 'return_request' => $returnRequest]);
    }
}
