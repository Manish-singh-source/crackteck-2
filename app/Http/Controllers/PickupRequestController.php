<?php

namespace App\Http\Controllers;

use App\Helpers\StatusUpdateHelper;
use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\DeliveryMan;
use App\Models\Engineer;
use App\Models\EngineerDiagnosisDetail;
use App\Models\SalesPerson;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Services\Fast2smsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PickupRequestController extends Controller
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
     * Helper method to get user model by role
     */
    // protected function getUserByRole($roleName, $userId)
    // {
    //     return match ($roleName) {
    //         'engineer' => Engineer::find($userId),
    //         'delivery_man' => DeliveryMan::find($userId),
    //         'sales_person' => SalesPerson::find($userId),
    //         'customers' => Customer::find($userId),
    //         default => null,
    //     };
    // }

    /**
     * (1) Get pickup requests based on user_id and role
     * Check if user is delivery man or engineer and return their assigned pickup requests
     */
    public function getPickupRequests(Request $request)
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

        // Get pickup requests assigned to this user based on role
        $pickupRequests = ServiceRequestProductPickup::with([
            'serviceRequest',
            'serviceRequest.addressDetail',
            'serviceRequestProduct',
            'serviceRequestProduct.requestedParts.product',
            'serviceRequestProduct.requestedParts.product.brand',
            'serviceRequest.customer',
        ])
            ->where('assigned_person_type', $roleName)
            ->where('assigned_person_id', $request->user_id)
            ->when($request->filled('status'), function ($query) use ($request) {
                return $query->where('status', $request->status);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        // Format the response to include product details with warehouse_id
        $formattedPickupRequests = $pickupRequests->map(function ($pickup) {
            $productDetails = null;
            $warehouseDetails = null;

            if ($pickup->serviceRequestProduct && $pickup->serviceRequestProduct->requestedParts->isNotEmpty()) {
                $requestedPart = $pickup->serviceRequestProduct->requestedParts->first();
                if ($requestedPart && $requestedPart->product) {
                    $productDetails = [
                        'part_id' => $requestedPart->part_id,
                        'product_name' => $requestedPart->product->product_name,
                        'sku' => $requestedPart->product->sku,
                        'model_no' => $requestedPart->product->model_no,
                        'brand_id' => $requestedPart->product->brand_id,
                        'brand_name' => $requestedPart->product->brand?->name,
                        'warehouse_id' => $requestedPart->product->warehouse_id,
                    ];

                    // Get warehouse details if warehouse_id exists
                    if ($requestedPart->product->warehouse_id) {
                        $warehouse = Warehouse::find($requestedPart->product->warehouse_id);
                        if ($warehouse) {
                            $warehouseDetails = [
                                'id' => $warehouse->id,
                                'name' => $warehouse->name,
                                'address' => $warehouse->address1 ?? $warehouse->address2 ?? null,
                                'city' => $warehouse->city ?? null,
                                'state' => $warehouse->state ?? null,
                            ];
                        }
                    }
                }
            }

            // If no warehouse details found, get the primary/default warehouse
            if (!$warehouseDetails) {
                $primaryWarehouse = Warehouse::where('default_warehouse', 'yes')->first();
                if ($primaryWarehouse) {
                    $warehouseDetails = [
                        'id' => $primaryWarehouse->id,
                        'name' => $primaryWarehouse->name,
                        'address' => $primaryWarehouse->address1 ?? $primaryWarehouse->address2 ?? null,
                        'city' => $primaryWarehouse->city ?? null,
                        'state' => $primaryWarehouse->state ?? null,
                        'is_primary' => true,
                    ];
                }
            }

            $customerAddress = null;
            if ($pickup->serviceRequest && $pickup->serviceRequest->customer_address_id) {
                $address = CustomerAddressDetail::find($pickup->serviceRequest->customer_address_id);
                if ($address) {
                    $customerAddress = [
                        'id' => $address->id,
                        'address1' => $address->address1,
                        'address2' => $address->address2,
                        'city' => $address->city,
                        'state' => $address->state,
                        'country' => $address->country,
                        'pincode' => $address->pincode,
                        'branch_name' => $address->branch_name,
                    ];
                }
            }

            return [
                'id' => $pickup->id,
                'request_id' => $pickup->request_id,
                'product_id' => $pickup->product_id,
                'status' => $pickup->status,
                'created_at' => $pickup->created_at,
                'updated_at' => $pickup->updated_at,
                'product_details' => $productDetails,
                'warehouse_details' => $warehouseDetails,
                'customer_address' => $customerAddress,
                'service_request' => $pickup->serviceRequest ? [
                    'id' => $pickup->serviceRequest->id,
                    'request_id' => $pickup->serviceRequest->request_id,
                    'service_type' => $pickup->serviceRequest->service_type,
                    'customer_address_id' => $pickup->serviceRequest->customer_address_id,
                    'status' => $pickup->serviceRequest->status,
                ] : null,
                'service_request_product' => $pickup->serviceRequestProduct ? [
                    'id' => $pickup->serviceRequestProduct->id,
                    'name' => $pickup->serviceRequestProduct->name,
                    'model_no' => $pickup->serviceRequestProduct->model_no,
                ] : null,
                'customer' => $pickup->serviceRequest?->customer ? [
                    'id' => $pickup->serviceRequest->customer->id,
                    'name' => $pickup->serviceRequest->customer->first_name . ' ' . $pickup->serviceRequest->customer->last_name,
                    'phone' => $pickup->serviceRequest->customer->phone,
                    'email' => $pickup->serviceRequest->customer->email,
                ] : null,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Pickup requests retrieved successfully.',
            'pickup_requests' => $formattedPickupRequests,
            'user' => [
                'id' => $user->id,
                'name' => $user->name ?? $user->first_name,
                'role' => $roleName,
            ],
        ], 200);
    }

    /**
     * (2) Get particular pickup request details with product information
     */
    public function getPickupRequestDetails(Request $request, $id)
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

        // Find the pickup request
        $pickupRequest = ServiceRequestProductPickup::with([
            'serviceRequest',
            'serviceRequest.addressDetail',
            'serviceRequestProduct',
            'serviceRequestProduct.requestedParts.product',
            'serviceRequestProduct.requestedParts.product.brand',
            'serviceRequest.customer',
            'assignedPerson',
        ])->find($id);

        if (! $pickupRequest) {
            return response()->json(['success' => false, 'message' => 'Pickup request not found.'], 404);
        }

        // Verify the user has access to this pickup request
        if (
            $pickupRequest->assigned_person_type !== $roleName ||
            $pickupRequest->assigned_person_id != $request->user_id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this pickup request.',
            ], 403);
        }

        // Format the response to include product details with warehouse_id
        $productDetails = null;
        $warehouseDetails = null;

        if ($pickupRequest->serviceRequestProduct && $pickupRequest->serviceRequestProduct->requestedParts->isNotEmpty()) {
            $requestedPart = $pickupRequest->serviceRequestProduct->requestedParts->first();
            if ($requestedPart && $requestedPart->product) {
                $productDetails = [
                    'part_id' => $requestedPart->part_id,
                    'product_name' => $requestedPart->product->product_name,
                    'sku' => $requestedPart->product->sku,
                    'model_no' => $requestedPart->product->model_no,
                    'brand_id' => $requestedPart->product->brand_id,
                    'brand_name' => $requestedPart->product->brand?->name,
                    'warehouse_id' => $requestedPart->product->warehouse_id,
                    'mac_address' => $requestedPart->product->mac_address,
                ];

                // Get warehouse details if warehouse_id exists
                if ($requestedPart->product->warehouse_id) {
                    $warehouse = Warehouse::find($requestedPart->product->warehouse_id);
                    if ($warehouse) {
                        $warehouseDetails = [
                            'id' => $warehouse->id,
                            'name' => $warehouse->name,
                            'address' => $warehouse->address1 ?? $warehouse->address2 ?? null,
                            'city' => $warehouse->city ?? null,
                            'state' => $warehouse->state ?? null,
                        ];
                    }
                }
            }
        }

        // If no warehouse details found, get the primary/default warehouse
        if (!$warehouseDetails) {
            $primaryWarehouse = Warehouse::where('default_warehouse', 'yes')->first();
            if ($primaryWarehouse) {
                $warehouseDetails = [
                    'id' => $primaryWarehouse->id,
                    'name' => $primaryWarehouse->name,
                    'address' => $primaryWarehouse->address1 ?? $primaryWarehouse->address2 ?? null,
                    'city' => $primaryWarehouse->city ?? null,
                    'state' => $primaryWarehouse->state ?? null,
                    'is_primary' => true,
                ];
            }
        }

        $customerAddress = null;
        if ($pickupRequest->serviceRequest && $pickupRequest->serviceRequest->customer_address_id) {
            $address = CustomerAddressDetail::find($pickupRequest->serviceRequest->customer_address_id);
            if ($address) {
                $customerAddress = [
                    'id' => $address->id,
                    'address1' => $address->address1,
                    'address2' => $address->address2,
                    'city' => $address->city,
                    'state' => $address->state,
                    'country' => $address->country,
                    'pincode' => $address->pincode,
                    'branch_name' => $address->branch_name,
                ];
            }
        }

        $formattedPickupRequest = [
            'id' => $pickupRequest->id,
            'request_id' => $pickupRequest->request_id,
            'product_id' => $pickupRequest->product_id,
            'engineer_id' => $pickupRequest->engineer_id,
            'reason' => $pickupRequest->reason,
            'assigned_person_type' => $pickupRequest->assigned_person_type,
            'assigned_person_id' => $pickupRequest->assigned_person_id,
            'status' => $pickupRequest->status,
            'otp' => null, // sent to the customer only
            'otp_expiry' => $pickupRequest->otp_expiry,
            'created_at' => $pickupRequest->created_at,
            'updated_at' => $pickupRequest->updated_at,
            'assigned_at' => $pickupRequest->assigned_at,
            'approved_at' => $pickupRequest->approved_at,
            'picked_at' => $pickupRequest->picked_at,
            'product_details' => $productDetails,
            'warehouse_details' => $warehouseDetails,
            'customer_address' => $customerAddress,
            'service_request' => $pickupRequest->serviceRequest ? [
                'id' => $pickupRequest->serviceRequest->id,
                'request_id' => $pickupRequest->serviceRequest->request_id,
                'service_type' => $pickupRequest->serviceRequest->service_type,
                'customer_id' => $pickupRequest->serviceRequest->customer_id,
                'customer_address_id' => $pickupRequest->serviceRequest->customer_address_id,
                'request_date' => $pickupRequest->serviceRequest->request_date,
                'visit_date' => $pickupRequest->serviceRequest->visit_date,
                'status' => $pickupRequest->serviceRequest->status,
            ] : null,
            'service_request_product' => $pickupRequest->serviceRequestProduct ? [
                'id' => $pickupRequest->serviceRequestProduct->id,
                'name' => $pickupRequest->serviceRequestProduct->name,
                'type' => $pickupRequest->serviceRequestProduct->type,
                'model_no' => $pickupRequest->serviceRequestProduct->model_no,
                'sku' => $pickupRequest->serviceRequestProduct->sku,
                'brand' => $pickupRequest->serviceRequestProduct->brand,
                'mac_address' => $pickupRequest->serviceRequestProduct->mac_address,
            ] : null,
            'customer' => $pickupRequest->serviceRequest?->customer ? [
                'id' => $pickupRequest->serviceRequest->customer->id,
                'first_name' => $pickupRequest->serviceRequest->customer->first_name,
                'last_name' => $pickupRequest->serviceRequest->customer->last_name,
                'name' => $pickupRequest->serviceRequest->customer->first_name . ' ' . $pickupRequest->serviceRequest->customer->last_name,
                'phone' => $pickupRequest->serviceRequest->customer->phone,
                'email' => $pickupRequest->serviceRequest->customer->email,
            ] : null,
            'assigned_person' => $pickupRequest->assignedPerson ? [
                'id' => $pickupRequest->assignedPerson->id,
                'name' => $pickupRequest->assignedPerson->name ?? $pickupRequest->assignedPerson->first_name,
            ] : null,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Pickup request details retrieved successfully.',
            'pickup_request' => $formattedPickupRequest,
        ], 200);
    }

    /**
     * (3) Accept pickup request - change status to 'approved' for all products in same service
     */
    public function acceptPickupRequest(Request $request, $id)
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

        // Find the pickup request
        $pickupRequest = ServiceRequestProductPickup::find($id);

        if (! $pickupRequest) {
            return response()->json(['success' => false, 'message' => 'Pickup request not found.'], 404);
        }

        // Verify the user has access to this pickup request
        if (
            $pickupRequest->assigned_person_type !== $roleName ||
            $pickupRequest->assigned_person_id != $request->user_id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this pickup request.',
            ], 403);
        }

        // Only a pickup that has been assigned (after admin and customer approval) can be accepted
        if ($pickupRequest->status !== 'assigned') {
            return response()->json([
                'success' => false,
                'message' => $pickupRequest->status === 'approved'
                    ? 'Pickup request is already approved.'
                    : 'Only an assigned pickup request can be accepted. Current status: '.$pickupRequest->status,
            ], 400);
        }

        DB::beginTransaction();
        try {
            // Get the service_request_id from this pickup request
            $serviceRequestId = $pickupRequest->request_id;

            // Accept the other products of this case that are assigned to the same person
            $updatedCount = ServiceRequestProductPickup::where('request_id', $serviceRequestId)
                ->where('status', 'assigned')
                ->where('assigned_person_type', $roleName)
                ->where('assigned_person_id', $request->user_id)
                ->update([
                    'status' => 'approved',
                    'approved_at' => now(),
                ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pickup request accepted successfully. All products for this service have been approved.',
                'approved_count' => $updatedCount,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error accepting pickup request: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while accepting the pickup request.',
            ], 500);
        }
    }

    /**
     * (4) Send OTP for pickup - generate OTP with 5 min expiry
     */
    public function sendPickupOtp(Request $request, $id)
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

        // Find the pickup request
        $pickupRequest = ServiceRequestProductPickup::with(['serviceRequest.customer'])->find($id);

        if (! $pickupRequest) {
            return response()->json(['success' => false, 'message' => 'Pickup request not found.'], 404);
        }

        // Verify the user has access to this pickup request
        if (
            $pickupRequest->assigned_person_type !== $roleName ||
            $pickupRequest->assigned_person_id != $request->user_id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this pickup request.',
            ], 403);
        }

        // Check if status is approved
        if ($pickupRequest->status !== 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'Pickup request must be approved before sending OTP.',
            ], 400);
        }

        try {
            // Check if OTP already sent and still valid
            if ($pickupRequest->otp && $pickupRequest->otp_expiry && now()->lt($pickupRequest->otp_expiry)) {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP already sent and is still valid. Please wait before retrying.',
                ], 400);
            }

            // Generate 4-digit OTP
            $otp = rand(1000, 9999);

            // Get customer phone number for SMS
            $customer = $pickupRequest->serviceRequest->customer;
            $customerPhone = $customer->phone ?? null;
            $smsSent = false;

            if ($customerPhone) {
                try {
                    $smsService = new Fast2smsService();
                    $smsResponse = $smsService->sendOtp($customerPhone, $otp);
                    $smsSent = $smsResponse['success'] ?? false;

                    Log::info('Pickup OTP SMS sent to customer', [
                        'pickup_id' => $id,
                        'customer_phone' => $customerPhone,
                        'sms_success' => $smsSent,
                    ]);
                } catch (\Exception $smsException) {
                    Log::error('Failed to send pickup OTP SMS', [
                        'pickup_id' => $id,
                        'error' => $smsException->getMessage(),
                    ]);
                }
            }

            // The code is useless if the customer never receives it (developers may read it locally)
            $exposeOtp = app()->environment('local', 'testing');

            if (! $smsSent && ! $exposeOtp) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not send the OTP to the customer. Please try again.',
                ], 502);
            }

            Cache::forget("pickup-otp-attempts:{$pickupRequest->id}");

            // Update pickup request with OTP and expiry (5 minutes)
            $pickupRequest->update([
                'otp' => $otp,
                'otp_expiry' => now()->addMinutes(5),
            ]);

            return response()->json(array_merge($exposeOtp ? ['otp' => $otp] : [], [
                'success' => true,
                'message' => 'OTP sent successfully.',
                'otp_expiry' => $pickupRequest->otp_expiry,
                'sms_sent' => $smsSent,
                'customer_phone' => $customerPhone,
                'otp_expires_in_seconds' => 300,
            ]), 200);
        } catch (\Exception $e) {
            Log::error('Error sending pickup OTP: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while sending OTP.',
            ], 500);
        }
    }

    /**
     * (5) Verify OTP and change status to 'picked'
     */
    public function verifyPickupOtp(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
            'otp' => 'required|digits:4',
            // Row 75: photos of the device as collected, its condition and accessories taken
            'pickup_photos' => 'nullable|array|max:6',
            'pickup_photos.*' => 'image|max:8192',
            'condition_notes' => 'nullable|string|max:2000',
            'accessories' => 'nullable|string|max:1000',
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

        // Find the pickup request
        $pickupRequest = ServiceRequestProductPickup::find($id);

        if (! $pickupRequest) {
            return response()->json(['success' => false, 'message' => 'Pickup request not found.'], 404);
        }

        // Verify the user has access to this pickup request
        if (
            $pickupRequest->assigned_person_type !== $roleName ||
            $pickupRequest->assigned_person_id != $request->user_id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this pickup request.',
            ], 403);
        }

        if ($pickupRequest->status !== 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'This pickup is not awaiting OTP verification. Current status: '.$pickupRequest->status,
            ], 400);
        }

        // Check if OTP matches; five wrong tries cancel the code
        if (! $pickupRequest->otp || ! hash_equals((string) $pickupRequest->otp, (string) $request->otp)) {
            $key = "pickup-otp-attempts:{$pickupRequest->id}";
            Cache::add($key, 0, now()->addMinutes(10));

            if ($pickupRequest->otp && Cache::increment($key) >= 5) {
                $pickupRequest->update(['otp' => null, 'otp_expiry' => null]);
                Cache::forget($key);

                return response()->json([
                    'success' => false,
                    'message' => 'Too many wrong attempts. Please request a new OTP.',
                ], 429);
            }

            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP.',
            ], 400);
        }

        // Check if OTP has expired
        if (now()->gt($pickupRequest->otp_expiry)) {
            return response()->json([
                'success' => false,
                'message' => 'OTP has expired. Please request a new OTP.',
            ], 400);
        }

        DB::beginTransaction();
        try {
            // Clear OTP and expiry, update status to 'picked'
            $pickupRequest->update([
                'otp' => null,
                'otp_expiry' => null,
                'status' => 'picked',
                'picked_at' => now(),
            ]);

            $photos = [];
            foreach ((array) $request->file('pickup_photos', []) as $k => $photo) {
                $photos[] = $photo->storeAs('service-request-images/pickups', "pickup_{$pickupRequest->request_id}_".time()."_{$k}.".$photo->getClientOriginalExtension(), 'public');
            }
            if ($photos || $request->filled('condition_notes') || $request->filled('accessories')) {
                $pickupRequest->update([
                    'pickup_photos' => array_merge($pickupRequest->pickup_photos ?? [], $photos) ?: null,
                    'condition_notes' => $request->input('condition_notes', $pickupRequest->condition_notes),
                    'accessories' => $request->input('accessories', $pickupRequest->accessories),
                ]);
            }

            // Check and update service request status based on return/pickup/product conditions
            StatusUpdateHelper::checkAllStatusConditions($pickupRequest->request_id);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'OTP verified successfully. Pickup status updated to picked.',
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error verifying pickup OTP: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while verifying OTP.',
            ], 500);
        }
    }

    /**
     * Web-based index method (existing)
     */
    /**
     * Pickup tracking board: every pickup grouped by workflow stage, with time spent in the
     * current stage, a "stuck" flag, and quick actions that call the existing pickup endpoints.
     */
    public function index()
    {
        $stages = self::stages();
        $stage = request()->input('stage', request()->input('status', 'active')); // "status" kept for old links
        $search = trim((string) request()->input('search'));
        $stuckOnly = request()->boolean('stuck');
        $stuckHours = (int) config('service_sla.pickup_stuck_hours', 24);

        $all = ServiceRequestProductPickup::with([
            'serviceRequestProduct',
            'serviceRequest.customer',
            'assignedPerson',
            'assignedEngineer.engineer',
        ])->whereHas('serviceRequest')->orderBy('created_at', 'desc')->get();

        // Stage, time in stage and stuck flag for each pickup.
        $all->each(function ($p) use ($stages, $stuckHours) {
            $meta = $stages[$p->status] ?? ['label' => ucfirst((string) $p->status), 'field' => 'updated_at', 'open' => false, 'action' => null];
            $since = $p->{$meta['field']} ?? $p->updated_at ?? $p->created_at;
            $p->stage_since = $since ? \Carbon\Carbon::parse($since) : null;
            $p->stage_hours = $p->stage_since ? (int) $p->stage_since->diffInHours(now()) : 0;
            $p->is_open = $meta['open'];
            $p->is_stuck = $meta['open'] && $p->stage_hours >= $stuckHours;
            $p->next_action = $meta['action'];
        });

        $counts = $all->countBy('status');
        $summary = [
            'active' => $all->where('is_open', true)->count(),
            'needs_action' => $all->whereNotNull('next_action')->count(),
            'stuck' => $all->where('is_stuck', true)->count(),
        ];

        $pickups = $all
            ->when($stage === 'active', fn ($c) => $c->where('is_open', true))
            ->when($stage === 'needs_action', fn ($c) => $c->whereNotNull('next_action'))
            ->when(isset($stages[$stage]), fn ($c) => $c->where('status', $stage))
            ->when($stuckOnly, fn ($c) => $c->where('is_stuck', true))
            ->when($search !== '', fn ($c) => $c->filter(function ($p) use ($search) {
                $hay = strtolower(implode(' ', [
                    $p->serviceRequest->request_id ?? '',
                    $p->serviceRequest->customer->first_name ?? '', $p->serviceRequest->customer->last_name ?? '',
                    $p->serviceRequest->customer->phone ?? '',
                    $p->serviceRequestProduct->name ?? '', $p->serviceRequestProduct->model_no ?? '',
                    $p->assignedPerson->first_name ?? '', $p->assignedPerson->last_name ?? '',
                ]));

                return str_contains($hay, strtolower($search));
            }))
            ->values();

        $people = Staff::whereIn('staff_role', ['delivery_man', 'engineer'])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active'))
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'staff_role']);

        return view('/crm/pickup-requests/index', compact('pickups', 'stages', 'stage', 'counts', 'summary', 'search', 'stuckOnly', 'stuckHours', 'people'));
    }

    /**
     * Pickup workflow stages: label, the timestamp column set when the stage starts,
     * whether the pickup is still in progress, and the admin action it is waiting for (if any).
     */
    public static function stages(): array
    {
        return [
            'pending' => ['label' => 'Awaiting Admin Approval', 'field' => 'created_at', 'open' => true, 'action' => 'approve', 'color' => 'warning'],
            'admin_approved' => ['label' => 'Awaiting Customer Approval', 'field' => 'admin_approved_at', 'open' => true, 'action' => null, 'color' => 'info'],
            'customer_rejected' => ['label' => 'Customer Rejected', 'field' => 'customer_rejected_at', 'open' => true, 'action' => 'review', 'color' => 'danger'],
            'customer_approved' => ['label' => 'Ready to Assign', 'field' => 'customer_approved_at', 'open' => true, 'action' => 'assign', 'color' => 'primary'],
            'assigned' => ['label' => 'Assigned, Awaiting Pickup', 'field' => 'assigned_at', 'open' => true, 'action' => null, 'color' => 'info'],
            'approved' => ['label' => 'Approved by Pickup Person', 'field' => 'approved_at', 'open' => true, 'action' => null, 'color' => 'info'],
            'picked' => ['label' => 'Picked, In Transit', 'field' => 'picked_at', 'open' => true, 'action' => 'receive', 'color' => 'primary'],
            'received' => ['label' => 'Received at Service Centre', 'field' => 'received_at', 'open' => false, 'action' => null, 'color' => 'success'],
            'returned' => ['label' => 'Returned', 'field' => 'returned_at', 'open' => false, 'action' => null, 'color' => 'secondary'],
            'completed' => ['label' => 'Completed', 'field' => 'updated_at', 'open' => false, 'action' => null, 'color' => 'success'],
            'cancelled' => ['label' => 'Cancelled', 'field' => 'cancelled_at', 'open' => false, 'action' => null, 'color' => 'danger'],
        ];
    }

    /**
     * Web-based view method (existing)
     */
    public function view($id)
    {
        $pickup = ServiceRequestProductPickup::with([
            'serviceRequestProduct',
            'serviceRequest.customer',
            'assignedPerson',
            'assignedEngineer.engineer',
        ])->find($id);

        if (! $pickup) {
            return redirect()->route('pickup-requests.index')->with('error', "Pickup request {$id} was not found. It may have been deleted.");
        }

        $diagnoses = $this->diagnosesFor($pickup)->with('assignedEngineer.engineer')->get();
        $earthing = $diagnoses->map(fn ($d) => $d->earthing())->filter()->first();
        $stage = self::stages()[$pickup->status] ?? ['label' => ucfirst((string) $pickup->status), 'action' => null, 'color' => 'secondary'];

        return view('/crm/pickup-requests/view', compact('pickup', 'diagnoses', 'earthing', 'stage'));
    }

    /** Diagnosis records of the picked-up device, newest first. */
    private function diagnosesFor(ServiceRequestProductPickup $pickup)
    {
        return EngineerDiagnosisDetail::where('service_request_id', $pickup->request_id)
            ->where('service_request_product_id', $pickup->product_id)
            ->latest('id');
    }

    /**
     * Record or update the earthing check. It is saved as the "Earthing" item of the device's
     * diagnosis, so the case page, job sheet and engineer app show it too.
     */
    public function saveEarthingCheck(Request $request, $id)
    {
        $pickup = ServiceRequestProductPickup::findOrFail($id);
        $data = $request->validate([
            'result' => 'required|in:working,not_working',
            'voltage' => 'nullable|numeric|min:0|max:500',
            'remarks' => 'nullable|required_if:result,not_working|string|max:500',
        ], [
            'result.required' => 'Select the earthing result.',
            'remarks.required_if' => 'Describe the earthing problem in the remarks.',
        ]);

        if ($pickup->status === 'cancelled') {
            return back()->with('error', 'This pickup is cancelled, so the earthing check cannot be changed.');
        }

        $saved = DB::transaction(function () use ($pickup, $data) {
            $diagnoses = $this->diagnosesFor($pickup)->lockForUpdate()->get();
            $diagnosis = $diagnoses->first(fn ($d) => $d->earthing() !== null) ?? $diagnoses->first();
            if (! $diagnosis) {
                return false;
            }

            $voltage = isset($data['voltage']) ? (float) $data['voltage'] : null;
            $remarks = trim((string) ($data['remarks'] ?? ''));
            $staff = auth('staff_web')->user();
            $old = $diagnosis->earthing();
            $entry = [
                'name' => $old['name'] ?? 'Earthing',
                'report' => implode('. ', array_filter([
                    $voltage !== null ? "Neutral-earth voltage: {$voltage} V" : null,
                    $remarks,
                ])) ?: 'Earthing OK',
                'status' => $data['result'],
                'voltage' => $voltage,
                'remarks' => $remarks,
                'checked_by' => trim(($staff->first_name ?? '').' '.($staff->last_name ?? '')),
                'checked_at' => now()->toDateTimeString(),
            ];

            $items = $diagnosis->items();
            $index = $old ? array_search($old, $items, true) : count($items);
            $items[$index] = $entry;

            return $diagnosis->update(['diagnosis_list' => json_encode($items)]);
        });

        return $saved
            ? back()->with('success', 'Earthing check saved.')
            : back()->with('error', 'No diagnosis has been started for this device yet, so the earthing check cannot be saved.');
    }
}
