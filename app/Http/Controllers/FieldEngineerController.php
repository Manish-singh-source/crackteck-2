<?php

namespace App\Http\Controllers;

use App\Models\AmcScheduleMeeting;
use App\Models\AssignedEngineer;
use App\Models\CaseTransferRequest;
use App\Models\CoveredItem;
use App\Models\EngineerDiagnosisDetail;
use App\Models\FieldIssue;
use App\Models\Product;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\ServiceRequestQuotation;
use App\Models\Staff;
use App\Models\StockInHandProduct;
use App\Services\Fast2smsService;
use App\Services\StaffAttendanceService;
use App\Support\ApiMediaUrl;
use Barryvdh\DomPDF\Facade\PDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

class FieldEngineerController extends Controller
{
    protected function attachCoveredItemMedia(ServiceRequest $serviceRequest): void
    {
        $serviceRequest->products?->each(function (ServiceRequestProduct $product) {
            $coveredItem = $product->itemCode;

            if (! $coveredItem) {
                return;
            }

            $coveredItem->image_url = ApiMediaUrl::make($coveredItem->image);
            $coveredItem->service_image_url = $coveredItem->image_url;

            // Keep the image directly on the product for easy Flutter access,
            // while also exposing the complete covered item.
            $product->service_image_url = $coveredItem->image_url;
            $product->covered_item = $coveredItem;
        });
    }

    protected function getRoleId($roleId)
    {
        return [
            1 => 'engineer',
            2 => 'delivery_man',
            3 => 'sales_person',
            4 => 'customers',
        ][$roleId] ?? null;
    }

    /** Only the engineer who has the job now may change it. */
    /** Refuses the diagnosis that would close the case while the customer has not signed off. */
    private function refuseClosureWithoutSignoff(Request $request, $id, $productId): ?\Illuminate\Http\JsonResponse
    {
        if (! config('engineer.require_customer_signoff') || ServiceRequest::whereKey($id)->whereNotNull('closure_signed_at')->exists()) {
            return null;
        }
        $waitsForParts = collect($request->input('diagnosis_list'))->contains(fn ($d) => in_array($d['status'] ?? '', ['picking', 'request_part'], true));
        $otherDeviceOpen = ServiceRequestProduct::where('service_requests_id', $id)->where('id', '!=', $productId)->where('status', '!=', 'diagnosis_completed')->exists();

        return $waitsForParts || $otherDeviceOpen ? null
            : response()->json(['success' => false, 'message' => 'Take the customer\'s signature and rating before closing this job.'], 422);
    }

