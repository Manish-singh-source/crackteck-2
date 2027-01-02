<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\QuotationResource;
use App\Models\Amc;
use App\Models\AmcPlan;
use App\Models\AmcProduct;
use App\Models\Coupon;
use App\Models\CoveredItem;
use App\Models\Customer;
use App\Models\DeviceSpecificDiagnosis;
use App\Models\EngineerDiagnosisDetail;
use App\Models\Feedback;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationInvoice;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\ServiceRequestQuotation;
use App\Services\QuotationWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AllServicesController extends Controller
{
    private const APP_PAYMENT_MESSAGE = 'Payment received. It will show as paid once it is confirmed.';

    //

    protected function getRoleId($roleId)
    {
        return [
            1 => 'engineer',
            2 => 'delivery_man',
            3 => 'sales_person',
            4 => 'customers',
        ][$roleId] ?? null;
    }

    public function servicesList(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid Role Id provided.'], 400);
        }

        $services = [
            [
                'id' => '1',
                'name' => 'AMC Services',
            ],
            [
                'id' => '2',
                'name' => 'Quick Services',
            ],
            [
                'id' => '3',
                'name' => 'Installation Services',
            ],
            [
                'id' => '4',
                'name' => 'Repair Services',
            ],
        ];

        if (empty($services)) {
            return response()->json([
                'success' => false,
                'message' => 'No services found.',
            ], 404);
        }

        return response()->json(['services' => $services], 200);
    }

    public function quickServicesList(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $quickServices = CoveredItem::where('service_type', 'quick_service')
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->get();

        if ($quickServices->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No quick services found.'], 404);
        }

        return response()->json(['quick_services' => $quickServices], 200);
    }

    public function servicesListByType(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'service_type' => 'required|in:amc,quick_service,installation,repair',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $services = CoveredItem::where('service_type', $request->service_type)
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->get();

        if ($services->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No services found.'], 404);
        }

        return response()->json(['services' => $services], 200);
    }

    public function getServiceDetails(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'customers') {
            $quickService = CoveredItem::where('status', 'active')
                ->where('id', $id)
                ->first();

            if (! $quickService) {
                return response()->json(['success' => false, 'message' => 'Quick service not found.'], 404);
            }

            return response()->json(['quick_service' => $quickService], 200);
        }
    }

    public function getDevicesTypes(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return ApiResponse::error('Invalid Role Id provided.', 400);
        }

        if ($staffRole == 'customers') {
            $deviceType = DeviceSpecificDiagnosis::where('status', 'active')
                ->select('id', 'device_type')
                ->get();

            if (! $deviceType) {
                return response()->json(['success' => false, 'message' => 'Device Type not found.'], 404);
            }

            return ApiResponse::success($deviceType, 'Devices Types Data Fetched Successfully');
        }
    }

    public function submitQuickServiceRequest(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'customer_address_id' => 'required',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Please Add Address For the Service']);
        }

        if ($request->service_type == 'amc') {
            $isOnsite = $request->amc_type === 'onsite';
            $rules = [
                'role_id' => 'required|in:4',
                'user_id' => 'required|integer|exists:customers,id',
                'customer_address_id' => 'required|integer|exists:customer_address_details,id',
                'service_type' => 'required|in:amc',
                'amc_type' => 'required|in:onsite,remote',
                'products' => $isOnsite ? 'nullable|array' : 'required|array|min:1',
                'products.*.name' => $isOnsite ? 'nullable|string' : 'required|string',
                'products.*.type' => $isOnsite ? 'nullable|string' : 'required|string',
                'products.*.model_no' => 'nullable|string',
                'products.*.mac_address' => 'nullable|string',
                'products.*.sku' => 'nullable|string',
                'products.*.hsn' => 'nullable|string',
                'products.*.purchase_date' => 'nullable|date',
                'products.*.brand' => $isOnsite ? 'nullable|string' : 'required|string',
                'products.*.description' => 'nullable|string',
                'products.*.images' => 'nullable|array',
                'products.*.images.*' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'amc_plan_id' => 'required|integer|exists:amc_plans,id',
                'preferred_start_date' => 'nullable|date',
                'preferred_date' => 'nullable|date',
                'additional_notes' => 'nullable|string',
            ];
        } else {
            $rules = [
                'role_id' => 'required|in:4',
                'user_id' => 'required|integer|exists:customers,id',
                'customer_address_id' => 'required|integer|exists:customer_address_details,id',
                'service_type' => 'required|in:quick_service,installation,repair',
                'preferred_date' => 'nullable|date|after_or_equal:today',
                'preferred_time' => 'nullable|string|max:30',
                'visit_mode' => 'nullable|in:home,office',
                'products' => 'required|array|min:1',
                'products.*.service_type_id' => 'required|integer|exists:covered_items,id',
                'products.*.name' => 'required|string',
                'products.*.type' => 'required|string',
                'products.*.model_no' => 'nullable|string',
                'products.*.mac_address' => 'nullable|string',
                'products.*.sku' => 'nullable|string',
                'products.*.hsn' => 'nullable|string',
                'products.*.purchase_date' => 'nullable|date',
                'products.*.brand' => 'required|string',
                'products.*.description' => 'nullable|string',
                'products.*.images' => 'nullable|array|min:1',
                'products.*.images.*' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            ];
        }

        $validated = Validator::make($request->all(), $rules);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        try {
            DB::beginTransaction();
            if ($staffRole == 'customers') {
                $serviceRequest = uniqid();

                if ($request->service_type == 'amc' && $request->amc_type === 'onsite') {
                    $amcPlan = AmcPlan::find($request->amc_plan_id);
                    $leadProducts = [];
                    foreach ($request->input('products', []) as $idx => $product) {
                        $savedImages = [];
                        $uploadedImages = $request->file("products.{$idx}.images", []);
                        if (is_array($uploadedImages)) {
                            foreach ($uploadedImages as $file) {
                                if (! $file || ! ($file instanceof \Illuminate\Http\UploadedFile)) {
                                    continue;
                                }
                                $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                                $file->move(public_path('uploads/crm/lead/products'), $filename);
                                $savedImages[] = 'uploads/crm/lead/products/' . $filename;
                            }
                        }

                        $leadProducts[] = [
                            'product_name'  => $product['name'] ?? null,
                            'product_type'  => $product['type'] ?? null,
                            'brand_name'    => $product['brand'] ?? null,
                            'model_number'  => $product['model_no'] ?? null,
                            'mac_address'   => $product['mac_address'] ?? null,
                            'purchase_date' => $product['purchase_date'] ?? null,
                            'description'   => $product['description'] ?? null,
                            'images'        => $savedImages,
                        ];
                    }

                    $leadNotes = [
                        'source'               => 'mobile_onsite_amc',
                        'amc_type'             => 'onsite',
                        'amc_plan_id'          => $amcPlan?->id ?? $request->amc_plan_id,
                        'amc_plan_name'        => $amcPlan?->plan_name,
                        'preferred_start_date' => $request->input('preferred_start_date') ?? $request->input('preferred_date'),
                        'additional_notes'     => $request->input('additional_notes'),
                        'products'             => $leadProducts,
                    ];

                    $lead = Lead::create([
                        'amc_id'              => null,
                        'customer_id'         => $request->user_id,
                        'staff_id'            => null,
                        'customer_address_id' => $request->customer_address_id ?: null,
                        'lead_number'         => uniqid(),
                        'requirement_type'    => 'amc',
                        'budget_range'        => null,
                        'estimated_value'     => null,
                        'status'              => 'new',
                        'urgency'             => 'medium',
                        'notes'               => json_encode($leadNotes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);

                    DB::commit();

                    return response()->json([
                        'success'               => true,
                        'message'               => 'Onsite AMC enquiry submitted successfully. Our team will contact you to schedule a site audit.',
                        'lead'                  => $lead->fresh(),
                        'quick_service_request' => $lead->fresh(),
                    ], 200);
                }

                if ($request->service_type == 'amc') {
                    $amc = Amc::create([
                        'request_id' => $serviceRequest,
                        'service_type' => $request->service_type,
                        'amc_type' => $request->amc_type,
                        'customer_id' => $request->user_id,
                        'customer_address_id' => $request->customer_address_id,
                        'amc_plan_id' => $request->amc_plan_id,
                        'payment_amount' => (int) round((float) AmcPlan::whereKey($request->amc_plan_id)->value('total_cost')), // shown as due in Accounts until paid
                        'request_date' => now(),
                        'request_source' => 'customer',
                        'status' => 'pending',
                        'created_by' => Auth::id(),
                    ]);

                    // Keep AMC app submissions visible in the CRM Service Request
                    // case-management section, while retaining the dedicated AMC
                    // record and visit schedule used by the mobile/AMC workflow.
                    $servicesRequest = ServiceRequest::create([
                        'request_id' => $serviceRequest,
                        'service_type' => 'amc',
                        'customer_id' => $request->user_id,
                        'customer_address_id' => $request->customer_address_id,
                        'created_by' => $request->user_id,
                        'request_date' => now(),
                        'amc_plan_id' => $request->amc_plan_id,
                        'request_source' => 'customer',
                        'preferred_start_date' => $request->input('preferred_start_date') ?? $request->input('preferred_date'),
                        'additional_notes' => $request->input('additional_notes'),
                        'status' => 'pending',
                    ]);
                } else {
                    $servicesRequest = ServiceRequest::create([
                        'request_id' => $serviceRequest,
                        'service_type' => $request->service_type,
                        'customer_id' => $request->user_id,
                        'customer_address_id' => $request->customer_address_id,
                        'created_by' => $request->user_id,
                        'request_date' => now(),
                        'amc_plan_id' => $request->filled('amc_plan_id')
                            ? $request->amc_plan_id
                            : null,
                        'request_source' => 'customer',
                        'preferred_start_date' => $request->input('preferred_date'),
                        'preferred_time' => $request->input('preferred_time'),
                        'visit_mode' => $request->input('visit_mode'),
                        'status' => 'pending',
                    ]);
                }

                if ($request->service_type == 'amc') {
                    $amcPlan = AmcPlan::where('id', $request->amc_plan_id)->first();

                    foreach (\App\Services\AmcSchedule::datesAfter(now(), (int) $amcPlan->duration, (int) $amcPlan->total_visits, $amc->contractEnd()) as $i => $visitDate) {
                        $amc->amcScheduleMeetings()->create(['amc_id' => $amc->id, 'scheduled_at' => $visitDate, 'visits_count' => $i + 1, 'status' => 'scheduled']);
                    }
                }

                foreach ($request->input('products', []) as $product) {
                    $serviceProduct = null;

                    if ($request->service_type != 'amc') {
                        $services = CoveredItem::where('status', 'active')
                            ->where('id', $product['service_type_id'] ?? null)
                            ->first();

                        if (!$services) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Service type not found or inactive. product: ' . ($product['name'] ?? 'unknown')
                            ], 422);
                        }
                    }

                    if ($request->service_type == 'amc') {
                        if (isset($product['type']) && is_string($product['type'])) {
                            $productDiagnosisList = DeviceSpecificDiagnosis::where('device_type', $product['type'])->first();
                            if ($productDiagnosisList) {
                                $product['type'] = $productDiagnosisList->id;
                            }
                        }
                        $amcProduct = AmcProduct::create([
                            'amc_id' => $amc->id,
                            'name' => $product['name'] ?? null,
                            'type' => $product['type'] ?? null,
                            'model_no' => $product['model_no'] ?? null,
                            'mac_address' => $product['mac_address'] ?? null,
                            'sku' => $product['sku'] ?? null,
                            'hsn' => $product['hsn'] ?? null,
                            'purchase_date' => $product['purchase_date'] ?? null,
                            'brand' => $product['brand'] ?? null,
                            'description' => $product['description'] ?? null,
                        ]);
                        $serviceProduct = $servicesRequest->products()->create([
                            'service_requests_id' => $servicesRequest->id,
                            'name' => $product['name'] ?? null,
                            'type' => $product['type'] ?? null,
                            'model_no' => $product['model_no'] ?? null,
                            'mac_address' => $product['mac_address'] ?? null,
                            'sku' => $product['sku'] ?? null,
                            'hsn' => $product['hsn'] ?? null,
                            'purchase_date' => $product['purchase_date'] ?? null,
                            'brand' => $product['brand'] ?? null,
                            'description' => $product['description'] ?? null,
                        ]);
                        $images = [];
                    } else {
                        $serviceProduct = $servicesRequest->products()->create([
                            'service_requests_id' => $servicesRequest->id,
                            'item_code_id' => $product['service_type_id'] ?? null,
                            'name' => $product['name'] ?? null,
                            'type' => $product['type'] ?? null,
                            'model_no' => $product['model_no'] ?? null,
                            'mac_address' => $product['mac_address'] ?? null,
                            // 'sku' => $product['sku'] ?? null,
                            // 'hsn' => $product['hsn'] ?? null,
                            'purchase_date' => $product['purchase_date'] ?? null,
                            'brand' => $product['brand'] ?? null,
                            'description' => $product['description'] ?? null,
                            'service_charge' => $services->service_charge ?? null,
                        ]);
                        $images = [];
                    }

                    if (! empty($product['images']) && is_array($product['images'])) {
                        foreach ($product['images'] as $file) {

                            if (! $file || ! ($file instanceof \Illuminate\Http\UploadedFile)) {
                                continue;
                            }

                            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                            $file->move(
                                public_path('uploads/crm/quick-service/products'),
                                $filename
                            );

                            $images[] = 'uploads/crm/quick-service/products/' . $filename;
                        }
                    }

                    if ($request->service_type == 'amc') {
                        $amcProduct->images = $images;
                        $amcProduct->save();
                        $serviceProduct->images = $images;
                        $serviceProduct->save();
                    } else {
                        $serviceProduct->images = $images;
                        $serviceProduct->save();
                    }
                }

                if ($request->service_type == 'amc') {
                    $data = $amc->load('amcProducts');
                } else {
                    $data = $servicesRequest->load('products');
                }

                if ($request->service_type == 'amc' && $request->amc_type === 'onsite') {
                    Lead::create([
                        'amc_id' => $amc->id,
                        'customer_id' => $request->user_id,
                        'staff_id' => null,
                        'customer_address_id' => $request->customer_address_id ? $request->customer_address_id : null,
                        'lead_number' => uniqid(),
                        'requirement_type' => 'amc',
                        'budget_range' => null,
                        'estimated_value' => null,
                        'notes' => $request->additional_notes ?? null,
                    ]);
                } elseif ($request->service_type == 'amc' && ! $request->boolean('pay_after_submit')) {
                    // With pay_after_submit the AMC stays pending until Razorpay confirms the payment.
                    $amc->status = 'active';
                    $amc->save();
                }
                DB::commit();

                // Tell the CRM team exactly what arrived from the app, with a link to it.
                if ($request->service_type !== 'amc') {
                    $this->notifyCrmOfAppRequest($servicesRequest, $request);
                }

                // Every case gets its bill on creation; the app pays it with bill-payment type "service".
                $bill = $request->service_type === 'amc' ? null : ServiceRequestQuotation::where('request_id', $servicesRequest->id)->where('grand_total', '>', 0)->first();

                return response()->json(['quick_service_request' => $data, 'service_request_id' => $request->service_type === 'amc' ? null : $servicesRequest->id, 'bill' => $bill ? ['id' => $bill->id, 'amount' => (float) $bill->grand_total] : null], 200);
            }
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => 'Transaction failed.', 'errors' => $e->getMessage()], 500);
        }
    }

    public function allServiceRequests(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'customers') {
            // Products are included so their submitted equipment images are
            // available in the request-list response as well as the detail API.
            $serviceRequests = ServiceRequest::with('products')
                ->where('customer_id', $validated['user_id'])
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json(['service_requests' => $serviceRequests], 200);
        }
    }

    public function serviceRequestDetails(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'customers') {
            $serviceRequest = ServiceRequest::with('products', 'customer', 'quotations')->where('id', $id)->where('customer_id', $validated['user_id'])->first();

            if (! $serviceRequest) {
                return response()->json(['success' => false, 'message' => 'Service request not found.'], 404);
            }

            return response()->json(['service_request' => $serviceRequest], 200);
        }
    }

    public function serviceRequestProductDiagnostics(Request $request, $id, $product_id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'customers') {
            $serviceRequest = ServiceRequest::where('id', $id)
                ->where('customer_id', $validated['user_id'])
                ->first();

            if (! $serviceRequest) {
                return response()->json(['success' => false, 'message' => 'Service request not found.'], 404);
            }

            $productDiagnostics = [];

            $serviceRequestProduct = ServiceRequestProduct::where('id', $product_id)
                ->where('service_requests_id', $id)
                ->first();

            if (! $serviceRequestProduct) {
                return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
            }

            // Get diagnosis details from engineer_diagnosis_details table
            $diagnosisDetails = EngineerDiagnosisDetail::where('service_request_id', $id)
                ->where('service_request_product_id', $product_id)
                ->get();


            $productDiagnosisList = DeviceSpecificDiagnosis::where('id', $serviceRequestProduct->type)->first();

            $diagnoses = [];
            foreach ($diagnosisDetails as $diagnosis) {
                $diagnosisList = json_decode($diagnosis->diagnosis_list, true);
                $dummydata = [];
                foreach ($diagnosisList as $key => $diagnosisListData) {
                    if (isset($diagnosisListData['part_id'])) {
                        // product data
                        $partRequest = ServiceRequestProductRequestPart::where('request_id', $id)
                            ->where('product_id', $product_id)
                            ->where('part_id', $diagnosisListData['part_id'])
                            ->first();

                        $diagnosisList[$key]['part_status'] = $partRequest ? $partRequest->status : 'pending';

                        // product data
                        $productData = Product::where('id', $diagnosisListData['part_id'])->first();
                        if ($productData) {
                            $data = [
                                'id' => $productData->id,
                                'product_name' => $productData->product_name,
                                'main_product_image' => $productData->main_product_image,
                                'final_price' => $productData->final_price,
                            ];
                        }
                        $diagnosisList[$key]['product_data'] = $productData ? $data : [];
                    }
                }

                $diagnoses[] = [
                    'diagnosis_id' => $diagnosis->id,
                    'assigned_engineer_id' => $diagnosis->assigned_engineer_id,
                    'diagnosis_list' => $diagnosisList ?? [],
                    'diagnosis_notes' => $diagnosis->diagnosis_notes,
                    'completed_at' => $diagnosis->completed_at ?? null,
                ];
            }

            if (empty($diagnoses)) {
                $diagnoses[] = [
                    'diagnosis_list' => $productDiagnosisList->diagnosis_list ?? [],
                ];
            }

            return response()->json([
                'product' => [
                    'id' => $serviceRequestProduct->id,
                    'name' => $serviceRequestProduct->name,
                    'status' => $serviceRequestProduct->status,
                ],
                'diagnoses' => $diagnoses ?? [],
                'engineer' => $serviceRequest?->activeAssignment?->engineer ?? [],
                // 'request_parts' => $parts,
            ], 200);
        }
    }

    /**
     * Customer approve or reject for picked, stock_in_hand, request_part status
     */
    public function customerApproveRejectPart(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'service_request_id' => 'required|integer|exists:service_requests,id',
            'product_id' => 'required|integer|exists:service_request_products,id',
            'part_id' => 'required|integer',
            'action' => 'required|in:customer_approved,customer_rejected',
            'request_type' => 'nullable|in:stock_in_hand,request_part',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'customers') {
            // Verify the service request belongs to this customer
            $serviceRequest = ServiceRequest::where('id', $validated['service_request_id'])
                ->where('customer_id', $validated['user_id'])
                ->first();

            if (! $serviceRequest) {
                return response()->json(['success' => false, 'message' => 'Service request not found or does not belong to this customer.'], 404);
            }

            $requestPart = ServiceRequestProductRequestPart::where('part_id', $validated['part_id'])
                ->where('request_id', $validated['service_request_id'])
                ->where('product_id', $validated['product_id'])
                ->first();

            if (! $requestPart) {
                return response()->json(['success' => false, 'message' => 'Request part not found.'], 404);
            }

            // Check if customer action is allowed (only for admin_approved or warehouse_approved status)
            if (! in_array($requestPart->status, ['admin_approved', 'warehouse_approved'])) {
                return response()->json(['success' => false, 'message' => 'Customer approval is not required for current status. Current status: ' . $requestPart->status], 400);
            }

            // Update the status based on customer action
            if ($validated['action'] === 'customer_approved') {
                $requestPart->update([
                    'status' => 'customer_approved',
                    'customer_approved_at' => now(),
                ]);
                $message = 'Part approved successfully.';
            } elseif ($validated['action'] === 'customer_rejected') {
                $requestPart->update([
                    'status' => 'customer_rejected',
                    'customer_rejected_at' => now(),
                ]);
                $message = 'Part rejected successfully.';
            } else {
                return response()->json(['success' => true, 'message' => 'Part status not updated.']);
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'part_id' => $requestPart->id,
                'status' => $requestPart->status,
            ], 200);
        }
    }

    // apply coupon for service request 
    public function partApplyCoupon(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'coupon_code' => 'required|string',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $couponCode = Coupon::where('code', $validated['coupon_code'])->first();

        if (!$couponCode) {
            return response()->json(['success' => false, 'message' => 'Coupon Not Exists or Exipired.'], 422);
        }

        return response()->json(['discount' => [
            'coupon_id' => $couponCode->id,
            'coupon_code' => $couponCode->code,
            'discount' => $couponCode->discount_value
        ]], 200);
    }

    public function serviceRequestQuotations(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $leadQuotations = Lead::with(['quotation.products', 'quotation.amcDetail.amcPlan', 'quotation.messages', 'customer', 'quotation' => function ($query) {
            $query->where('status', '!=', 'draft');
            $query->withCount('products');
        }])
            ->where('customer_id', $validated['user_id'])
            ->whereHas('quotation', function ($query) {
                $query->where('status', '!=', 'draft');
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $data = QuotationResource::collection($leadQuotations);
        if ($data) {
            return response()->json(['data' => $data, 'success' => true], 200);
        }

        return response()->json(['data' => [], 'success' => false], 200);
    }

    public function serviceRequestQuotationDetails(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $quotationDetails = Quotation::with('leadDetails.customer', 'amcData.amcPlan', 'products', 'messages')
            ->where('id', $id)
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $validated['user_id']))
            ->first();

        if (! $quotationDetails) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
        }

        if (! $quotationDetails->quote_document_path || ! file_exists(public_path($quotationDetails->quote_document_path))) {
            app(QuotationWorkflowService::class)->generateQuotationPdf($quotationDetails);
            $quotationDetails->refresh();
        }

        return response()->json([
            'success'          => true,
            'pdf_url'          => $quotationDetails->quote_document_path ? asset($quotationDetails->quote_document_path) : null,
            'pdf_download_url' => url('api/v1/service-request-quotations/' . $quotationDetails->id . '/pdf'),
            'data'             => $quotationDetails,
            'message'          => $quotationDetails,
        ], 200);
    }

    public function acceptQuotation(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'message' => 'nullable|string|max:2000',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        $serviceRequestQuotation = Quotation::with('leadDetails')
            ->where('id', $id)
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $validated['user_id']))
            ->first();

        if (! $serviceRequestQuotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
        }

        if (! in_array($serviceRequestQuotation->status, ['sent', 'draft'])) {
            return response()->json(['success' => false, 'message' => 'Quotation cannot be accepted in its current status.'], 422);
        }

        $customer = Customer::find($validated['user_id']);
        $updated = $workflow->acceptByCustomer($serviceRequestQuotation, $customer, $request->input('message'));

        return response()->json(['success' => true, 'message' => 'Quotation accepted successfully.', 'data' => $updated], 200);
    }

    public function rejectQuotation(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'reason'  => 'nullable|string|max:2000',
            'message' => 'nullable|string|max:2000',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        $serviceRequestQuotation = Quotation::with('leadDetails')
            ->where('id', $id)
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $validated['user_id']))
            ->first();

        if (! $serviceRequestQuotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
        }

        if (! in_array($serviceRequestQuotation->status, ['sent', 'draft'])) {
            return response()->json(['success' => false, 'message' => 'Quotation cannot be rejected in its current status.'], 422);
        }

        $customer = Customer::find($validated['user_id']);
        $reason = $request->input('reason') ?? $request->input('message');
        $updated = $workflow->rejectByCustomer($serviceRequestQuotation, $customer, $reason);

        return response()->json(['success' => true, 'message' => 'Quotation rejected successfully.', 'data' => $updated], 200);
    }

    public function quotationMessages(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $quotation = Quotation::with('messages')
            ->where('id', $id)
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $request->user_id))
            ->first();

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $quotation->messages], 200);
    }

    public function sendQuotationMessage(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'message' => 'required|string|max:2000',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $quotation = Quotation::with('leadDetails')
            ->where('id', $id)
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $request->user_id))
            ->first();

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
        }

        $customer = Customer::find($request->user_id);
        $senderName = trim(($customer?->first_name ?? '') . ' ' . ($customer?->last_name ?? '')) ?: 'Customer';

        $msg = $workflow->addMessage($quotation, 'customer', $customer?->id, $senderName, $request->input('message'));

        return response()->json(['success' => true, 'message' => 'Message sent successfully.', 'data' => $msg], 201);
    }

    public function downloadQuotationPdf(Request $request, $id, QuotationWorkflowService $workflow)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $quotation = Quotation::with('leadDetails')
            ->where('id', $id)
            ->whereHas('leadDetails', fn ($q) => $q->where('customer_id', $request->user_id))
            ->first();

        if (! $quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
        }

        return $workflow->downloadQuotationPdf($quotation);
    }

    public function payInvoice(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'amount' => 'required|numeric|min:0.01',
            'transaction_id' => 'nullable|string|max:100',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // Own, live invoice only
        $invoice = QuotationInvoice::where('id', $id)->where('customer_id', $validated['user_id'])->whereNotIn('status', ['draft', 'rejected', 'cancelled'])->first();
        if (! $invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }
        if ($invoice->payment_status === 'paid') {
            return response()->json(['success' => true, 'message' => 'Invoice paid successfully.', 'payment_status' => 'paid'], 200); // sent again by the app
        }

        // The invoice becomes paid (and its AMC starts) when Accounts confirms the money.
        $entry = app(\App\Services\Accounts\AppPayments::class)->report('invoice', $invoice->id, (int) $validated['user_id'], (float) $validated['amount'], $validated['transaction_id'] ?? null);

        return response()->json(['success' => true, 'message' => self::APP_PAYMENT_MESSAGE, 'payment_status' => $invoice->payment_status, 'confirmation_status' => $entry->status], 200);
    }

    // display invoice to the customer according to quotation id
    public function serviceRequestInvoicesList(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // $userAuthorize = AuthorizeUser::authorizeUser($request->user_id, 'staff_api');
        // if (! $userAuthorize) {
        //     return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        // }

        // Find all quotation invoices for the customer
        $invoices = QuotationInvoice::with('quoteDetails.leadDetails', 'items')
            ->whereHas('quoteDetails.leadDetails', function ($query) use ($validated) {
                $query->where('customer_id', $validated['user_id']);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['success' => true, 'data' => $invoices], 200);
    }

    public function serviceRequestInvoice(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // $userAuthorize = AuthorizeUser::authorizeUser($request->user_id, 'staff_api');
        // if (! $userAuthorize) {
        //     return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        // }

        // Find the quotation invoice according to quotation id
        // Only the customer's own invoice.
        $invoice = QuotationInvoice::with('items')
            ->whereHas('quoteDetails.leadDetails', fn ($query) => $query->where('customer_id', $validated['user_id']))
            ->where('id', $id)->first();

        if (! $invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $invoice], 200);
    }

    public function acceptInvoice(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // $userAuthorize = AuthorizeUser::authorizeUser($request->user_id, 'staff_api');
        // if (! $userAuthorize) {
        //     return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        // }

        // Find the quotation invoice
        $invoice = QuotationInvoice::where('id', $id)->first();

        if (! $invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        // Update the invoice status to accepted
        $invoice->update(['status' => 'accepted']);

        return response()->json(['success' => true, 'message' => 'Invoice accepted successfully.'], 200);
    }

    public function rejectInvoice(Request $request, $id)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        // $userAuthorize = AuthorizeUser::authorizeUser($request->user_id, 'staff_api');
        // if (! $userAuthorize) {
        //     return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        // }

        // Find the quotation invoice
        $invoice = QuotationInvoice::where('id', $id)->first();

        if (! $invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        // Update the invoice status to rejected
        $invoice->update(['status' => 'rejected']);

        return response()->json(['success' => true, 'message' => 'Invoice rejected successfully.'], 200);
    }

    // Give Feedback APIs only for that services who status is completed
    public function giveFeedback(Request $request)
    {
        // Store only that feedback whose status is completed
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'service_type' => 'required|in:amc,repair,installation,quick_service',
            'service_id' => 'required|integer',
            'rating' => 'required|numeric|min:1|max:5',
            'comments' => 'nullable|string|max:5000',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole || $staffRole !== 'customers') {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $serviceType = $validated['service_type'];
        $serviceId = $validated['service_id'];
        $rating = $validated['rating'];
        $comments = $validated['comments'] ?? null;

        $service = null;
        $service = ServiceRequest::where('id', $serviceId)->where('customer_id', $validated['user_id'])->first();

        if (! $service) {
            return response()->json(['success' => false, 'message' => 'Service not found.'], 404);
        }

        // If  feedback already exists for same service
        $existingFeedback = Feedback::where('customer_id', $validated['user_id'])
            ->where('service_type', $validated['service_type'])
            ->where('service_id', $validated['service_id'])
            ->first();

        if ($existingFeedback) {
            return response()->json(['success' => false, 'message' => 'Feedback already submitted.'], 400);
        }

        // AMC: the contract is active, or the AMC service visit is completed
        if ($serviceType === 'amc' && ! in_array($service->status, ['active', 'completed'], true)) {
            return response()->json(['success' => false, 'message' => 'Service is not completed.'], 400);
        }

        // for non amc and quick service status is completed
        if ($serviceType !== 'amc' && $service->status !== 'completed') {
            return response()->json(['success' => false, 'message' => 'Service is not completed.'], 400);
        }

        $feedback = Feedback::create([
            'customer_id' => $validated['user_id'],
            'service_type' => $validated['service_type'],
            'service_id' => $validated['service_id'],
            'rating' => (int) round($validated['rating']),
            'comments' => $validated['comments'] ?? null,
            'source' => 'app',
            'review_status' => 'new',
        ]);

        if (! $feedback) {
            return response()->json(['success' => false, 'message' => 'Feedback not submitted.'], 500);
        }

        if ($feedback->rating <= 2) {
            \App\Services\StaffAlert::send('Low customer rating', "{$feedback->rating}/5 for case {$service->request_id}".($feedback->comments ? ': '.\Illuminate\Support\Str::limit($feedback->comments, 120) : '.'), 'feedback', 'customer-feedback.index', ['review_status' => 'new']);
            $request->attributes->set('crm_notified', true);
        }

        return response()->json(['success' => true, 'message' => 'Feedback submitted successfully.', 'data' => $feedback], 200);
    }

    /** Feedback customers left on the cases an engineer is assigned to. */
    private function engineerFeedback()
    {
        return Feedback::with('serviceRequest')
            ->whereHas('serviceRequest.activeAssignment', fn ($q) => $q->where('engineer_id', auth('staff_api')->id()));
    }

    public function getAllFeedback(Request $request)
    {
        if ((int) $request->role_id === 1 && auth('staff_api')->check()) {
            return response()->json(['success' => true, 'data' => $this->engineerFeedback()->latest()->get()], 200);
        }

        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole || $staffRole !== 'customers') {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $feedbacks = Feedback::with('serviceRequest')->where('customer_id', $validated['user_id'])->get();

        return response()->json(['success' => true, 'data' => $feedbacks], 200);
    }

    public function getFeedback(Request $request, $feedback_id)
    {
        if ((int) $request->role_id === 1 && auth('staff_api')->check()) {
            $feedback = $this->engineerFeedback()->find($feedback_id);

            return $feedback
                ? response()->json(['success' => true, 'data' => $feedback], 200)
                : response()->json(['success' => false, 'message' => 'Feedback not found.'], 404);
        }

        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole || $staffRole !== 'customers') {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $feedback = Feedback::with('serviceRequest')
            ->where('id', $feedback_id)
            ->where('customer_id', $validated['user_id'])
            ->first();

        if (! $feedback) {
            return response()->json(['success' => false, 'message' => 'Feedback not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $feedback], 200);
    }

    /**
     * Customer approve or reject pickup request.
     */
    public function customerApproveRejectPickup(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
            'service_request_id' => 'required|integer|exists:service_request_product_pickups,request_id',
            'product_id' => 'required|integer|exists:service_request_product_pickups,product_id',
            'action' => 'required|in:customer_approved,customer_rejected',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole || $staffRole !== 'customers') {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $pickup = ServiceRequestProductPickup::with('serviceRequest')
            ->where('request_id', $validated['service_request_id'])
            ->where('product_id', $validated['product_id'])
            ->first();

        if (! $pickup) {
            return response()->json(['success' => false, 'message' => 'Pickup request not found.'], 404);
        }

        // Verify the pickup belongs to this customer
        if ($pickup->serviceRequest->customer_id != $validated['user_id']) {
            return response()->json(['success' => false, 'message' => 'Pickup request does not belong to this customer.'], 403);
        }

        // Check if customer action is allowed (only for admin_approved status)
        if ($pickup->status !== 'admin_approved') {
            return response()->json(['success' => false, 'message' => 'Customer approval is not required for current status. Current status: ' . $pickup->status], 400);
        }

        // Update the status based on customer action
        if ($validated['action'] === 'customer_approved') {
            $pickup->update([
                'status' => 'customer_approved',
                'customer_approved_at' => now(),
            ]);
            $message = 'Pickup approved successfully.';
        } else {
            $pickup->update([
                'status' => 'customer_rejected',
                'customer_rejected_at' => now(),
            ]);
            $message = 'Pickup rejected successfully.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'pickup_id' => $pickup->id,
            'status' => $pickup->status,
        ], 200);
    }

    /**
     * Make payment for service request quotation invoice.
     */
    public function makeServiceRequestQuotationPayment(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|integer',
            'customer_id' => 'required|integer|exists:customers,id',
            'service_request_quotations_id' => 'required|integer|exists:service_request_quotations,id',
            'amount' => 'required|numeric|min:0.01',
            'transaction_id' => 'nullable|string|max:100',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();

        // Find the quotation
        $quotation = ServiceRequestQuotation::find($validated['service_request_quotations_id']);

        if (!$quotation) {
            return response()->json(['success' => false, 'message' => 'Service request quotation not found.'], 404);
        }

        // Verify the quotation belongs to the customer's service request
        $serviceRequest = ServiceRequest::where('id', $quotation->request_id)
            ->where('customer_id', $validated['customer_id'])
            ->first();

        if (!$serviceRequest) {
            return response()->json(['success' => false, 'message' => 'Service request quotation does not belong to this customer.'], 403);
        }

        // The app may send the same payment again after a lost connection: a bill that is fully paid is not paid twice.
        if ((float) $quotation->grand_total > 0 && (float) $quotation->paid_amount >= (float) $quotation->grand_total) {
            return response()->json(['success' => true, 'message' => 'This bill is already paid.', 'quotation_id' => $quotation->id, 'paid_amount' => (float) $quotation->paid_amount, 'grand_total' => $quotation->grand_total, 'payment_status' => 'paid', 'payment_method' => $quotation->payment_method, 'paid_at' => $quotation->paid_at], 200);
        }

        // The bill becomes paid when Accounts confirms the money.
        $entry = app(\App\Services\Accounts\AppPayments::class)->report('service', $quotation->id, (int) $validated['customer_id'], (float) $validated['amount'], $validated['transaction_id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => self::APP_PAYMENT_MESSAGE,
            'quotation_id' => $quotation->id,
            'paid_amount' => (float) $quotation->paid_amount,
            'grand_total' => $quotation->grand_total,
            'payment_status' => (float) $quotation->paid_amount > 0 ? 'partial' : 'pending',
            'confirmation_status' => $entry->status,
            'payment_method' => 'phonepe',
            'paid_at' => null,
        ], 200);
    }

    /** Bills, payments and balance of the logged-in customer, the same figures Accounts sees. */
    public function paymentHistory(Request $request)
    {
        $validated = Validator::make($request->all(), ['role_id' => 'required|in:4', 'user_id' => 'required|integer|exists:customers,id']);
        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }
        ['invoices' => $invoices, 'receipts' => $receipts] = app(\App\Services\Accounts\AccountsLedger::class)->forCustomer($request->integer('user_id'));

        return ApiResponse::success([
            'outstanding' => round($invoices->sum('balance'), 2),
            'invoices' => $invoices->map(fn ($r) => ['bill_type' => in_array($r['type'], ['service', 'invoice', 'amc'], true) ? $r['type'] : null, 'bill_id' => $r['id'], 'number' => $r['number'], 'type' => $r['type_label'], 'reference_id' => $r['ref'], 'date' => $r['date']->toDateString(), 'due_date' => $r['due_date']->toDateString(), 'total' => $r['net_total'], 'paid' => $r['paid'], 'balance' => $r['balance'], 'status' => $r['status_label']])->values(),
            'payments' => $receipts->map(fn ($r) => ['number' => $r['number'], 'invoice_number' => $r['invoice_number'], 'date' => $r['date']->toDateString(), 'amount' => $r['amount'], 'mode' => $r['mode_label'], 'transaction_reference' => $r['reference'], 'is_refund' => $r['is_refund'], 'status' => $r['status_label']])->values(),
        ], 'Payment history retrieved successfully.');
    }

    public function customerAmcs(Request $request) {
            $validated = Validator::make($request->all(), [
                'role_id' => 'required|in:4',
                'user_id' => 'required|integer|exists:customers,id',
            ]);
    
            if ($validated->fails()) {
                return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
            }
    
            $validated = $validated->validated();
            $staffRole = $this->getRoleId($validated['role_id']);
    
            if (! $staffRole) {
                return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
            }
    
            $amcs = Amc::with(['amcPlan', 'amcProducts'])
                ->withCount('amcScheduleMeetings')
                ->where('customer_id', $validated['user_id'])
                ->get();
    
            return ApiResponse::success($amcs, 'AMCs retrieved successfully.');
    }

    public function customerAmcDetails(Request $request, $amc_id) {
        $validated = Validator::make($request->all(), [
            'role_id' => 'required|in:4',
            'user_id' => 'required|integer|exists:customers,id',
        ]);

        if ($validated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validated->errors()], 422);
        }

        $validated = $validated->validated();
        $staffRole = $this->getRoleId($validated['role_id']);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        $amc = Amc::with(['amcPlan', 'amcScheduleMeetings', 'amcProducts'])
            ->where('id', $amc_id)
            ->where('customer_id', $validated['user_id'])
            ->first();

        if (! $amc) {
            return ApiResponse::error('AMC not found or does not belong to this customer.', 404);
        }

        return ApiResponse::success($amc, 'AMC details retrieved successfully.');
    }

    /** "New service request from the Customer App" for active staff: bell + push, linked to the case. */
    private function notifyCrmOfAppRequest($serviceRequest, Request $request): void
    {
        try {
            $customer = Customer::find($request->user_id);
            $name = trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')) ?: 'A customer';
            $type = Str::headline((string) $serviceRequest->service_type);
            $devices = $serviceRequest->products->pluck('name')->filter()->take(3)->join(', ');

            $payload = [
                'title' => 'New service request (Customer App)',
                'message' => "{$name} raised {$type} request #{$serviceRequest->request_id}".($devices ? " for {$devices}" : '').'.',
                'category' => 'crm',
                'route_name' => 'service-request.view-quick-service-request',
                'url' => route('service-request.view-quick-service-request', $serviceRequest->id),
                'created_at' => now()->toIso8601String(),
            ];

            $staff = \App\Models\Staff::query()
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']))
                ->get();
            $staff->each(fn ($member) => $member->notify(new \App\Notifications\CrmActivityNotification($payload)));
            \App\Jobs\SendFcmNotification::dispatch($staff->pluck('id')->all(), $payload['title'], $payload['message'], ['category' => 'crm', 'url' => $payload['url']], []);

            $request->attributes->set('crm_notified', true);
        } catch (\Throwable $e) {
            report($e); // never fail the customer's request because of a notification
        }
    }
}