    private function refuseUnlessAssigned(Request $request, $id): ?\Illuminate\Http\JsonResponse
    {
        $mine = AssignedEngineer::where('service_request_id', $id)
            ->where('engineer_id', $request->input('user_id'))
            ->where('status', 'active')
            ->exists();

        return $mine ? null : response()->json(['success' => false, 'message' => 'You are not the engineer assigned to this service request.'], 403);
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required',
        ]);

        $user = Staff::findOrFail($validated['user_id']);

        // Get all authentication logs for the user
        $authLogs = AuthenticationLog::forUser($user)
            ->whereNotNull('login_at')
            ->orderBy('login_at', 'desc')
            ->get();

        // Calculate total working hours from login_at and logout_at
        $totalWorkingSeconds = 0;
        $todayWorkingSeconds = 0;
        $today = date('Y-m-d');

        foreach ($authLogs as $log) {
            if ($log->login_at && $log->logout_at) {
                $loginTime = strtotime($log->login_at);
                $logoutTime = strtotime($log->logout_at);
                $sessionSeconds = ($logoutTime - $loginTime);
                $totalWorkingSeconds += $sessionSeconds;

                // Calculate today's working hours
                if (date('Y-m-d', $loginTime) == $today) {
                    $todayWorkingSeconds += $sessionSeconds;
                }
            }
        }

        $totalWorkingHours = round($totalWorkingSeconds / 3600, 2);
        $todayWorkingHours = round($todayWorkingSeconds / 3600, 2);

        return response()->json([
            'logs' => $authLogs,
            'total_working_hours' => $totalWorkingHours,
            'today_working_hours' => $todayWorkingHours,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required',
            'role_id' => 'required|in:1,2,3',
        ] + \App\Services\AttendanceEvidence::RULES);

        $user = Staff::findOrFail($validated['user_id']);

        // Create a new authentication log entry manually
        $authLog = new AuthenticationLog;
        $authLog->authenticatable()->associate($user);
        $authLog->ip_address = $request->ip();
        $authLog->user_agent = $request->userAgent();
        $authLog->login_at = now();
        $authLog->login_successful = true;
        $authLog->save();

        // Also record in the daily attendance register (CRM web panel). Never break the app response.
        try {
            $day = app(StaffAttendanceService::class)->checkIn($user);
            \App\Services\AttendanceEvidence::save($day, $request, 'check_in');
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'message' => 'Login successful',
            'auth_log' => $authLog,
            // 'token' => $token,
            'user' => $user,
        ], 200);
    }

    public function logout(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required',
            'role_id' => 'required|in:1,2,3,4',
        ] + \App\Services\AttendanceEvidence::RULES);

        $user = Staff::findOrFail($validated['user_id']);

        // Find the latest authentication log entry where logout_at is null
        $authLog = AuthenticationLog::forUser($user)
            ->whereNull('logout_at')
            ->orderBy('login_at', 'desc')
            ->first();

        if (! $authLog) {
            return response()->json(['message' => 'No active session found'], 404);
        }

        // Update logout_at
        $authLog->logout_at = now();
        $authLog->save();

        try {
            $day = app(StaffAttendanceService::class)->checkOut($user);
            \App\Services\AttendanceEvidence::save($day, $request, 'check_out');
        } catch (\Throwable $e) {
            report($e);
        }

        // Calculate working hours
        $loginTime = strtotime($authLog->login_at);
        $logoutTime = strtotime($authLog->logout_at);
        $totalHours = ($logoutTime - $loginTime) / 3600;
        $workingHours = round($totalHours, 2);

        return response()->json([
            'message' => 'Logout successful',
            'auth_log' => $authLog,
            'working_hours' => $workingHours,
        ], 200);
    }

    public function serviceRequests(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $serviceRequests = ServiceRequest::with(['customer', 'products.itemCode', 'amcPlan'])
            ->whereHas('activeAssignment', function ($query) use ($request) {
                $query->where('engineer_id', $request->user_id);
            })
            // The job lists ask for completed cases too; other callers only want open work.
            ->when(! $request->boolean('include_completed'), fn ($q) => $q->where('status', '!=', 'completed'))
            ->where('is_engineer_assigned', 'assigned')
            ->orderBy('created_at', 'desc')
            ->get();

        $serviceRequests->each(function (ServiceRequest $serviceRequest) {
            $this->attachCoveredItemMedia($serviceRequest);

            if (! $serviceRequest->amcPlan) {
                return;
            }

            $plan = $serviceRequest->amcPlan;
            $plan->brochure_url = ApiMediaUrl::make($plan->brochure);
            $plan->covered_items_details = CoveredItem::whereIn('id', $plan->covered_items ?? [])
                ->get()
                ->map(function (CoveredItem $item) {
                    $item->image_url = ApiMediaUrl::make($item->image);
                    $item->service_image_url = $item->image_url;

                    return $item;
                })
                ->values();
        });

        return response()->json(['serviceRequests' => $serviceRequests], 200);
    }

    public function serviceRequestDetails(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        if ($refused = $this->refuseUnlessAssigned($request, $id)) {
            return $refused;
        }

        $serviceRequest = ServiceRequest::with([
            'customer',
            'customerAddress',
            'customerCompany',
            'products.itemCode',
            'amcPlan',
        ])->findOrFail($id);

        $this->attachCoveredItemMedia($serviceRequest);

        if ($serviceRequest->amcPlan) {
            $plan = $serviceRequest->amcPlan;
            $plan->brochure_url = ApiMediaUrl::make($plan->brochure);
            $plan->covered_items_details = CoveredItem::whereIn('id', $plan->covered_items ?? [])
                ->get()
                ->map(function (CoveredItem $item) {
                    $item->image_url = ApiMediaUrl::make($item->image);
                    $item->service_image_url = $item->image_url;

                    return $item;
                })
                ->values();
        }

        // Get active assignment
        $activeAssignment = AssignedEngineer::with(['engineer'])
            ->where('service_request_id', $id)
            ->where('status', 'active')
            ->first();

        return response()->json(['serviceRequest' => $serviceRequest, 'activeAssignment' => $activeAssignment], 200);
    }

    public function serviceRequestProductDetails(Request $request, $id, $product_id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        // return response()->json(['success' => false, 'message' => 'Unauthorized.', 'id' => auth()->id()], 401);
        // if ($validated['user_id'] != auth()->guard('staff_api')->id()) {
        //     return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        // }

        if ($refused = $this->refuseUnlessAssigned($request, $id)) {
            return $refused;
        }

        $serviceRequestProduct = ServiceRequestProduct::with(['itemCode'])
            ->where('service_requests_id', $id)
            ->where('id', $product_id)
            ->first();

        return response()->json(['serviceRequestProduct' => $serviceRequestProduct], 200);
    }

    public function acceptServiceRequest(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        $serviceRequest = ServiceRequest::findOrFail($id);

        if ($refused = $this->refuseUnlessAssigned($request, $id)) {
            return $refused;
        }

        // Update service request status to In Progress (status = 3)
        $serviceRequest->status = 'engineer_approved';
        $serviceRequest->save();

        $assignEngineer = AssignedEngineer::where('service_request_id', $id)->where('engineer_id', $validated['user_id'])->where('status', 'active')->latest('id')->first();
        $assignEngineer->is_approved_by_engineer = '1';
        $assignEngineer->engineer_approved_at = now();
        $assignEngineer->save();

        return response()->json(['message' => 'Service request accepted successfully.'], 200);
    }

    public function startDiagnosis(Request $request, $id)
    {
        try {
            $serviceRequest = ServiceRequest::with('customer')->find($id);

            if (! $serviceRequest) {
                return response()->json([
                    'success' => false,
                    'message' => 'Service request not found.',
                ], 404);
            }

            if ($refused = $this->refuseUnlessAssigned($request, $id)) {
                return $refused;
            }

            if ($serviceRequest->status !== 'engineer_approved') {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP can be sent only after Engineer Approval.',
                ], 400);
            }

            if ($serviceRequest->otp && $serviceRequest->otp_expiry && now()->lt($serviceRequest->otp_expiry)) {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP already sent and is still valid. Please wait before retrying.',
                ], 400);
            }

            $otp = rand(1000, 9999);

            $customerPhone = $serviceRequest->customer->phone ?? null;
            if (! $customerPhone) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer phone number is not available.',
                ], 422);
            }

            try {
                $smsResponse = (new Fast2smsService())->sendOtp($customerPhone, (string) $otp);
            } catch (\Exception $smsException) {
                Log::error('OTP SMS provider request failed', [
                    'service_request_id' => $id,
                    'error' => $smsException->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Unable to send OTP SMS. Please try again.',
                ], 502);
            }

            if (! ($smsResponse['success'] ?? false)) {
                Log::warning('OTP SMS was rejected by the provider', [
                    'service_request_id' => $id,
                    'provider_status' => $smsResponse['status'] ?? null,
                    'provider_message' => $smsResponse['message'] ?? null,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'OTP SMS could not be sent. Please try again.',
                ], 502);
            }

            DB::beginTransaction();
            $serviceRequest->otp = $otp;
            $serviceRequest->otp_expiry = now()->addMinutes(5);
            $serviceRequest->save();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'OTP sent successfully by SMS.',
                'data' => [
                    'service_request_id' => $serviceRequest->id,
                    'otp_expiry' => $serviceRequest->otp_expiry,
                    'sms_sent' => true,
                ],
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Start diagnosis OTP failed', [
                'service_request_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to send OTP. Please try again later.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function verifyDiagnosis(Request $request, $id)
    {
        try {
            $request->validate([
                'otp' => 'required|digits:4',
                'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
                'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            ]);

            $serviceRequest = ServiceRequest::find($id);

            if (! $serviceRequest) {
                return response()->json([
                    'success' => false,
                    'message' => 'Service request not found.',
                ], 404);
            }

            if ($refused = $this->refuseUnlessAssigned($request, $id)) {
                return $refused;
            }

            if ($serviceRequest->status !== 'engineer_approved') {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP verification not allowed at this stage.',
                ], 400);
            }
            if (! $serviceRequest->otp || ! $serviceRequest->otp_expiry) {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP not generated for this service request.',
                ], 400);
            }

            if (now()->gt($serviceRequest->otp_expiry)) {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP has expired. Please request a new OTP.',
                ], 400);
            }

            if ($serviceRequest->otp != $request->otp) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid OTP.',
                ], 401);
            }

            DB::beginTransaction();

            $serviceRequest->update([
                'otp' => null,
                'otp_expiry' => null,
                'status' => 'in_progress', // optional, if you want to move workflow forward
            ]);
            $serviceRequest->forceFill([
                'work_started_at' => $serviceRequest->work_started_at ?? now(),
                'start_latitude' => $request->input('latitude'),
                'start_longitude' => $request->input('longitude'),
            ])->save();

            // Update all service request products status from 'approved' to 'in_progress'
            ServiceRequestProduct::where('service_requests_id', $id)
                ->where('status', 'processing')
                ->update(['status' => 'in_progress']);

            $amcScheduleMeeting = AmcScheduleMeeting::where('service_request_id', $id)->where('status', 'scheduled')->first();
            if ($amcScheduleMeeting) {
                $amcScheduleMeeting->status = 'in_progress';
                $amcScheduleMeeting->save();
            }

            DB::commit();

            // 8️⃣ Success response
            return response()->json([
                'success' => true,
                'message' => 'OTP verified successfully. Diagnosis can be started.',
                'data' => [
                    'service_request_id' => $serviceRequest->id,
                    'verified_at' => now(),
                ],
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Validation errors
            return response()->json([
                'success' => false,
                'message' => 'Invalid input.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            // Other unexpected errors
            DB::rollBack();

            Log::error('Verify diagnosis OTP failed', [
                'service_request_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to verify OTP. Please try again later.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function caseTransfer(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
            'engineer_reason' => 'required|string',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        // return response()->json(['message' => 'Case transfer API is working.', 'id' => $id, 'request' => $validated], 200);

        $serviceRequest = ServiceRequest::findOrFail($id);
        if ($refused = $this->refuseUnlessAssigned($request, $id)) {
            return $refused;
        }

        $serviceRequest->is_engineer_assigned = 'not_assigned';
        $serviceRequest->status = 'in_transfer';
        $serviceRequest->save();

        // Create case transfer request
        $caseTransferRequest = CaseTransferRequest::create([
            'transfer_id' => 'CTR-' . date('Ymd') . '-' . random_int(100, 999),
            'service_request_id' => $id,
            'requesting_engineer_id' => $validated['user_id'],
            'engineer_reason' => $validated['engineer_reason'],
        ]);

        if (! $caseTransferRequest) {
            return response()->json(['success' => false, 'message' => 'Failed to create case transfer request.'], 500);
        }

        return response()->json(['message' => 'Case transfer request created successfully.'], 200);
    }

    public function rescheduleServiceRequest(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
            'reschedule_date' => 'required|date|after_or_equal:today',
            'engineer_reason' => 'required|string|max:1000',
        ], ['reschedule_date.after_or_equal' => 'Choose today or a later date.']);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        $serviceRequest = ServiceRequest::findOrFail($id);
        if ($refused = $this->refuseUnlessAssigned($request, $id)) {
            return $refused;
        }

        $serviceRequest->reschedule_date = $validated['reschedule_date'];
        $serviceRequest->save();

        // The reason is shown in the case history (App\Services\CaseHistory).
        activity()->performedOn($serviceRequest)->causedBy(Staff::find($validated['user_id']))->event('rescheduled')
            ->withProperties(['date' => $validated['reschedule_date'], 'reason' => $validated['engineer_reason']])
            ->log('Visit rescheduled by the engineer');

        return response()->json(['message' => 'Service request rescheduled successfully.'], 200);
    }

    // public function diagnosisList1(Request $request, $id, $product_id)
    // {
    //     $validated = Validator::make($request->all(), [
    //         'role_id' => 'required|in:1',
    //         'user_id' => 'required|integer|exists:staff,id',
    //     ]);

    //     if ($validated->fails()) {
    //         return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
    //     }

    //     $validated = $validated->validated();

    //     $serviceRequestProduct = ServiceRequestProduct::with(['itemCode'])
    //         ->where('service_requests_id', $id)
    //         ->where('id', $product_id)
    //         ->first();

    //     $diagnosisList = $serviceRequestProduct->itemCode->diagnosis_list;

    //     return response()->json(['diagnosisList' => $diagnosisList], 200);
    // }

    /**
     * Get diagnosis list with full details for a specific product
     */
    public function diagnosisList(Request $request, $id, $product_id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'engineer') {
            // Verify the service request is assigned to this engineer
            $assignedEngineer = AssignedEngineer::where('service_request_id', $id)
                ->where('engineer_id', $validated['user_id'])
                ->where('status', 'active')
                ->first();

            if (! $assignedEngineer) {
                return response()->json(['success' => false, 'message' => 'Service request not found or not assigned to this engineer.'], 404);
            }

            $serviceRequest = ServiceRequest::find($id);

            // Get the product
            $serviceRequestProduct = ServiceRequestProduct::where('id', $product_id)
                ->where('service_requests_id', $id)
                ->first();

            if (! $serviceRequestProduct) {
                return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
            }

            // Get diagnosis details
            $diagnosisDetails = EngineerDiagnosisDetail::where('service_request_id', $id)
                ->where('service_request_product_id', $product_id)
                ->get();

            if ($diagnosisDetails->isEmpty()) {
                if ($serviceRequest->service_type == 'amc') {
                    // For AMC, if no diagnosis details found, return the diagnosis list from AMC plan instead of item code
                    $amcPlan = $serviceRequest->amcPlan;
                    $diagnosisDetails = [];
                    foreach ($amcPlan?->covered_items ?? [] as $key => $coveredItem) {
                        if ($key > 1) {
                            continue;
                        }
                        $coveredItemDetails = CoveredItem::where('id', $coveredItem)->first();
                        if ($coveredItemDetails) {
                            $diagnosisDetails[] = $coveredItemDetails->diagnosis_list;
                        }
                    }
                } else {
                    $diagnosisDetails = $serviceRequestProduct->itemCode?->diagnosis_list;
                }
                // A device that is not in the service catalogue still needs something to report against.
                $diagnosisDetails = $diagnosisDetails ?: ['General inspection'];

                return response()->json([
                    'service_request' => [
                        'id' => $serviceRequest->id,
                        'request_id' => $serviceRequest->request_id,
                        'status' => $serviceRequest->status,
                    ],
                    'product' => [
                        'id' => $serviceRequestProduct->id,
                        'name' => $serviceRequestProduct->name,
                        'status' => $serviceRequestProduct->status,
                        'status_label' => $this->getStatusLabel($serviceRequestProduct->status),
                    ],
                    'diagnosis' => $diagnosisDetails,
                ], 200);
            }

            $diagnoses = [];
            foreach ($diagnosisDetails as $diagnosis) {
                $diagnosisList = json_decode($diagnosis->diagnosis_list, true);

                // Process each diagnosis item
                $processedList = [];
                if ($diagnosisList && is_array($diagnosisList)) {
                    foreach ($diagnosisList as $item) {
                        $itemStatus = $item['status'] ?? '';
                        $itemData = [
                            'name' => $item['name'] ?? 'N/A',
                            'report' => $item['report'] ?? 'N/A',
                            'status' => $itemStatus,
                            'status_label' => $this->getStatusLabel($itemStatus),
                        ];

                        // If status is stock_in_hand or request_part, add part details
                        if (in_array($itemStatus, ['stock_in_hand', 'request_part', 'used', 'working'])) {
                            $itemData['part_id'] = $item['part_id'] ?? null;
                            if ($itemData['part_id']) {
                                $itemData['quantity'] = $item['quantity'] ?? 1;

                                // Get the part request status from service_request_product_request_parts
                                if (isset($item['part_id'])) {
                                    $partRequest = ServiceRequestProductRequestPart::where('request_id', $id)
                                        ->where('product_id', $product_id)
                                        ->where('part_id', $item['part_id'])
                                        ->first();
                                    $itemData['part_status'] = $partRequest ? $partRequest->status : 'pending';
                                    // Serial numbers the engineer can still choose from, and those already used on this device
                                    $itemData['serials_in_hand'] = $partRequest ? app(\App\Services\Warehouse\EngineerStockService::class)->heldSerials($partRequest)->map->final_serial->all() : [];
                                    $itemData['serials_used'] = \App\Services\Warehouse\PartUsage::forDevice($serviceRequestProduct)
                                        ->filter(fn ($row) => $row['serial'] && (int) $row['part']?->id === (int) $item['part_id'])
                                        ->map(fn ($row) => $row['serial']->final_serial)->values()->all();

                                    // product data
                                    $productData = Product::where('id', $item['part_id'])->first();
                                    if ($productData) {
                                        $data = [
                                            'id' => $productData->id,
                                            'product_name' => $productData->product_name,
                                            'main_product_image' => $productData->main_product_image,
                                            'final_price' => $productData->final_price,
                                        ];
                                    }
                                    $itemData['product_data'] = $productData ? $data : [];
                                }
                            }
                        }

                        $processedList[] = $itemData;
                    }
                }

                $diagnoses[] = [
                    'diagnosis_id' => $diagnosis->id,
                    'assigned_engineer_id' => $diagnosis->assigned_engineer_id,
                    'covered_item_id' => $diagnosis->covered_item_id,
                    'diagnosis_list' => $processedList,
                    'diagnosis_notes' => $diagnosis->diagnosis_notes,
                    'before_photos' => json_decode($diagnosis->before_photos, true),
                    'after_photos' => json_decode($diagnosis->after_photos, true),
                    'diagnosis_videos' => json_decode((string) $diagnosis->diagnosis_videos, true),
                    'completed_at' => $diagnosis->completed_at,
                ];
            }

            return response()->json([
                'service_request' => [
                    'id' => $serviceRequest->id,
                    'request_id' => $serviceRequest->request_id,
                    'status' => $serviceRequest->status,
                ],
                'product' => [
                    'id' => $serviceRequestProduct->id,
                    'name' => $serviceRequestProduct->name,
                    'status' => $serviceRequestProduct->status,
                    'status_label' => $this->getStatusLabel($serviceRequestProduct->status),
                    'work_performed' => $serviceRequestProduct->work_performed,
                    'recommendation_type' => $serviceRequestProduct->recommendation_type,
                    'recommendation' => $serviceRequestProduct->recommendation,
                ],
                'diagnosis' => $diagnoses,
            ], 200);
        }
    }

    /**
     * Helper function to get status label
     */
    private function getStatusLabel($status)
    {
        $labels = [
            'pending' => 'Pending',
            'working' => 'Working',
            'not_working' => 'Not Working',
            'picking' => 'Picking',
            'picked' => 'Picked',
            'stock_in_hand' => 'Stock In Hand',
            'request_part' => 'Request Part',
            'admin_approved' => 'Admin Approved',
            'admin_rejected' => 'Admin Rejected',
            'customer_approved' => 'Customer Approved',
            'customer_rejected' => 'Customer Rejected',
            'warehouse_approved' => 'Warehouse Approved',
            'warehouse_rejected' => 'Warehouse Rejected',
            'diagnosis_completed' => 'Diagnosis Completed',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
        ];

        return $labels[$status] ?? ucfirst($status);
    }

    public function submitDiagnosis(Request $request, $service_request_id, $product_id)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer|exists:staff,id',
            'role_id' => 'required|integer|exists:roles,id',
            'diagnosis_notes' => 'nullable|string|max:10000',
            'work_performed' => 'nullable|string|max:5000',
            'recommendation_type' => 'nullable|required_with:recommendation|in:'.implode(',', array_keys(ServiceRequestProduct::RECOMMENDATIONS)),
            'recommendation' => 'nullable|string|max:2000',
            'estimated_cost' => 'nullable|numeric|min:0',
            'diagnosis_status' => 'nullable|in:completed,pending_approval',
            'before_photos' => 'nullable|array',
            'before_photos.*' => 'nullable|file|mimes:jpeg,jpg,png|max:10240',
            'after_photos' => 'nullable|array',
            'after_photos.*' => 'nullable|file|mimes:jpeg,jpg,png|max:10240',
            // Row 61: diagnosis videos (max 3 clips, 35 MB each)
            'diagnosis_videos' => 'nullable|array|max:3',
            'diagnosis_videos.*' => 'file|mimetypes:video/mp4,video/quicktime,video/webm,video/3gpp,video/x-matroska|max:35840',
            'diagnosis_list' => 'required|array|min:1|max:11', // 10 checks + the earthing check added from the CRM
            'diagnosis_list.*.name' => 'required|string|max:255',
            'diagnosis_list.*.report' => 'nullable|string|max:5000',
            'diagnosis_list.*.status' => 'nullable|in:working,not_working,picking,stock_in_hand,request_part,used',
            'diagnosis_list.*.part_id' => 'required_if:diagnosis_list.*.status,stock_in_hand,request_part|required_if:diagnosis_list.*.part_status,used',
            'diagnosis_list.*.quantity' => 'required_if:diagnosis_list.*.status,stock_in_hand,request_part|required_if:diagnosis_list.*.part_status,used|integer|min:1',
            'diagnosis_list.*.part_status' => 'nullable|in:pending,admin_approved,admin_rejected,customer_approved,customer_rejected,used,picked,delivered',
            'diagnosis_list.*.justification' => 'nullable|string|max:2000',
            // Serial numbers of the units fitted, sent with part_status=used (list, or comma separated)
            'diagnosis_list.*.serials' => 'nullable',
            'diagnosis_list.*.images' => 'nullable|array',
            'diagnosis_list.*.images.*' => 'nullable|file|mimes:jpeg,jpg,png|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($refused = $this->refuseUnlessAssigned($request, $service_request_id)) {
            return $refused;
        }

        if ($refused = $this->refuseClosureWithoutSignoff($request, $service_request_id, $product_id)) {
            return $refused;
        }

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::find($service_request_id);
            $serviceRequestProduct = ServiceRequestProduct::where('service_requests_id', $service_request_id)
                ->find($product_id);

            if (! $serviceRequestProduct) {
                throw new \Exception('Service request product not found.');
            }

            $assignedEngineer = AssignedEngineer::where('service_request_id', $service_request_id)
                ->where('engineer_id', $request->user_id)
                ->where('status', 'active')
                ->first();

            if (! $assignedEngineer) {
                throw new \Exception('Assigned engineer not found.');
            }

            if ($serviceRequest->service_type != 'amc') {
                $coveredItemId = $serviceRequestProduct->item_code_id;
            } else {
                $coveredItemId = null;
            }

            /** ---------------- Upload Photos ---------------- */
            $beforePhotos = [];
            if ($request->hasFile('before_photos')) {
                foreach ($request->file('before_photos') as $k => $photo) {
                    $beforePhotos[$k] = $photo->storeAs(
                        'diagnosis_photos/before',
                        'before_' . time() . "_$k." . $photo->getClientOriginalExtension(),
                        'public'
                    );
                }
            }

            $afterPhotos = [];
            if ($request->hasFile('after_photos')) {
                foreach ($request->file('after_photos') as $k => $photo) {
                    $afterPhotos[$k] = $photo->storeAs(
                        'diagnosis_photos/after',
                        'after_' . time() . "_$k." . $photo->getClientOriginalExtension(),
                        'public'
                    );
                }
            }

            $diagnosisVideos = [];
            foreach ((array) $request->file('diagnosis_videos', []) as $k => $video) {
                $diagnosisVideos[] = $video->storeAs(
                    'diagnosis_photos/videos',
                    'video_' . time() . "_$k." . $video->getClientOriginalExtension(),
                    'public'
                );
            }

            /** ---------------- Process Diagnosis List ---------------- */
            $diagnosisList = $request->diagnosis_list;
            $allWorking = true;
            $hasPicking = false;
            $hasNotWorking = false;
            $hasStockInHand = false;
            $hasRequestPart = false;

            foreach ($diagnosisList as $i => &$diagnosis) {
                if ($diagnosis['status'] === 'picking') {
                    $hasPicking = true;
                    $allWorking = false;
                } elseif ($diagnosis['status'] === 'not_working') {
                    $hasNotWorking = true;
                    $allWorking = false;
                } elseif ($diagnosis['status'] === 'stock_in_hand') {
                    $hasStockInHand = true;
                    $allWorking = false;
                } elseif ($diagnosis['status'] === 'request_part') {
                    $hasRequestPart = true;
                    $allWorking = false;

                    // Feature 1: Create new record in service_request_product_request_parts when status is request_part
                    if (isset($diagnosis['part_id'])) {
                        $existingRequestPart = ServiceRequestProductRequestPart::where('request_id', $service_request_id)
                            ->where('product_id', $product_id)
                            ->where('part_id', $diagnosis['part_id'])
                            ->where('request_type', 'request_part')
                            ->first();

                        if (! $existingRequestPart) {
                            ServiceRequestProductRequestPart::create([
                                'request_id' => $service_request_id,
                                'product_id' => $product_id,
                                'engineer_id' => $assignedEngineer->engineer_id, // Use assigned_engineer id
                                'part_id' => $diagnosis['part_id'],
                                'requested_quantity' => $diagnosis['quantity'] ?? 1,
                                'request_type' => 'request_part',
                                'status' => 'pending',
                                'justification' => $diagnosis['justification'] ?? ($diagnosis['report'] ?? null),
                                'request_photos' => $this->storePartRequestPhotos($request->file("diagnosis_list.{$i}.images", []), $service_request_id) ?: null,
                            ]);
                        }
                    }
                } elseif ($diagnosis['status'] === 'used') {
                    // Part is marked as used - this is like completion
                    $allWorking = false;
                } elseif ($diagnosis['status'] !== 'working') {
                    $allWorking = false;
                }

                // Check if part_status is 'used' and update the request part status
                if (isset($diagnosis['part_id']) && isset($diagnosis['part_status']) && $diagnosis['part_status'] === 'used') {
                    $requestPart = ServiceRequestProductRequestPart::where('request_id', $service_request_id)
                        ->where('product_id', $product_id)
                        ->where('part_id', $diagnosis['part_id'])
                        ->first();

                    $serialCodes = $diagnosis['serials'] ?? [];
                    $serialCodes = is_array($serialCodes)
                        ? array_values(array_unique(array_filter(array_map(fn ($code) => trim((string) $code), $serialCodes))))
                        : \App\Services\Warehouse\Serials::parse($serialCodes);
                    if ($serialCodes && ! $requestPart) {
                        \App\Services\Warehouse\Serials::fail('These serial numbers cannot be recorded: there is no part request for this part on this device.');
                    }

                    if ($requestPart) {
                        $requestPart->usedSerialCodes = $serialCodes;
                        $newUsedQuantity = (int) $requestPart->used_quantity + (int) $diagnosis['quantity'];
                        if ($newUsedQuantity > (int) $requestPart->requested_quantity) {
                            DB::rollBack();

                            return response()->json([
                                'success' => false,
                                'message' => 'Used quantity cannot exceed the remaining requested quantity.',
                            ], 422);
                        }

                        $requestPart->update([
                            'used_quantity' => $newUsedQuantity,
                            'status' => $newUsedQuantity >= (int) $requestPart->requested_quantity
                                ? 'used'
                                : $requestPart->status,
                            'used_at' => now(),
                        ]);
                    }
                }

                if (! empty($diagnosis['images'])) {
                    $imgs = [];
                    foreach ($diagnosis['images'] as $j => $img) {
                        $imgs[] = $img->storeAs(
                            'diagnosis_photos/list',
                            'diag_' . time() . "_{$i}_{$j}." . $img->getClientOriginalExtension(),
                            'public'
                        );
                    }
                    $diagnosis['images'] = $imgs;
                }
            }
            // The name is used again below; a live reference would overwrite the last item.
            unset($diagnosis);

            /** ---------------- FIND EXISTING DIAGNOSIS ---------------- */
            $existingDiagnosis = EngineerDiagnosisDetail::where([
                'service_request_id' => $service_request_id,
                'service_request_product_id' => $serviceRequestProduct->id,
                'assigned_engineer_id' => $assignedEngineer->id,
                'covered_item_id' => $coveredItemId,
            ])->first();

            $payload = [
                'diagnosis_list' => json_encode($existingDiagnosis ? $existingDiagnosis->keepEarthing($diagnosisList) : $diagnosisList),
                'before_photos' => $beforePhotos ? json_encode($beforePhotos) : null,
                'after_photos' => $afterPhotos ? json_encode($afterPhotos) : null,
                'diagnosis_notes' => $request->diagnosis_notes,
                'estimated_cost' => $request->estimated_cost,
                'diagnosis_status' => $request->diagnosis_status ?? 'submitted',
                'completed_at' => now(),
            ];

            if ($diagnosisVideos) {
                // New clips are added to the ones already uploaded for this diagnosis
                $previous = $existingDiagnosis ? (json_decode((string) $existingDiagnosis->diagnosis_videos, true) ?: []) : [];
                $payload['diagnosis_videos'] = json_encode(array_values(array_merge($previous, $diagnosisVideos)));
            }

            /** ---------------- CREATE OR UPDATE ---------------- */
            if ($existingDiagnosis) {
                $existingDiagnosis->update($payload);
                $diagnosis = $existingDiagnosis;
            } else {
                $diagnosis = EngineerDiagnosisDetail::create(array_merge($payload, [
                    'service_request_id' => $service_request_id,
                    'service_request_product_id' => $serviceRequestProduct->id,
                    'assigned_engineer_id' => $assignedEngineer->id,
                    'covered_item_id' => $coveredItemId ?? 1,
                ]));
            }

            /** ---------------- UPDATE PRODUCT STATUS ---------------- */
            // Determine product status based on diagnosis_list
            if ($hasPicking) {
                $productStatus = 'picking';
            } elseif ($hasNotWorking) {
                $productStatus = 'on_hold';
            } elseif ($hasStockInHand) {
                $productStatus = 'stock_in_hand';
            } elseif ($hasRequestPart) {
                $productStatus = 'request_part';
            } elseif ($allWorking) {
                $productStatus = 'diagnosis_completed';
            } else {
                // The status column has no 'diagnosis_submitted'; lines with used parts leave the device in progress
                $productStatus = 'in_progress';
            }

            // Update the service request product status
            $serviceRequestProduct->update(['status' => $productStatus]);

            if ($request->filled('recommendation_type')) {
                $serviceRequestProduct->update([
                    'recommendation_type' => $request->recommendation_type,
                    'recommendation' => $request->recommendation,
                    'recommendation_by' => $assignedEngineer->engineer_id,
                    'recommendation_at' => now(),
                ]);
            }

            if ($request->filled('work_performed')) {
                $serviceRequestProduct->update([
                    'work_performed' => $request->work_performed,
                    'work_performed_by' => $assignedEngineer->engineer_id,
                    'work_performed_at' => now(),
                ]);
            }

            /** ---------------- UPDATE SERVICE REQUEST STATUS BASED ON ALL PRODUCTS ---------------- */
            // Get all products for this service request
            $allProducts = ServiceRequestProduct::where('service_requests_id', $service_request_id)->get();

            // Check if all products are diagnosis_completed
            $allCompleted = $allProducts->every(function ($product) {
                return $product->status === 'diagnosis_completed';
            });

            // Check if any product has picking status
            $anyPicking = $allProducts->contains(function ($product) {
                return $product->status === 'picking';
            });

            // Check if any product has on_hold status
            $anyOnHold = $allProducts->contains(function ($product) {
                return $product->status === 'on_hold';
            });

            // Update service request status based on product statuses
            $newServiceStatus = null;
            if ($allCompleted) {
                $newServiceStatus = 'completed';
            } elseif ($anyPicking) {
                $newServiceStatus = 'picking';
            } elseif ($anyOnHold) {
                $newServiceStatus = 'in_progress';
            }

            if ($newServiceStatus) {
                ServiceRequest::where('id', $service_request_id)
                    ->update(['status' => $newServiceStatus]);
                if ($newServiceStatus === 'completed') {
                    ServiceRequest::whereKey($service_request_id)->whereNull('work_completed_at')->update(['work_completed_at' => now()]);
                    $amcScheduleMeeting = AmcScheduleMeeting::where('service_request_id', $service_request_id)->where('status', 'in_progress')->first();
                    if ($amcScheduleMeeting) {
                        $amcScheduleMeeting->status = 'completed';
                        $amcScheduleMeeting->save();
                    }

                    // Generate invoice for the service request quotation
                    $invoiceDate = now();
                    $dueDate = $invoiceDate->copy()->addDays(7);

                    // Bring the bill up to date (same rules as everywhere else: repair estimates,
                    // parts billed separately, quantities), then turn it into an invoice.
                    $quotation = app(\App\Services\ServiceBillService::class)->sync((int) $service_request_id);
                    if ($quotation && ! $quotation->invoice_date) {
                        $quotation->update([
                            'invoice_number' => 'SRQ-'.date('Ymd').'-'.str_pad((string) $service_request_id, 4, '0', STR_PAD_LEFT),
                            'invoice_date' => $invoiceDate,
                            'due_date' => $dueDate,
                        ]);
                    }
                    $invoiceNumber = $quotation?->invoice_number;

                    // Generate PDF
                    // $pdf = PDF::loadView('crm.invoice.service-request-invoice-pdf', compact('quotation'));
                    // $pdfPath = 'invoices/service-request/' . $invoiceNumber . '.pdf';
                    // Storage::disk('public')->put($pdfPath, $pdf->output());

                    // // Update quotation with PDF path
                    // $quotation->update(['invoice_pdf' => $pdfPath]);
                }
            }

            /** ---------------- CREATE PICKUP RECORD IF STATUS IS PICKING ---------------- */
            if ($productStatus === 'picking') {
                // Get the active assignment for this service request
                $activeAssignment = AssignedEngineer::where('service_request_id', $service_request_id)
                    ->where('status', 'active')
                    ->first();

                if ($activeAssignment) {
                    // Check if pickup record already exists for this product
                    $existingPickup = ServiceRequestProductPickup::where('request_id', $service_request_id)
                        ->where('product_id', $serviceRequestProduct->id)
                        ->first();

                    if (! $existingPickup) {
                        // Extract reason from diagnosis list
                        $reason = '';
                        if (! empty($diagnosisList)) {
                            $reasonParts = [];
                            foreach ($diagnosisList as $item) {
                                if (isset($item['status']) && $item['status'] === 'picking') {
                                    $reasonParts[] = ($item['name'] ?? '') . ': ' . ($item['report'] ?? '');
                                }
                            }
                            $reason = implode('; ', $reasonParts);
                        }

                        ServiceRequestProductPickup::create([
                            'request_id' => $service_request_id,
                            'product_id' => $serviceRequestProduct->id,
                            'engineer_id' => $activeAssignment->id,
                            'reason' => $reason,
                            'assigned_person_type' => null,
                            'assigned_person_id' => null,
                            'status' => 'pending',
                        ]);
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Diagnosis saved successfully',
                'data' => [
                    'diagnosis_id' => $diagnosis->id,
                    'product_status' => $productStatus,
                    'service_request_status' => $newServiceStatus ?? 'unchanged',
                    'invoice_generated' => ($newServiceStatus === 'completed') ? true : false,
                    'invoice_number' => ($newServiceStatus === 'completed' && isset($invoiceNumber)) ? $invoiceNumber : null,
                ]
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Diagnosis submit failed', [
                'service_request_id' => $service_request_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function stockInHand(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        // $stockInHandProducts = StockInHand::with(['products'])->where('engineer_id', $validated['user_id'])->get();
        $stockInHandProducts = StockInHandProduct::with(['product', 'stockInHand'])
            ->whereHas('stockInHand', fn ($q) => $q->where('engineer_id', $validated['user_id']))
            ->get();

        if (! $stockInHandProducts) {
            return response()->json(['success' => false, 'message' => 'No stock in hand products found.'], 404);
        }

        return response()->json(['stockInHandProducts' => $stockInHandProducts], 200);
    }

    public function requestPart(Request $request, $id, $product_id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
            'part_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        // Rows 90 / 91: a part request must say why the part is needed; photos of the fault are optional.
        $extra = Validator::make($request->all(), [
            'justification' => 'required|string|min:10|max:2000',
            'required_date' => 'nullable|date|after_or_equal:today',
            'photos' => 'nullable|array|max:5',
            'photos.*' => 'image|max:8192',
        ]);
        if ($extra->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $extra->errors()], 422);
        }

        $case = ServiceRequest::find($id);
        $device = ServiceRequestProduct::where('service_requests_id', $id)->find($product_id);
        if (! $case || ! $device) {
            return response()->json(['success' => false, 'message' => 'Service request or product not found.'], 404);
        }
        $assigned = AssignedEngineer::where('service_request_id', $id)->where('engineer_id', $validated['user_id'])->where('status', 'active')->exists();
        if (! $assigned) {
            return response()->json(['success' => false, 'message' => 'You are not the engineer assigned to this service request.'], 403);
        }
        if (in_array($case->status, ['completed', 'closed', 'cancelled'], true)) {
            return response()->json(['success' => false, 'message' => 'Parts cannot be requested on a '.$case->status.' case.'], 422);
        }
        $open = ServiceRequestProductRequestPart::where('request_id', $id)->where('product_id', $product_id)->where('part_id', $validated['part_id'])
            ->whereNotIn('status', ['admin_rejected', 'customer_rejected', 'warehouse_rejected', 'cancelled', 'used', 'delivered'])->first();
        if ($open) {
            return response()->json(['success' => false, 'message' => 'This part is already requested for this device (request #'.$open->id.', status '.$open->status.').'], 409);
        }

        $part = ServiceRequestProductRequestPart::create([
            'request_id' => $id,
            'product_id' => $product_id,
            'engineer_id' => $validated['user_id'],
            'part_id' => $validated['part_id'],
            'requested_quantity' => $validated['quantity'],
            'request_type' => 'request_part',
            'status' => 'pending',
            'justification' => $request->input('justification'),
            'required_date' => $request->input('required_date'),
            'request_photos' => $this->storePartRequestPhotos($request->file('photos', []), $id) ?: null,
        ]);

        $partName = \App\Models\Product::whereKey($validated['part_id'])->value('product_name');
        \App\Services\StaffAlert::send(
            'Part requested',
            "{$validated['quantity']} × {$partName} requested for {$case->request_id}: ".\Illuminate\Support\Str::limit($part->justification, 80),
            'spare_parts', 'spare-parts-requests.view', [$part->id]
        );

        return response()->json([
            'success' => true,
            'message' => 'Part request sent for approval.',
            'data' => [
                'id' => $part->id,
                'status' => $part->status,
                'justification' => $part->justification,
                'request_photos' => collect($part->request_photos ?? [])->map(fn ($p) => \App\Support\ApiMediaUrl::make($p))->values(),
            ],
        ], 201);
    }

    private function storePartRequestPhotos(array $files, $caseId): array
    {
        $paths = [];
        foreach ($files as $k => $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile) {
                $paths[] = $file->storeAs('diagnosis_photos/part-requests', "part_{$caseId}_".time()."_{$k}.".$file->getClientOriginalExtension(), 'public');
            }
        }

        return $paths;
    }








    // Field Issues Section
    public function fieldIssuesList(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]); 

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        $fieldIssues = FieldIssue::where('field_executive_id', $validated['user_id'])->get();

        if($fieldIssues) {
            return response()->json(['fieldIssues' => $fieldIssues], 200);
        }

        return response()->json(['success' => false, 'message' => 'No field issues found.'], 404);
    }

    public function fieldIssueView(Request $request, $id) {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
        ]); 

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }
        
        $fieldIssue = FieldIssue::where('field_executive_id', $request->user_id)->find($id);

        if($fieldIssue) {
            return response()->json(['fieldIssue' => $fieldIssue], 200);
        }

        return response()->json(['success' => false, 'message' => 'Field issue not found.'], 404);
    }

    public function fieldIssueStore(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:1',
            'user_id' => 'required|integer|exists:staff,id',
            'service_request_id' => 'required|integer|exists:service_requests,id',
            'service_request_product_id' => 'required|integer|exists:service_request_products,id',
            'issue_type' => 'required|string',
            'issue_description' => 'nullable|string',
            'priority' => 'nullable|string',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        $fieldIssue = FieldIssue::create([
            'issue_id' => uniqid(),
            'field_executive_id' => $validated['user_id'],
            'service_request_id' => $validated['service_request_id'],
            'service_request_product_id' => $validated['service_request_product_id'],
            'issue_type' => $validated['issue_type'],
            'issue_description' => $validated['issue_description'] ?? '',
            'priority' => $validated['priority'] ?? 'low',
            'status' => 'pending',
        ]);

        if ($fieldIssue) {
            return response()->json(['success' => true, 'message' => 'Field issue created successfully.']);
        }

        return response()->json(['success' => false, 'message' => 'Failed to create field issue.'], 500);
    }
}
