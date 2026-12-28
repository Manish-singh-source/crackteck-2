<?php

namespace App\Http\Controllers;

use App\Helpers\StatusUpdateHelper;
use App\Models\Amc;
use App\Models\AmcBranch;
use App\Models\AmcEngineerAssignment;
use App\Models\AmcGroupEngineer;
use App\Models\AmcPlan;
use App\Models\AmcProduct;
use App\Models\AmcScheduleMeeting;
use App\Models\AmcService;
use App\Models\AssignedEngineer;
use App\Models\Brand;
use App\Models\CaseTransferRequest;
use App\Models\CoveredItem;
use App\Models\Customer;
use App\Models\CustomerAddressDetail;
use App\Models\CustomerCompanyDetail;
use App\Models\CustomerPanCardDetail;
use App\Models\Engineer;
use App\Models\EngineerDiagnosisDetail;
use App\Models\NonAmcEngineerAssignment;
use App\Models\NonAmcProduct;
use App\Models\NonAmcService;
use App\Models\ParentCategorie;
use App\Models\ParentCategory;
use App\Models\RemoteSupportJob;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\ServiceRequestProductReturn;
use App\Models\Staff;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ServiceRequestController extends Controller
{
    private function companyDetails(Request $request, Customer $customer): array
    {
        return ['customer_id' => $customer->id] + $request->only([
            'company_name', 'gst_no', 'comp_address1', 'comp_address2',
            'comp_city', 'comp_state', 'comp_country', 'comp_pincode',
        ]);
    }

    /** The chosen address if it is the customer's own, otherwise their primary or latest one. */
    private function addressIdFor(Customer $customer, $requested): ?int
    {
        $addresses = CustomerAddressDetail::where('customer_id', $customer->id);

        return ($requested ? (clone $addresses)->whereKey($requested)->value('id') : null)
            ?? $addresses->orderByRaw("is_primary = 'yes' desc")->latest('id')->value('id');
    }

    public function generateServiceId()
    {
        $year = now()->year;
        $prefix = 'SRV-' . $year . '-';

        /*
         * Do not use the most recently inserted row here. Imports or manual
         * inserts can leave the latest row with a lower sequence number while
         * a higher request ID already exists. Locking the matching ID range is
         * safe because all service-request stores call this inside a database
         * transaction, preventing two submissions from receiving one ID.
         */
        $lastService = ServiceRequest::where('request_id', 'like', $prefix . '%')
            ->lockForUpdate()
            ->get()
            ->sortByDesc(fn (ServiceRequest $serviceRequest) => intval(substr($serviceRequest->request_id, strlen($prefix))))
            ->first();

        $nextNumber = $lastService
            ? intval(substr($lastService->request_id, strlen($prefix))) + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    //
    public function index()
    {
        // Common relationships
        $baseQuery = ServiceRequest::with(['customer', 'products']);

        // AMC
        $amcServices = (clone $baseQuery)
            ->where('service_type', 'amc')
            ->get();

        // Installation
        $installationServices = (clone $baseQuery)
            ->where('service_type', 'installation')
            ->get();

        // Repairing
        $repairingServices = (clone $baseQuery)
            // `repairing` was used by older form submissions. Keep those visible
            // while all new requests use the canonical `repair` value.
            ->whereIn('service_type', ['repair', 'repairing'])
            ->get();

        // Quick
        $quickServiceRequests = (clone $baseQuery)
            ->where('service_type', 'quick_service')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('crm.service-request.index', compact(
            'amcServices',
            'installationServices',
            'repairingServices',
            'quickServiceRequests'
        ));
    }

    public function create_amc()
    {
        $amcPlans = AmcPlan::whereIn('status', ['active', 'crm_active'])->get();
        $amcServiceOptions = $amcPlans->pluck('plan_name', 'id')->prepend('--Select AMC Service--', '');
        $productTypes = ParentCategorie::active()->orderBy('parent_categories')->get();
        $brands = Brand::where('status', '1')->orderBy('brand_title')->get();

        return view('/crm/service-request/create-amc', compact('amcPlans', 'amcServiceOptions', 'productTypes', 'brands'));
    }

    public function store_amc(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'branches' => 'required|array|min:1',
            'branches.*.branch_name' => 'required|string',
            'branches.*.address_line1' => 'required|string',
            'branches.*.city' => 'required|string',
            'branches.*.state' => 'required|string',
            'branches.*.pincode' => 'required|string',
            'products' => 'required|array|min:1',
            'products.*.product_name' => 'required|string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            // Create AMC Service
            $amcService = new AmcService;
            $amcService->service_id = $this->generateServiceId();
            $amcService->first_name = $request->first_name;
            $amcService->last_name = $request->last_name;
            $amcService->phone = $request->phone;
            $amcService->email = $request->email;
            $amcService->dob = $request->dob;
            $amcService->gender = $request->gender;
            $amcService->customer_type = $request->customer_type;
            $amcService->company_name = $request->company_name;
            $amcService->company_address = $request->company_address;
            $amcService->gst_no = $request->gst_no;
            $amcService->pan_no = $request->pan_no;

            // Handle profile image upload
            if ($request->hasFile('profile_image')) {
                $file = $request->file('profile_image');
                $filename = time() . '_profile.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/amc/profiles'), $filename);
                $amcService->profile_image = 'uploads/crm/amc/profiles/' . $filename;
            }

            // Handle customer image upload
            if ($request->hasFile('customer_image')) {
                $file = $request->file('customer_image');
                $filename = time() . '_customer.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/amc/customers'), $filename);
                $amcService->customer_image = 'uploads/crm/amc/customers/' . $filename;
            }

            // AMC Details
            $amcService->amc_plan_id = $request->amc_plan_id;
            $amcService->plan_duration = $request->plan_duration;
            $amcService->plan_start_date = $request->plan_start_date;

            // Calculate end date based on duration
            if ($request->plan_start_date && $request->plan_duration) {
                $startDate = \Carbon\Carbon::parse($request->plan_start_date);
                $duration = (int) filter_var($request->plan_duration, FILTER_SANITIZE_NUMBER_INT);
                $amcService->plan_end_date = $startDate->addMonths($duration)->format('Y-m-d');
            }

            $amcService->priority_level = $request->priority_level;
            $amcService->additional_notes = $request->additional_notes;
            $amcService->total_amount = $request->total_amount ?? 0;
            $amcService->status = 'Pending';
            $amcService->created_by = Auth::id();
            $amcService->source_type = $request->source_type_label;
            $amcService->save();

            // Create Branches
            $branchMapping = []; // maps client-side branch index -> saved branch id
            if ($request->has('branches')) {
                foreach ($request->branches as $branchData) {
                    $branch = new AmcBranch;
                    $branch->amc_service_id = $amcService->id;
                    $branch->branch_name = $branchData['branch_name'];
                    $branch->address_line1 = $branchData['address_line1'];
                    $branch->address_line2 = $branchData['address_line2'] ?? null;
                    $branch->city = $branchData['city'];
                    $branch->state = $branchData['state'];
                    $branch->country = $branchData['country'] ?? 'India';
                    $branch->pincode = $branchData['pincode'];
                    $branch->contact_person = $branchData['contact_person'] ?? null;
                    $branch->contact_no = $branchData['contact_no'] ?? null;
                    $branch->save();

                    // If the client sent a temporary index for this branch (used by JS), store mapping
                    if (isset($branchData['index'])) {
                        $branchMapping[$branchData['index']] = $branch->id;
                    }
                }
            }

            // Create Products
            if ($request->has('products')) {
                foreach ($request->products as $productData) {
                    $product = new AmcProduct;
                    $product->amc_service_id = $amcService->id;

                    // The client-side sends a temporary branch reference (index). Map it to real branch id if available.
                    $rawBranchRef = $productData['amc_branch_id'] ?? null;
                    if ($rawBranchRef !== null && isset($branchMapping[$rawBranchRef])) {
                        $product->amc_branch_id = $branchMapping[$rawBranchRef];
                    } else {
                        // If mapping not available, set null to avoid FK errors (controller validation will catch inconsistencies)
                        $product->amc_branch_id = null;
                    }

                    $product->product_name = $productData['product_name'];
                    $product->product_type = $productData['product_type'] ?? null;
                    $product->product_brand = $productData['product_brand'] ?? null;
                    $product->model_no = $productData['model_no'] ?? null;
                    $product->serial_no = $productData['serial_no'] ?? null;
                    $product->purchase_date = $productData['purchase_date'] ?? null;
                    $product->warranty_status = $productData['warranty_status'] ?? null;

                    // Handle product image upload
                    if (isset($productData['product_image']) && $productData['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                        $file = $productData['product_image'];
                        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                        $file->move(public_path('uploads/crm/amc/products'), $filename);
                        $product->product_image = 'uploads/crm/amc/products/' . $filename;
                    }

                    $product->save();
                }
            }

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'AMC Request created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Something went wrong: ' . $e->getMessage())->withInput();
        }
    }

    public function view_amc($id)
    {
        $amcService = AmcService::with([
            'amcPlan',
            'branches',
            'products.type',
            'products.brand',
            'creator',
            'activeAssignment.engineer',
            'activeAssignment.supervisor',
            'activeAssignment.groupEngineers',
        ])->findOrFail($id);

        $engineers = Engineer::select('id', 'first_name', 'last_name', 'designation', 'department')
            ->orderBy('first_name')
            ->get();

        return view('/crm/service-request/view-amc', compact('amcService', 'engineers'));
    }

    public function edit_amc($id)
    {
        $amcService = AmcService::with(['branches', 'products'])->findOrFail($id);
        $amcPlans = AMC::where('status', 'Active')->get();
        $productTypes = ParentCategorie::active()->orderBy('parent_categories')->get();
        $brands = Brand::where('status', '1')->orderBy('brand_title')->get();

        return view('/crm/service-request/edit-amc', compact('amcService', 'amcPlans', 'productTypes', 'brands'));
    }

    public function update_amc(Request $request, $id)
    {
        // dd($request->all());
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $amcService = AmcService::findOrFail($id);

            // Update AMC Service
            $amcService->first_name = $request->first_name;
            $amcService->last_name = $request->last_name;
            $amcService->phone = $request->phone;
            $amcService->email = $request->email;
            $amcService->dob = $request->dob;
            $amcService->gender = $request->gender;
            $amcService->customer_type = $request->customer_type;
            $amcService->company_name = $request->company_name;
            $amcService->company_address = $request->company_address;
            $amcService->gst_no = $request->gst_no;
            $amcService->pan_no = $request->pan_no;

            // Handle profile image upload
            if ($request->hasFile('profile_image')) {
                // Delete old image
                if ($amcService->profile_image && File::exists(public_path($amcService->profile_image))) {
                    File::delete(public_path($amcService->profile_image));
                }

                $file = $request->file('profile_image');
                $filename = time() . '_profile.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/amc/profiles'), $filename);
                $amcService->profile_image = 'uploads/crm/amc/profiles/' . $filename;
            }

            // Handle customer image upload
            if ($request->hasFile('customer_image')) {
                // Delete old image
                if ($amcService->customer_image && File::exists(public_path($amcService->customer_image))) {
                    File::delete(public_path($amcService->customer_image));
                }

                $file = $request->file('customer_image');
                $filename = time() . '_customer.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/amc/customers'), $filename);
                $amcService->customer_image = 'uploads/crm/amc/customers/' . $filename;
            }

            // AMC Details
            $amcService->amc_plan_id = $request->amc_plan_id;
            $amcService->plan_duration = $request->plan_duration;
            $amcService->plan_start_date = $request->plan_start_date;

            // Calculate end date based on duration
            if ($request->plan_start_date && $request->plan_duration) {
                $startDate = \Carbon\Carbon::parse($request->plan_start_date);
                $duration = (int) filter_var($request->plan_duration, FILTER_SANITIZE_NUMBER_INT);
                $amcService->plan_end_date = $startDate->addMonths($duration)->format('Y-m-d');
            }

            $amcService->priority_level = $request->priority_level;
            $amcService->additional_notes = $request->additional_notes;
            $amcService->total_amount = $request->total_amount ?? 0;
            $amcService->status = $request->status ?? $amcService->status;
            $amcService->save();

            // Update Branches - keep existing, add new
            $existingBranchIds = [];

            // Update existing branches
            if ($request->has('existing_branches')) {
                foreach ($request->existing_branches as $branchData) {
                    if (isset($branchData['id'])) {
                        $branch = AmcBranch::find($branchData['id']);
                        if ($branch && $branch->amc_service_id == $amcService->id) {
                            // Update branch data
                            $branch->branch_name = $branchData['branch_name'];
                            $branch->address_line1 = $branchData['address_line1'];
                            $branch->address_line2 = $branchData['address_line2'] ?? null;
                            $branch->city = $branchData['city'];
                            $branch->state = $branchData['state'];
                            $branch->pincode = $branchData['pincode'];
                            $branch->contact_person = $branchData['contact_person'] ?? null;
                            $branch->contact_no = $branchData['contact_no'] ?? null;
                            $branch->save();

                            $existingBranchIds[] = $branch->id;
                        }
                    }
                }
            }

            // Add new branches
            if ($request->has('branches')) {
                foreach ($request->branches as $branchData) {
                    $branch = new AmcBranch;
                    $branch->amc_service_id = $amcService->id;
                    $branch->branch_name = $branchData['branch_name'];
                    $branch->address_line1 = $branchData['address_line1'];
                    $branch->address_line2 = $branchData['address_line2'] ?? null;
                    $branch->city = $branchData['city'];
                    $branch->state = $branchData['state'];
                    $branch->pincode = $branchData['pincode'];
                    $branch->contact_person = $branchData['contact_person'] ?? null;
                    $branch->contact_no = $branchData['contact_no'] ?? null;
                    $branch->save();

                    $existingBranchIds[] = $branch->id;
                }
            }

            // Delete branches that were removed
            $amcService->branches()->whereNotIn('id', $existingBranchIds)->delete();

            // Update Products - keep existing, add new
            $existingProductIds = [];

            // Update existing products
            if ($request->has('existing_products')) {
                foreach ($request->existing_products as $productData) {
                    if (isset($productData['id'])) {
                        $product = AmcProduct::find($productData['id']);
                        if ($product && $product->amc_service_id == $amcService->id) {
                            // Update product data
                            $product->product_name = $productData['product_name'];
                            $product->product_type = $productData['product_type'] ?? null;
                            $product->product_brand = $productData['product_brand'] ?? null;
                            $product->model_no = $productData['model_no'] ?? null;
                            $product->serial_no = $productData['serial_no'] ?? null;
                            $product->purchase_date = $productData['purchase_date'] ?? null;
                            $product->warranty_status = $productData['warranty_status'] ?? null;
                            $product->amc_branch_id = $productData['branch_id'] ?? null;
                            $product->save();

                            $existingProductIds[] = $product->id;
                        }
                    }
                }
            }

            // Add new products
            if ($request->has('products')) {
                foreach ($request->products as $productData) {
                    $product = new AmcProduct;
                    $product->amc_service_id = $amcService->id;
                    $product->amc_branch_id = $productData['branch_id'] ?? null;
                    $product->product_name = $productData['product_name'];
                    $product->product_type = $productData['product_type'] ?? null;
                    $product->product_brand = $productData['product_brand'] ?? null;
                    $product->model_no = $productData['model_no'] ?? null;
                    $product->serial_no = $productData['serial_no'] ?? null;
                    $product->purchase_date = $productData['purchase_date'] ?? null;
                    $product->warranty_status = $productData['warranty_status'] ?? null;
                    $product->save();

                    $existingProductIds[] = $product->id;
                }
            }

            // Delete products that were removed (and their images)
            $removedProducts = $amcService->products()->whereNotIn('id', $existingProductIds)->get();
            foreach ($removedProducts as $removedProduct) {
                if ($removedProduct->product_image && File::exists(public_path($removedProduct->product_image))) {
                    File::delete(public_path($removedProduct->product_image));
                }
            }
            $amcService->products()->whereNotIn('id', $existingProductIds)->delete();

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'AMC Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Something went wrong: ' . $e->getMessage())->withInput();
        }
    }

    public function destroy_amc($id)
    {
        try {
            $amcService = AmcService::findOrFail($id);

            // Delete associated images
            if ($amcService->profile_image && File::exists(public_path($amcService->profile_image))) {
                File::delete(public_path($amcService->profile_image));
            }

            if ($amcService->customer_image && File::exists(public_path($amcService->customer_image))) {
                File::delete(public_path($amcService->customer_image));
            }

            // Delete product images
            foreach ($amcService->products as $product) {
                if ($product->product_image && File::exists(public_path($product->product_image))) {
                    File::delete(public_path($product->product_image));
                }
            }

            // Delete the AMC service (cascade will delete branches and products)
            $amcService->delete();

            return redirect()->route('service-request.index')->with('success', 'AMC Request deleted successfully.');
        } catch (\Exception $e) {
            return back()->with('error', 'Something went wrong: ' . $e->getMessage());
        }
    }

    // API method to fetch AMC plan details
    public function getAmcPlanDetails($id)
    {
        try {
            $amcPlan = AMC::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $amcPlan,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Plan not found',
            ], 404);
        }
    }

    /**
     * Assign engineer(s) to AMC service
     */
    public function assignEngineer(Request $request)
    {
        // Remove engineer_id if assignment_type is Group to avoid validation error
        if ($request->assignment_type === 'Group') {
            $request->request->remove('engineer_id');
        }
        $validator = Validator::make($request->all(), [
            'amc_service_id' => 'required|exists:amc_services,id',
            'assignment_type' => 'required|in:Individual,Group',
            'engineer_id' => 'required_if:assignment_type,Individual|exists:engineers,id',
            'group_name' => 'required_if:assignment_type,Group',
            'engineer_ids' => 'required_if:assignment_type,Group|array',
            'engineer_ids.*' => 'exists:engineers,id',
            'supervisor_id' => 'required_if:assignment_type,Group|exists:engineers,id',
        ]);
        // Additional string validation for group_name only if Group assignment
        if ($request->assignment_type === 'Group' && isset($request->group_name) && ! is_string($request->group_name)) {
            return response()->json([
                'success' => false,
                'message' => 'The group name must be a string.',
            ], 400);
        }

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 400);
        }

        try {
            DB::beginTransaction();

            // Deactivate previous assignments
            AmcEngineerAssignment::where('amc_service_id', $request->amc_service_id)
                ->update(['status' => 'Inactive']);

            if ($request->assignment_type === 'Individual') {
                // Individual assignment
                $assignment = AmcEngineerAssignment::create([
                    'amc_service_id' => $request->amc_service_id,
                    'assignment_type' => 'Individual',
                    'engineer_id' => $request->engineer_id,
                    'status' => 'Active',
                    'assigned_at' => now(),
                ]);

                $engineer = Engineer::find($request->engineer_id);
                $message = 'Engineer ' . $engineer->first_name . ' ' . $engineer->last_name . ' assigned successfully';
            } else {
                // Group assignment
                $assignment = AmcEngineerAssignment::create([
                    'amc_service_id' => $request->amc_service_id,
                    'assignment_type' => 'Group',
                    'group_name' => $request->group_name,
                    'supervisor_id' => $request->supervisor_id,
                    'status' => 'Active',
                    'assigned_at' => now(),
                ]);

                // Add group members
                foreach ($request->engineer_ids as $engineerId) {
                    AmcGroupEngineer::create([
                        'assignment_id' => $assignment->id,
                        'engineer_id' => $engineerId,
                        'is_supervisor' => ($engineerId == $request->supervisor_id),
                    ]);
                }

                $message = 'Group "' . $request->group_name . '" assigned successfully with ' . count($request->engineer_ids) . ' engineers';
            }

            DB::commit();

            // Load relationships for response
            $assignment->load(['engineer', 'supervisor', 'groupEngineers']);

            return response()->json([
                'success' => true,
                'message' => $message,
                'assignment' => $assignment,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error assigning engineer: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function addBranch(Request $request)
    {
        $branch = AmcBranch::create($request->all());

        return response()->json($branch);
    }

    public function addProduct(Request $request)
    {
        $product = AmcProduct::create($request->all());

        return response()->json($product);
    }

    // ==================== Non-AMC Service Request CRUD Methods ====================

    public function create_non_amc()
    {
        return redirect()->route('quick-service-requests.create');
    }

    public function store_non_amc(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'products' => 'required|array|min:1',
            'products.*.product_name' => 'required|string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            // Create Non-AMC Service
            $nonAmcService = new NonAmcService;
            $nonAmcService->first_name = $request->first_name;
            $nonAmcService->last_name = $request->last_name;
            $nonAmcService->phone = $request->phone;
            $nonAmcService->email = $request->email;
            $nonAmcService->dob = $request->dob;
            $nonAmcService->gender = $request->gender;
            $nonAmcService->customer_type = $request->customer_type ?? 'Individual';
            $nonAmcService->source_type = $request->source_type_label ?? 'admin_panel';

            // Address Information
            $nonAmcService->address_line1 = $request->address_line1;
            $nonAmcService->address_line2 = $request->address_line2;
            $nonAmcService->city = $request->city;
            $nonAmcService->state = $request->state;
            $nonAmcService->country = $request->country;
            $nonAmcService->pincode = $request->pincode;

            // Company Information
            $nonAmcService->company_name = $request->company_name;
            $nonAmcService->branch_name = $request->branch_name;
            $nonAmcService->gst_no = $request->gst_no;
            $nonAmcService->pan_no = $request->pan_no;

            // Handle profile image upload
            if ($request->hasFile('profile_image')) {
                $file = $request->file('profile_image');
                $filename = time() . '_profile_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/non-amc/profiles'), $filename);
                $nonAmcService->profile_image = 'uploads/crm/non-amc/profiles/' . $filename;
            }

            // Handle customer image upload
            if ($request->hasFile('customer_image')) {
                $file = $request->file('customer_image');
                $filename = time() . '_customer_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/non-amc/customers'), $filename);
                $nonAmcService->customer_image = 'uploads/crm/non-amc/customers/' . $filename;
            }

            $nonAmcService->service_type = $request->service_type ?? 'Offline';
            $nonAmcService->priority_level = $request->priority_level;
            $nonAmcService->additional_notes = $request->additional_notes;
            $nonAmcService->total_amount = $request->total_amount ?? 0;
            $nonAmcService->status = 'Pending';
            $nonAmcService->created_by = Auth::id();
            $nonAmcService->save();

            // Create Products
            if ($request->has('products')) {
                foreach ($request->products as $productData) {
                    $product = new NonAmcProduct;
                    $product->non_amc_service_id = $nonAmcService->id;
                    $product->product_name = $productData['product_name'];
                    $product->product_type = $productData['product_type'] ?? null;
                    $product->product_brand = $productData['product_brand'] ?? null;
                    $product->model_no = $productData['model_no'] ?? null;
                    $product->serial_no = $productData['serial_no'] ?? null;
                    $product->purchase_date = $productData['purchase_date'] ?? null;
                    $product->issue_type = $productData['issue_type'] ?? null;
                    $product->issue_description = $productData['issue_description'] ?? null;
                    $product->warranty_status = $productData['warranty_status'] ?? 'Unknown';

                    // Handle product image upload
                    if (isset($productData['product_image']) && $productData['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                        $file = $productData['product_image'];
                        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                        $file->move(public_path('uploads/crm/non-amc/products'), $filename);
                        $product->product_image = 'uploads/crm/non-amc/products/' . $filename;
                    }

                    $product->save();
                }
            }

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'Non-AMC Service Request created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Something went wrong: ' . $e->getMessage())->withInput();
        }
    }

    public function view_non_amc($id)
    {
        return redirect()->route('service-request.view-quick-service-request', $id);
    }

    public function edit_non_amc($id)
    {
        return redirect()->route('service-request.view-quick-service-request', $id);
    }

    public function update_non_amc(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $nonAmcService = NonAmcService::findOrFail($id);

            // Update Non-AMC Service
            $nonAmcService->first_name = $request->first_name;
            $nonAmcService->last_name = $request->last_name;
            $nonAmcService->phone = $request->phone;
            $nonAmcService->email = $request->email;
            $nonAmcService->dob = $request->dob;
            $nonAmcService->gender = $request->gender;
            $nonAmcService->customer_type = $request->customer_type ?? 'Individual';

            // Address Information
            $nonAmcService->address_line1 = $request->address_line1;
            $nonAmcService->address_line2 = $request->address_line2;
            $nonAmcService->city = $request->city;
            $nonAmcService->state = $request->state;
            $nonAmcService->country = $request->country;
            $nonAmcService->pincode = $request->pincode;

            // Company Information
            $nonAmcService->company_name = $request->company_name;
            $nonAmcService->branch_name = $request->branch_name;
            $nonAmcService->gst_no = $request->gst_no;
            $nonAmcService->pan_no = $request->pan_no;

            // Handle profile image upload
            if ($request->hasFile('profile_image')) {
                // Delete old image
                if ($nonAmcService->profile_image && File::exists(public_path($nonAmcService->profile_image))) {
                    File::delete(public_path($nonAmcService->profile_image));
                }

                $file = $request->file('profile_image');
                $filename = time() . '_profile_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/non-amc/profiles'), $filename);
                $nonAmcService->profile_image = 'uploads/crm/non-amc/profiles/' . $filename;
            }

            // Handle customer image upload
            if ($request->hasFile('customer_image')) {
                // Delete old image
                if ($nonAmcService->customer_image && File::exists(public_path($nonAmcService->customer_image))) {
                    File::delete(public_path($nonAmcService->customer_image));
                }

                $file = $request->file('customer_image');
                $filename = time() . '_customer_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/crm/non-amc/customers'), $filename);
                $nonAmcService->customer_image = 'uploads/crm/non-amc/customers/' . $filename;
            }

            $nonAmcService->service_type = $request->service_type ?? 'Offline';
            $nonAmcService->priority_level = $request->priority_level;
            $nonAmcService->additional_notes = $request->additional_notes;
            $nonAmcService->total_amount = $request->total_amount ?? 0;

            // Handle status change
            $oldStatus = $nonAmcService->status;
            $newStatus = $request->status ?? $nonAmcService->status;

            // If changing status from Pending to something else, clear assigned engineer
            if ($oldStatus === 'Pending' && $newStatus !== 'Pending') {
                // Status is being changed from Pending - engineer can now be assigned
                // But don't auto-assign, just allow it
            }

            // If changing status back to Pending, clear engineer assignment
            if ($oldStatus !== 'Pending' && $newStatus === 'Pending') {
                // Clear engineer assignment when status changes to Pending
                if ($nonAmcService->assigned_engineer_id) {
                    $nonAmcService->previous_engineer_id = $nonAmcService->assigned_engineer_id;
                    $nonAmcService->assigned_engineer_id = null;

                    // Mark active assignments as inactive
                    NonAmcEngineerAssignment::where('non_amc_service_id', $nonAmcService->id)
                        ->where('status', 'Active')
                        ->update(['status' => 'Inactive']);
                }
            }

            $nonAmcService->status = $newStatus;
            $nonAmcService->save();

            // Update Products - keep existing, add new
            $existingProductIds = [];

            // Update existing products
            if ($request->has('existing_products')) {
                foreach ($request->existing_products as $productData) {
                    if (isset($productData['id'])) {
                        $product = NonAmcProduct::find($productData['id']);
                        if ($product && $product->non_amc_service_id == $nonAmcService->id) {
                            $existingProductIds[] = $product->id;
                            // Existing products are kept as-is, no update needed
                        }
                    }
                }
            }

            // Add new products
            if ($request->has('products')) {
                foreach ($request->products as $productData) {
                    $product = new NonAmcProduct;
                    $product->non_amc_service_id = $nonAmcService->id;
                    $product->product_name = $productData['product_name'];
                    $product->product_type = $productData['product_type'] ?? null;
                    $product->product_brand = $productData['product_brand'] ?? null;
                    $product->model_no = $productData['model_no'] ?? null;
                    $product->serial_no = $productData['serial_no'] ?? null;
                    $product->purchase_date = $productData['purchase_date'] ?? null;
                    $product->issue_type = $productData['issue_type'] ?? null;
                    $product->issue_description = $productData['issue_description'] ?? null;
                    $product->warranty_status = $productData['warranty_status'] ?? 'Unknown';

                    // Handle product image upload
                    if (isset($productData['product_image']) && $productData['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                        $file = $productData['product_image'];
                        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                        $file->move(public_path('uploads/crm/non-amc/products'), $filename);
                        $product->product_image = 'uploads/crm/non-amc/products/' . $filename;
                    }

                    $product->save();
                    $existingProductIds[] = $product->id;
                }
            }

            // Delete products that were removed (and their images)
            $removedProducts = $nonAmcService->products()->whereNotIn('id', $existingProductIds)->get();
            foreach ($removedProducts as $removedProduct) {
                if ($removedProduct->product_image && File::exists(public_path($removedProduct->product_image))) {
                    File::delete(public_path($removedProduct->product_image));
                }
            }
            $nonAmcService->products()->whereNotIn('id', $existingProductIds)->delete();

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'Non-AMC Service Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Something went wrong: ' . $e->getMessage())->withInput();
        }
    }

    public function destroy_non_amc($id)
    {
        try {
            $nonAmcService = NonAmcService::findOrFail($id);

            // Delete associated images
            if ($nonAmcService->profile_image && File::exists(public_path($nonAmcService->profile_image))) {
                File::delete(public_path($nonAmcService->profile_image));
            }

            if ($nonAmcService->customer_image && File::exists(public_path($nonAmcService->customer_image))) {
                File::delete(public_path($nonAmcService->customer_image));
            }

            // Delete product images
            foreach ($nonAmcService->products as $product) {
                if ($product->product_image && File::exists(public_path($product->product_image))) {
                    File::delete(public_path($product->product_image));
                }
            }

            // Delete the service (products will be cascade deleted)
            $nonAmcService->delete();

            return redirect()->route('service-request.index')->with('success', 'Non-AMC Service Request deleted successfully.');
        } catch (\Exception $e) {
            return back()->with('error', 'Error deleting service request: ' . $e->getMessage());
        }
    }

    /**
     * Update/Transfer engineer for NON AMC service
     */
    public function updateNonAmcEngineer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'non_amc_service_id' => 'required|exists:non_amc_services,id',
            'engineer_id' => 'required|exists:engineers,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();
        try {
            $nonAmcService = NonAmcService::findOrFail($request->non_amc_service_id);

            // Check if status is pending
            if (! $nonAmcService->canAssignEngineer()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Engineer cannot be assigned while status is Pending. Please change the status first.',
                ], 422);
            }

            // Get previous active assignment to mark as transferred
            $previousAssignment = NonAmcEngineerAssignment::where('non_amc_service_id', $request->non_amc_service_id)
                ->where('status', 'Active')
                ->first();

            // Create new assignment
            $assignment = NonAmcEngineerAssignment::create([
                'non_amc_service_id' => $request->non_amc_service_id,
                'assignment_type' => 'Individual',
                'engineer_id' => $request->engineer_id,
                'status' => 'Active',
                'assigned_at' => now(),
            ]);

            // Mark previous assignment as transferred if exists
            if ($previousAssignment) {
                $previousAssignment->update([
                    'status' => 'Transferred',
                    'transferred_to' => $assignment->id,
                    'transferred_at' => now(),
                ]);

                // Update previous_engineer_id in service
                $nonAmcService->previous_engineer_id = $previousAssignment->engineer_id;
            }

            // Update the service with new assigned engineer
            $nonAmcService->assigned_engineer_id = $request->engineer_id;
            $nonAmcService->save();

            DB::commit();

            $engineer = Engineer::find($request->engineer_id);

            return response()->json([
                'success' => true,
                'message' => 'Engineer ' . $engineer->first_name . ' ' . $engineer->last_name . ' updated successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error($e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ---------------------------------------------------------- AMC Service Request Methods -----------------------------------------------------------

    public function createAmcServiceRequest()
    {
        // Get active AMC plans
        $amcService = AmcPlan::whereIn('status', ['active', 'crm_active'])->get(); // CRM: public + CRM-only plans
        // Prepare options for dropdown
        $amcServiceOptions = $amcService->pluck('plan_name', 'id')->prepend('--Select AMC Service--', '');

        // Get active categories
        $categories = ParentCategory::where('status', 'active')
            ->pluck('name', 'id');

        // Get active brands
        $brands = Brand::where('status', 'active')
            ->pluck('name', 'id');

        // Get all customers
        $customers = Customer::all();

        return view('crm/service-request/create-amc', compact(
            'amcService',
            'amcServiceOptions',
            'customers',
            'categories',
            'brands'
        ));
    }

    public function storeAmcServiceRequest(Request $request)
    {
        $request->validate([
            'context' => 'nullable|in:amc,service_request',
            'email' => 'required|email',
            'amc_plan_id' => 'required|exists:amc_plans,id',
            'amc_type' => 'nullable|in:remote,onsite',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string',
        ]);

        // New CRM-created AMC customers need credentials for the customer portal.
        // Existing customers keep their current password and are never overwritten.
        $existingCustomer = Customer::where('email', $request->email)->first();
        if (! $existingCustomer && ! $request->filled('customer_password')) {
            return back()->withErrors([
                'customer_password' => 'Customer password is required for a new AMC customer.',
            ])->withInput();
        }
        if ($request->filled('customer_password') && strlen($request->customer_password) < 6) {
            return back()->withErrors([
                'customer_password' => 'Customer password must be at least 6 characters.',
            ])->withInput();
        }

        try {

            // 1. Check if customer exists
            $customer = $existingCustomer;

            DB::beginTransaction();
            if (! $customer) {
                // Create new customer
                $customer = Customer::create([
                    'customer_code' => $this->generateCustomerCode(),
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                    'password' => $request->customer_password,
                    'customer_type' => 'amc',
                    'source_type' => 'admin_panel',
                    'status' => 'active',
                ]);

                // Store customer address
                $customerAddress = CustomerAddressDetail::create([
                    'customer_id' => $customer->id,
                    'branch_name' => $request->branch_name,
                    'address1' => $request->address1,
                    'address2' => $request->address2,
                    'country' => $request->country,
                    'state' => $request->state,
                    'city' => $request->city,
                    'pincode' => $request->pincode,
                ]);

                // Store company details
                CustomerCompanyDetail::create($this->companyDetails($request, $customer));
            } else {
                // A legacy/CRM customer may not have a portal password yet.
                // Set it only when the account has no password; never replace an existing one.
                if (blank($customer->password) && $request->filled('customer_password')) {
                    $customer->password = $request->customer_password;
                    $customer->save();
                }
            }

            // Reuse the customer's existing address when the customer already exists.
            $customerAddress = $customerAddress ?? CustomerAddressDetail::where('customer_id', $customer->id)
                ->latest('id')
                ->first();

            // 2. Store service request
            $uniqRequestId = uniqid('SR-'); // Generate unique request ID with prefix

            $amcPlan = AmcPlan::findOrFail($request->amc_plan_id);

            $createAmc = $request->service_type == 'amc' && $request->input('context') === 'amc';
            if ($createAmc) {
                $amc = Amc::create([
                    'request_id' => $uniqRequestId,
                    'service_type' => $request->service_type,
                    'amc_type' => $request->amc_type ?? ($amcPlan->support_type === 'remote' ? 'remote' : 'onsite'),
                    'customer_id' => $customer->id,
                    'customer_address_id' => $customerAddress->id ?? null,
                    'amc_plan_id' => $request->amc_plan_id,
                    'request_date' => now(),
                    'request_source' => 'system',
                    'status' => 'active',
                    'created_by' => Auth::id(),
                ]);
            } else {
                $serviceRequest = ServiceRequest::create([
                    'request_id' => $uniqRequestId,
                    'service_type' => $request->service_type,
                    'customer_id' => $customer->id,
                    'customer_address_id' => $customerAddress->id ?? null,
                    'request_date' => now()->addDays(5), // after 5 days of current date
                    'request_source' => 'system',
                    'visit_date' => $request->visit_date,
                    'reschedule_date' => null,
                    'created_by' => Auth::id(),
                    'is_engineer_assigned' => 'not_assigned',
                    'status' => 'active',
                    'amc_status' => 'active',
                    'amc_plan_id' => $request->amc_plan_id,
                ]);
            }

            // Calculate the month gap between visits as an integer (avoid fractional months)
            $monthGapFloat = intval($amcPlan->duration) / max(1, intval($amcPlan->total_visits));
            $monthGap = (int) round($monthGapFloat);

            // Ensure we have a Carbon instance for dates
            $startVisitDate = $request->visit_date ? \Carbon\Carbon::parse($request->visit_date) : \Carbon\Carbon::now();

            // An AMC contract's first visit is on its start (visit) date, so every visit
            // falls inside the contract period. A service request already is the first
            // visit, so its follow-up visits start one gap later.
            $nextVisitDate = $createAmc ? $startVisitDate->copy() : $startVisitDate->copy()->addMonths($monthGap);

            $scheduleOwner = $createAmc ? $amc : $serviceRequest;
            for ($visitNumber = 1; $visitNumber <= (int) $amcPlan->total_visits; $visitNumber++) {
                // Create a service request visit for each visit
                $scheduleOwner->amcScheduleMeetings()->create([
                    'scheduled_at' => $nextVisitDate,
                    'completed_at' => null,
                    'remarks' => null,
                    'report' => null,
                    'visits_count' => $visitNumber,
                    'status' => 'scheduled',
                ]);

                // Update the next visit date for the next iteration
                $nextVisitDate = $nextVisitDate->addMonths($monthGap);
            }

            // 3. Store products
            foreach ($request->products as $product) {
                if ($createAmc) {
                    AmcProduct::create([
                        'amc_id' => $amc->id,
                        'name' => $product['product_name'] ?? 'N/A',
                        'type' => $product['product_type'] ?? 'N/A',
                        'model_no' => $product['model_no'] ?? 'N/A',
                        'sku' => $product['sku'] ?? null,
                        'hsn' => $product['hsn'] ?? null,
                        'purchase_date' => $product['purchase_date'] ?? 'N/A',
                        // The form posts the brand id; store the brand name so it reads correctly everywhere.
                        'brand' => is_numeric($product['product_brand'] ?? null)
                            ? (Brand::whereKey($product['product_brand'])->value('name') ?? $product['product_brand'])
                            : ($product['product_brand'] ?? 'N/A'),
                        'description' => $product['issue_description'] ?? 'N/A',
                    ]);
                } else {
                    $serviceRequest->products()->create([
                        'service_requests_id' => $serviceRequest->id,
                        // AMC plans belong to the parent request, not covered_items.
                        'item_code_id' => null,

                        'name' => $product['product_name'] ?? 'N/A',
                        'type' => $product['product_type'] ?? 'N/A',
                        'model_no' => $product['model_no'] ?? 'N/A',
                        'sku' => $product['sku'] ?? 'N/A',
                        'hsn' => $product['hsn'] ?? 'N/A',

                        'purchase_date' => $product['purchase_date'] ?? 'N/A',
                        'brand' => $product['product_brand'] ?? 'N/A',
                        'description' => $product['issue_description'] ?? 'N/A',
                        'service_charge' => $product['price'] ?? '100',
                    ]);
                }
            }

            DB::commit();

            return redirect()->route($createAmc ? 'amcs-lists.index' : 'service-request.index')
                ->with('success', 'Service request created successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Error creating service request: ' . $e->getMessage());
        }
    }

    public function viewAmcServiceRequest($id)
    {
        $request = ServiceRequest::with([
            'customer',
            'customerAddress',
            'customerCompany',
            'customerPan',
            'products.itemCode',
            'parentCategorie',
            'amcPlan',
            'activeAssignment.engineer',
            // 'activeAssignment.groupEngineers',
            'activeAssignment.transferredTo',
            'inactiveAssignments.engineer',
            // 'inactiveAssignments.groupEngineers',
            'inactiveAssignments.transferredTo',
            'amcScheduleMeetings.activeAssignment.engineer',
            'amcScheduleMeetings.remoteSupportJob.engineer',
        ])->findOrFail($id);

        $engineers = Staff::where('staff_role', 'engineer')->where('status', 'active')->get();
        $deliveryMen = Staff::where('staff_role', 'delivery_man')->where('status', 'active')->get();

        // Device intake box (photos and pickup slip)
        $intakePickups = ServiceRequestProductPickup::with('serviceRequestProduct')->where('request_id', $request->id)
            ->whereIn('status', ServiceRequestProductPickup::COLLECTED)->get();

        return view('crm/service-request/view-amc-service-request', compact('request', 'engineers', 'deliveryMen', 'intakePickups') + ['caseHistory' => app(\App\Services\CaseHistory::class)->for($request)]);
    }

    public function editAmcServiceRequest($id, $service_type)
    {
        try {
            $request = ServiceRequest::with([
                'customer.addressDetails',
                'customer.companyDetails',
                'customer.panCardDetails',
                'products',
                'parentCategorie',
            ])->findOrFail($id);

            $service_type = $service_type;

            // same data as create
            if ($service_type != 'amc') {
                $quickService = CoveredItem::where('service_type', $service_type)->get(); // Collection
                $quickServiceOptions = $quickService
                    ->pluck('service_name', 'id', 'service_charge')
                    ->prepend('--Select Quick Service--', 0);
            } else {
                $quickService = AmcPlan::whereIn('status', ['active', 'crm_active'])->get(); // CRM: public + CRM-only plans
                $quickServiceOptions = $quickService
                    ->pluck('plan_name', 'id', 'price')
                    ->prepend('--Select AMC Service--', 0);
            }

            $quickServicePrices = $quickService->pluck('service_charge', 'id');
            // dd($quickServicePrices, $quickServiceOptions);

            $categories = ParentCategory::where('status', 'active')
                ->pluck('name', 'id');

            $brands = Brand::where('status', 'active')
                ->pluck('name', 'id');

            $customers = Customer::all();

            return view('crm/service-request/edit-quick-service-request', compact(
                'request',
                'quickService',
                'quickServiceOptions',
                'quickServicePrices',
                'customers',
                'categories',
                'brands',
                'service_type'
            ));
        } catch (\Exception $e) {
            return redirect()
                ->route('service-request.index')
                ->with('error', 'Quick Service Request not found: ' . $e->getMessage());
        }
    }

    public function updateAmcServiceRequest(Request $request, $id)
    {
        // Basic validation
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string|max:255',
        ]);

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::findOrFail($id);

            // Update service request
            $serviceRequest->update([
                'amc_plan_id' => $request->amc_plan_id,
                'price' => $request->price,
            ]);

            // Update products
            foreach ($request->products as $index => $productData) {
                if (isset($serviceRequest->products[$index])) {
                    $product = $serviceRequest->products[$index];
                    $product->update([
                        'name' => $productData['product_name'],
                        'type' => $productData['product_type'] ?? null,
                        'brand' => $productData['product_brand'] ?? null,
                        'model_no' => $productData['model_no'] ?? null,
                        'hsn' => $productData['hsn'] ?? null,
                        'purchase_date' => $productData['purchase_date'] ?? null,
                        'issue_description' => $productData['issue_description'] ?? null,
                    ]);
                }
            }

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'AMC Service Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Error updating AMC Service Request: ' . $e->getMessage())->withInput();
        }
    }

    // ---------------------------------------------------------- Installation Service Request Methods -----------------------------------------------------------

    public function createInstallationServiceRequest()
    {
        $installationService = CoveredItem::where('service_type', 'installation')->where('status', 'active')->get(); // Get as Collection
        $installationServiceOptions = $installationService->pluck('service_name', 'id')->prepend('--Select Installation Service--', 0);

        $categories = ParentCategory::where('status', 'active')
            ->pluck('name', 'id');
        $brands = Brand::where('status', 'active')->pluck('name', 'id');
        $customers = Customer::all();
        // dd($repairingService);

        return view('crm/service-request/create-installation', compact('installationService', 'installationServiceOptions', 'customers', 'categories', 'brands'));
    }

    public function storeInstallationServiceRequest(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string',
            // Add other validations as needed
        ]);

        // 1. Check if customer exists
        $customer = Customer::where('email', $request->email)->first();

        try {
            DB::beginTransaction();
            if (! $customer) {
                // Create new customer
                $customer = Customer::create([
                    'customer_code' => $this->generateCustomerCode(),
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                    'customer_type' => 'non_amc',
                    'source_type' => 'admin_panel',
                ]);

                // Store customer address
                $newAddress = CustomerAddressDetail::create([
                    'customer_id' => $customer->id,
                    'branch_name' => $request->branch_name,
                    'address1' => $request->address1,
                    'address2' => $request->address2,
                    'country' => $request->country,
                    'state' => $request->state,
                    'city' => $request->city,
                    'pincode' => $request->pincode,
                ]);

                // Store company details
                CustomerCompanyDetail::create($this->companyDetails($request, $customer));
            }
            // dd($request->service_type);

            // 2. Store service request
            $serviceRequest = ServiceRequest::create([
                'request_id' => $this->generateServiceId(),
                'service_type' => 'installation',
                'customer_id' => $customer->id,
                'customer_address_id' => $newAddress->id ?? $this->addressIdFor($customer, $request->customer_address_id),
                'request_date' => now(),
                'request_source' => 'system',
                'created_by' => Auth::id(),
            ]);

            // 3. Store products
            foreach ($request->products as $product) {
                $imagePath = null;
                if (isset($product['product_image']) && $product['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                    $imagePath = $product['product_image']->store('service-request-images', 'public');
                }

                ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $product['product_name'],
                    'type' => $product['product_type'],
                    'brand' => $product['product_brand'],
                    'model_no' => $product['model_no'] ?? null,
                    'hsn' => $product['hsn'] ?? null,
                    'purchase_date' => $product['purchase_date'] ?? null,
                    'item_code_id' => $product['installation_service_id'] ?? null,
                    'service_charge' => $product['price'] ?? null,
                    'description' => $product['issue_description'] ?? null,
                    'images' => $imagePath ?? null,
                ]);
            }

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'Service request created successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Error creating service request: ' . $e->getMessage());
        }
    }

    public function viewInstallationServiceRequest($id)
    {
        $request = ServiceRequest::with([
            'customer',
            'customerAddress',
            'customerCompany',
            'customerPan',
            'products.itemCode',
            'parentCategorie',
            'activeAssignment.engineer',
            'activeAssignment.groupEngineers',
            'activeAssignment.transferredTo',
            'inactiveAssignments.engineer',
            'inactiveAssignments.groupEngineers',
            'inactiveAssignments.transferredTo',
        ])->findOrFail($id);
        $engineers = Staff::where('staff_role', 'engineer')->where('status', 'active')->get();

        return view('crm/service-request/view-installation-service-request', compact('request', 'engineers'));
    }

    public function editInstallationServiceRequest($id)
    {
        try {
            $request = ServiceRequest::with([
                'customer.addressDetails',
                'customer.companyDetails',
                'customer.panCardDetails',
                'products',
                'parentCategorie',
            ])->findOrFail($id);
            // dd($request);

            // same data as create
            $installationService = CoveredItem::where('service_type', 'installation')->get(); // Collection
            $installationServiceOptions = $installationService
                ->pluck('service_name', 'id', 'service_charge')
                ->prepend('--Select Installation Service--', 0);

            $installationServicePrices = $installationService->pluck('service_charge', 'id');
            // dd($quickServicePrices, $quickServiceOptions);

            $categories = ParentCategory::where('status', 'active')
                ->pluck('name', 'id');

            $brands = Brand::where('status', 'active')
                ->pluck('name', 'id');

            $customers = Customer::all();

            return view('crm/service-request/edit-installation-service-request', compact(
                'request',
                'installationService',
                'installationServiceOptions',
                'installationServicePrices',
                'customers',
                'categories',
                'brands'
            ));
        } catch (\Exception $e) {
            return redirect()
                ->route('service-request.index')
                ->with('error', 'Installation Service Request not found: ' . $e->getMessage());
        }
    }

    public function updateInstallationServiceRequest(Request $request, $id)
    {
        // Basic validation – extend as needed
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string|max:255',
        ]);

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::with(['customer', 'customerAddress', 'customerCompany', 'customerPan', 'products'])
                ->findOrFail($id);

            /*
            * 1. UPDATE / CREATE CUSTOMER (by email) + ADDRESS + COMPANY + PAN
            */
            $customer = Customer::with(['addressDetails', 'companyDetails', 'panCardDetails'])
                ->where('email', $request->email)->first();

            if ($customer) {
                $customer->update([
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                ]);
            }

            // Address
            $addr = $customer->addressDetails()->first() ?? new CustomerAddressDetail;
            $addr->branch_name = $request->branch_name;
            $addr->address1 = $request->address1;
            $addr->address2 = $request->address2;
            $addr->country = $request->country;
            $addr->state = $request->state;
            $addr->city = $request->city;
            $addr->pincode = $request->pincode;
            $addr->customer_id = $customer->id;
            $addr->save();

            // Company
            if (! empty($request->company_name) || ! empty($request->gst_no)) {
                $comp = $customer->companyDetails()->first() ?? new CustomerCompanyDetail;
                $comp->company_name = $request->company_name;
                $comp->gst_no = $request->gst_no;
                $comp->comp_address1 = $request->comp_address1;
                $comp->comp_address2 = $request->comp_address2;
                $comp->comp_country = $request->comp_country;
                $comp->comp_state = $request->comp_state;
                $comp->comp_city = $request->comp_city;
                $comp->comp_pincode = $request->comp_pincode;
                $comp->customer_id = $customer->id;
                $comp->save();
            }

            // PAN (if you use separate pan table)
            if (! empty($request->pan_number)) {
                $pan = $customer->panCardDetails()->first() ?? new CustomerPanCardDetail(['customer_id' => $customer->id]);
                $pan->pan_number = $request->pan_number;
                $pan->customer_id = $customer->id;
                $pan->save();
            }

            /*
            * 2. UPDATE SERVICE REQUEST HEADER
            */
            $serviceRequest->update([
                'customer_id' => $customer->id,
                'service_type' => 'installation',
                'request_source' => 'system',
                'request_date' => $serviceRequest->request_date ?? now(),
                'created_by' => $serviceRequest->created_by ?? Auth::id(),
                'status' => $request->status ?? $serviceRequest->status,
            ]);

            /*
            * 3. UPDATE PRODUCTS (simple strategy: delete old + recreate from form)
            *    This ensures quick_service_id + price (service_charge) are in sync.
            */
            // Update / Create products instead of deleting all and recreating.
            $existingProductIds = $serviceRequest->products()->pluck('id')->toArray();
            $incomingProductIds = [];

            foreach ($request->products as $index => $prod) {
                $imagePath = null;

                // Handle product image upload
                if (isset($prod['product_image']) && $prod['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                    $file = $prod['product_image'];
                    $imageName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $file->move(public_path('uploads/service-request-products'), $imageName);
                    $imagePath = 'uploads/service-request-products/' . $imageName;
                }

                // If an id is provided, try to update the existing product
                if (! empty($prod['id'])) {
                    $product = ServiceRequestProduct::where('id', $prod['id'])
                        ->where('service_requests_id', $serviceRequest->id)
                        ->first();

                    if ($product) {
                        $updateData = [
                            'name' => $prod['product_name'] ?? null,
                            'type' => $prod['product_type'] ?? null,
                            'brand' => $prod['product_brand'] ?? null,
                            'model_no' => $prod['model_no'] ?? null,
                            'hsn' => $prod['hsn'] ?? null,
                            'purchase_date' => $prod['purchase_date'] ?? null,
                            'item_code_id' => $prod['installation_service_id'] ?? null,
                            'service_charge' => $prod['price'] ?? null,
                            'description' => $prod['issue_description'] ?? null,
                        ];

                        if ($imagePath) {
                            if ($product->images && File::exists(public_path($product->images))) {
                                File::delete(public_path($product->images));
                            }
                            $updateData['images'] = $imagePath;
                        }

                        $product->update($updateData);
                        $incomingProductIds[] = $product->id;

                        continue;
                    }
                }

                // Otherwise create a new product
                $new = ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $prod['product_name'] ?? null,
                    'type' => $prod['product_type'] ?? null,
                    'brand' => $prod['product_brand'] ?? null,
                    'model_no' => $prod['model_no'] ?? null,
                    'hsn' => $prod['hsn'] ?? null,
                    'purchase_date' => $prod['purchase_date'] ?? null,
                    'item_code_id' => $prod['installation_service_id'] ?? null,
                    'service_charge' => $prod['price'] ?? null,
                    'description' => $prod['issue_description'] ?? null,
                    'images' => $imagePath,
                ]);

                $incomingProductIds[] = $new->id;
            }

            // Delete any products that were removed in the request
            $toDelete = array_diff($existingProductIds, $incomingProductIds);
            if (! empty($toDelete)) {
                $productsToDelete = ServiceRequestProduct::whereIn('id', $toDelete)->get();
                foreach ($productsToDelete as $p) {
                    if ($p->images && File::exists(public_path($p->images))) {
                        File::delete(public_path($p->images));
                    }
                    $p->delete();
                }
            }

            DB::commit();

            return redirect()
                ->route('service-request.view-installation-service-request', $serviceRequest->id)
                ->with('success', 'Installation Service Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Error updating Quick Service Request: ' . $e->getMessage())
                ->withInput();
        }
    }

    // ---------------------------------------------------------- Repairing Service Request Methods -----------------------------------------------------------

    public function createRepairingServiceRequest()
    {
        $repairingService = CoveredItem::where('service_type', 'repair')->where('status', 'active')->get(); // Get as Collection
        $repairingServiceOptions = $repairingService->pluck('service_name', 'id')->prepend('--Select Repairing Service--', 0);

        $categories = ParentCategory::where('status', 'active')
            ->pluck('name', 'id');
        $brands = Brand::where('status', 'active')->pluck('name', 'id');
        $customers = Customer::all();
        // dd($repairingService);

        return view('crm/service-request/create-repairing', compact('repairingService', 'repairingServiceOptions', 'customers', 'categories', 'brands'));
    }

    public function storeRepairingServiceRequest(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string',
            // Add other validations as needed
        ]);

        // 1. Check if customer exists
        $customer = Customer::where('email', $request->email)->first();

        try {
            DB::beginTransaction();
            if (! $customer) {
                // Create new customer
                $customer = Customer::create([
                    'customer_code' => $this->generateCustomerCode(),
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                    'customer_type' => 'non_amc',
                    'source_type' => 'admin_panel',
                ]);

                // Store customer address
                $newAddress = CustomerAddressDetail::create([
                    'customer_id' => $customer->id,
                    'branch_name' => $request->branch_name,
                    'address1' => $request->address1,
                    'address2' => $request->address2,
                    'country' => $request->country,
                    'state' => $request->state,
                    'city' => $request->city,
                    'pincode' => $request->pincode,
                ]);

                // Store company details
                CustomerCompanyDetail::create($this->companyDetails($request, $customer));
            }
            // dd($request->service_type);

            // 2. Store service request
            $serviceRequest = ServiceRequest::create([
                'request_id' => $this->generateServiceId(),
                'service_type' => 'repair',
                'customer_id' => $customer->id,
                'customer_address_id' => $newAddress->id ?? $this->addressIdFor($customer, $request->customer_address_id),
                'request_date' => now(),
                'request_source' => 'system',
                'created_by' => Auth::id(),
            ]);

            // 3. Store products
            foreach ($request->products as $product) {
                $imagePath = null;
                if (isset($product['product_image']) && $product['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                    $imagePath = $product['product_image']->store('service-request-images', 'public');
                }

                ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $product['product_name'],
                    'type' => $product['product_type'],
                    'brand' => $product['product_brand'],
                    'model_no' => $product['model_no'] ?? null,
                    'hsn' => $product['hsn'] ?? null,
                    'purchase_date' => $product['purchase_date'] ?? null,
                    'item_code_id' => $product['repairing_service_id'] ?? null,
                    'service_charge' => $product['price'] ?? null,
                    'description' => $product['issue_description'] ?? null,
                    'images' => $imagePath ?? null,
                ]);
            }

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'Service request created successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Error creating service request: ' . $e->getMessage());
        }
    }

    public function viewRepairingServiceRequest($id)
    {
        $request = ServiceRequest::with([
            'customer',
            'customerAddress',
            'customerCompany',
            'customerPan',
            'products.itemCode',
            'parentCategorie',
            'activeAssignment.engineer',
            'activeAssignment.groupEngineers',
            'activeAssignment.transferredTo',
            'inactiveAssignments.engineer',
            'inactiveAssignments.groupEngineers',
            'inactiveAssignments.transferredTo',
        ])->findOrFail($id);
        $engineers = Staff::where('staff_role', 'engineer')->where('status', 'active')->get();

        return view('crm/service-request/view-repairing-service-request', compact('request', 'engineers'));
    }

    public function editRepairingServiceRequest($id)
    {
        try {
            $request = ServiceRequest::with([
                'customer.addressDetails',
                'customer.companyDetails',
                'customer.panCardDetails',
                'products',
                'parentCategorie',
            ])->findOrFail($id);
            // dd($request);

            // same data as create
            $repairingService = CoveredItem::where('service_type', 'repair')->get(); // Collection
            $repairingServiceOptions = $repairingService
                ->pluck('service_name', 'id', 'service_charge')
                ->prepend('--Select Repairing Service--', 0);

            $repairingServicePrices = $repairingService->pluck('service_charge', 'id');
            // dd($quickServicePrices, $quickServiceOptions);

            $categories = ParentCategory::where('status', 'active')
                ->pluck('name', 'id');

            $brands = Brand::where('status', 'active')
                ->pluck('name', 'id');

            $customers = Customer::all();

            return view('crm/service-request/edit-repairing-service-request', compact(
                'request',
                'repairingService',
                'repairingServiceOptions',
                'repairingServicePrices',
                'customers',
                'categories',
                'brands'
            ));
        } catch (\Exception $e) {
            return redirect()
                ->route('service-request.index')
                ->with('error', 'Repairing Service Request not found: ' . $e->getMessage());
        }
    }

    public function updateRepairingServiceRequest(Request $request, $id)
    {
        // Basic validation – extend as needed
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string|max:255',
        ]);

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::with(['customer', 'customerAddress', 'customerCompany', 'customerPan', 'products'])
                ->findOrFail($id);

            /*
            * 1. UPDATE / CREATE CUSTOMER (by email) + ADDRESS + COMPANY + PAN
            */
            $customer = Customer::with(['addressDetails', 'companyDetails', 'panCardDetails'])
                ->where('email', $request->email)->first();

            if ($customer) {
                $customer->update([
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                ]);
            }

            // Address
            $addr = $customer->addressDetails()->first() ?? new CustomerAddressDetail;
            $addr->branch_name = $request->branch_name;
            $addr->address1 = $request->address1;
            $addr->address2 = $request->address2;
            $addr->country = $request->country;
            $addr->state = $request->state;
            $addr->city = $request->city;
            $addr->pincode = $request->pincode;
            $addr->customer_id = $customer->id;
            $addr->save();

            // Company
            if (! empty($request->company_name) || ! empty($request->gst_no)) {
                $comp = $customer->companyDetails()->first() ?? new CustomerCompanyDetail;
                $comp->company_name = $request->company_name;
                $comp->gst_no = $request->gst_no;
                $comp->comp_address1 = $request->comp_address1;
                $comp->comp_address2 = $request->comp_address2;
                $comp->comp_country = $request->comp_country;
                $comp->comp_state = $request->comp_state;
                $comp->comp_city = $request->comp_city;
                $comp->comp_pincode = $request->comp_pincode;
                $comp->customer_id = $customer->id;
                $comp->save();
            }

            // PAN (if you use separate pan table)
            if (! empty($request->pan_number)) {
                $pan = $customer->panCardDetails()->first() ?? new CustomerPanCardDetail(['customer_id' => $customer->id]);
                $pan->pan_number = $request->pan_number;
                $pan->customer_id = $customer->id;
                $pan->save();
            }

            /*
            * 2. UPDATE SERVICE REQUEST HEADER
            */
            $serviceRequest->update([
                'customer_id' => $customer->id,
                'service_type' => 'repair',
                'request_source' => 'system',
                'request_date' => $serviceRequest->request_date ?? now(),
                'created_by' => $serviceRequest->created_by ?? Auth::id(),
                'status' => $request->status ?? $serviceRequest->status,
            ]);

            /*
            * 3. UPDATE PRODUCTS (simple strategy: delete old + recreate from form)
            *    This ensures quick_service_id + price (service_charge) are in sync.
            */
            // Update / Create products instead of deleting all and recreating.
            $existingProductIds = $serviceRequest->products()->pluck('id')->toArray();
            $incomingProductIds = [];

            foreach ($request->products as $index => $prod) {
                $imagePath = null;

                // Handle product image upload
                if (isset($prod['product_image']) && $prod['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                    $file = $prod['product_image'];
                    $imageName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $file->move(public_path('uploads/service-request-products'), $imageName);
                    $imagePath = 'uploads/service-request-products/' . $imageName;
                }

                // If an id is provided, try to update the existing product
                if (! empty($prod['id'])) {
                    $product = ServiceRequestProduct::where('id', $prod['id'])
                        ->where('service_requests_id', $serviceRequest->id)
                        ->first();

                    if ($product) {
                        $updateData = [
                            'name' => $prod['product_name'] ?? null,
                            'type' => $prod['product_type'] ?? null,
                            'brand' => $prod['product_brand'] ?? null,
                            'model_no' => $prod['model_no'] ?? null,
                            'hsn' => $prod['hsn'] ?? null,
                            'purchase_date' => $prod['purchase_date'] ?? null,
                            'item_code_id' => $prod['repairing_service_id'] ?? null,
                            'service_charge' => $prod['price'] ?? null,
                            'description' => $prod['issue_description'] ?? null,
                        ];

                        if ($imagePath) {
                            if ($product->images && File::exists(public_path($product->images))) {
                                File::delete(public_path($product->images));
                            }
                            $updateData['images'] = $imagePath;
                        }

                        $product->update($updateData);
                        $incomingProductIds[] = $product->id;

                        continue;
                    }
                }

                // Otherwise create a new product
                $new = ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $prod['product_name'] ?? null,
                    'type' => $prod['product_type'] ?? null,
                    'brand' => $prod['product_brand'] ?? null,
                    'model_no' => $prod['model_no'] ?? null,
                    'hsn' => $prod['hsn'] ?? null,
                    'purchase_date' => $prod['purchase_date'] ?? null,
                    'item_code_id' => $prod['repairing_service_id'] ?? null,
                    'service_charge' => $prod['price'] ?? null,
                    'description' => $prod['issue_description'] ?? null,
                    'images' => $imagePath,
                ]);

                $incomingProductIds[] = $new->id;
            }

            // Delete any products that were removed in the request
            $toDelete = array_diff($existingProductIds, $incomingProductIds);
            if (! empty($toDelete)) {
                $productsToDelete = ServiceRequestProduct::whereIn('id', $toDelete)->get();
                foreach ($productsToDelete as $p) {
                    if ($p->images && File::exists(public_path($p->images))) {
                        File::delete(public_path($p->images));
                    }
                    $p->delete();
                }
            }

            DB::commit();

            return redirect()
                ->route('service-request.view-repairing-service-request', $serviceRequest->id)
                ->with('success', 'Repairing Service Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Error updating Quick Service Request: ' . $e->getMessage())
                ->withInput();
        }
    }

    // ------------------------------------------------------------ Quick Service Request Methods -------------------------------------------------------------

    public function createQuickServiceRequest()
    {
        $quickService = CoveredItem::where('service_type', 'quick_service')->where('status', 'active')->get(); // Get as Collection
        $quickServiceOptions = $quickService->pluck('service_name', 'id')->prepend('--Select Quick Service--', 0);

        $categories = ParentCategory::where('status', 'active')
            ->pluck('name', 'id');
        $brands = Brand::where('status', 'active')->pluck('name', 'id');
        $customers = Customer::all();
        // dd($quickService);

        return view('crm/service-request/create-quick', compact('quickService', 'quickServiceOptions', 'customers', 'categories', 'brands'));
    }

    private function generateCustomerCode()
    {
        // $customerCode = 'CUST' . str_pad((Customer::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT);
        // mujhe is format me chahiye
        $customerCode = 'CUST' . str_pad((Customer::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT);

        return $customerCode;
    }

    /**
     * Get customer addresses by email (AJAX)
     */
    public function getCustomerAddresses(Request $request)
    {
        $email = $request->email;

        \Log::info('Fetching customer addresses for email: ' . $email);

        $customer = Customer::where('email', $email)->first();

        if (! $customer) {
            \Log::warning('Customer not found for email: ' . $email);

            return response()->json(['error' => 'Customer not found'], 404);
        }

        \Log::info('Customer found: ' . $customer->id . ', fetching addresses...');

        $addresses = CustomerAddressDetail::where('customer_id', $customer->id)->get();

        \Log::info('Addresses found: ' . $addresses->count());

        return response()->json([
            'customer' => $customer,
            'addresses' => $addresses,
        ]);
    }

    public function storeQuickServiceRequest(Request $request)
    {
        // dd($request->all());
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string',
            'products.*.product_type' => 'required|string',
            'products.*.product_brand' => 'required|string',
        ]);

        // 1. Check if customer exists
        $customer = Customer::where('email', $request->email)->first();

        try {
            DB::beginTransaction();
            $customerAddressId = null;

            if (! $customer) {
                // Create new customer
                $customer = Customer::create([
                    'customer_code' => $this->generateCustomerCode(),
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                    'customer_type' => 'non_amc',
                    'source_type' => 'admin_panel',
                ]);

                // Store customer address
                $address = CustomerAddressDetail::create([
                    'customer_id' => $customer->id,
                    'branch_name' => $request->branch_name,
                    'address1' => $request->address1,
                    'address2' => $request->address2,
                    'country' => $request->country,
                    'state' => $request->state,
                    'city' => $request->city,
                    'pincode' => $request->pincode,
                ]);
                $customerAddressId = $address->id;

                // Store company details
                CustomerCompanyDetail::create($this->companyDetails($request, $customer));
            } else {
                // Customer exists, use the address_id from the form
                $customerAddressId = $this->addressIdFor($customer, $request->customer_address_id);
            }
            // dd($request->service_type);

            // 2. Store service request
            $serviceRequest = ServiceRequest::create([
                'request_id' => $this->generateServiceId(),
                'service_type' => $request->service_type,
                'customer_id' => $customer->id,
                'customer_address_id' => $customerAddressId,
                'request_date' => now(),
                'request_source' => 'system',
                'created_by' => Auth::id(),
            ]);

            // 3. Store products
            foreach ($request->products as $product) {
                $imagePath = null;
                if (isset($product['product_image']) && $product['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                    $imagePath = $product['product_image']->store('service-request-images', 'public');
                }

                ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $product['product_name'],
                    'type' => $product['product_type'] ?? null,
                    'brand' => $product['product_brand'] ?? null,
                    'model_no' => $product['model_no'] ?? null,
                    'hsn' => $product['hsn'] ?? null,
                    'purchase_date' => $product['purchase_date'] ?? null,
                    'item_code_id' => $product['quick_service_id'] ?? null,
                    'service_charge' => $product['price'] ?? null,
                    'description' => $product['issue_description'] ?? null,
                    'images' => $imagePath ?? null,
                ]);
            }

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'Service request created successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Error creating service request: ' . $e->getMessage());
        }
    }

    public function viewQuickServiceRequest($id)
    {
        $request = ServiceRequest::with([
            'customer',
            'customerAddress',
            'customerCompany',
            'customerPan',
            'products.itemCode',
            'products.diagnosisDetails.assignedEngineer.engineer',
            'products.diagnosisDetails.coveredItem',
            'products.pickups',
            'products.requestParts.product', // Load request parts for each product
            'products.requestParts.requestedPart.product',
            'parentCategorie',
            'activeAssignment.engineer',
            // 'activeAssignment.groupEngineers',
            'activeAssignment.transferredTo',
            'inactiveAssignments.engineer',
            // 'inactiveAssignments.groupEngineers',
            'inactiveAssignments.transferredTo',
            'productReturns', // Load return diagnosis data
            'remoteSupportJob',
            'remoteSupportJob.engineer',
        ])->find($id);

        // Deleted case or an old link: go back to the list with a message instead of a bare 404 page.
        if (! $request) {
            return redirect()->route('service-request.index')
                ->with('error', 'Service request #' . $id . ' was not found. It may have been deleted. Please open it from this list.');
        }

        // dd($request);

        $engineers = Staff::where('staff_role', 'engineer')->where('status', 'active')->get();
        $remoteEngineers = Staff::where('staff_role', 'engineer')->where('status', 'active')->get();

        // Get active delivery men
        $deliveryMen = Staff::where('staff_role', 'delivery_man')->where('status', 'active')->get();

        // Get existing pickup records for this service request
        $pickups = ServiceRequestProductPickup::with(['serviceRequestProduct', 'assignedPerson'])
            ->where('request_id', $id)
            ->get();

        // Only this case's returns (previously every accepted return in the system was listed here).
        $returns = ServiceRequestProductReturn::with('serviceRequestProduct')
            ->where('request_id', $id)
            ->where('status', 'accepted')
            ->get();

        // In-house repair estimates per device, and parts that can go on an estimate.
        $repairEstimates = \App\Models\RepairEstimate::with(['creator', 'respondedBy', 'completedBy'])
            ->where('service_request_id', $id)
            ->latest('id')
            ->get()
            ->groupBy('service_request_product_id');
        $repairParts = \App\Models\Product::sellable()
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'sku', 'selling_price', 'final_price', 'stock_quantity']);

        // Get warehouses with products for picking feature
        $warehouses = Warehouse::with(['products' => function ($query) {
            $query->where('stock_quantity', '>', 0);
        }])->where('status', 'active')->get();

        return view('crm/service-request/view-quick-service-request', compact('request', 'engineers', 'remoteEngineers', 'deliveryMen', 'pickups', 'returns', 'warehouses', 'repairEstimates', 'repairParts') + ['caseHistory' => app(\App\Services\CaseHistory::class)->for($request)]);
    }

    /**
     * Handle admin approval/rejection for stock_in_hand and request_part requests from diagnosis details
     */
    public function adminStockInHandApproval(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'request_id' => 'required|exists:service_requests,id',
            'product_id' => 'required|exists:service_request_products,id',
            'engineer_id' => 'required|exists:staff,id',
            'part_id' => 'required',
            'admin_action' => 'required|in:admin_approved,admin_rejected',
            'request_type' => 'nullable|in:stock_in_hand,request_part',
        ]);

        if ($validated->fails()) {
            return back()->withErrors($validated)->withInput();
        }

        // Determine request type - default to stock_in_hand if not provided
        $requestType = $request->request_type ?? 'stock_in_hand';

        try {
            // Find the service_request_product_request_parts record
            // that matches the engineer_id (staff ID), part_id and has pending/requested status
            $requestPart = ServiceRequestProductRequestPart::where('engineer_id', $request->engineer_id)
                ->where('part_id', $request->part_id)
                ->where('request_type', $requestType)
                ->whereIn('status', ['pending', 'requested'])
                ->first();

            // If no record exists, create a new one
            if (! $requestPart) {
                // Check if there's any record at all for this engineer and part
                $existingRecord = ServiceRequestProductRequestPart::where('engineer_id', $request->engineer_id)
                    ->where('part_id', $request->part_id)
                    ->where('request_type', $requestType)
                    ->first();

                if ($existingRecord) {
                    // Record exists but with different status, use it
                    $requestPart = $existingRecord;
                } else {
                    // Create new record
                    $requestPart = ServiceRequestProductRequestPart::create([
                        'request_id' => $request->request_id,
                        'product_id' => $request->product_id,
                        'engineer_id' => $request->engineer_id,
                        'part_id' => $request->part_id,
                        'requested_quantity' => $request->quantity ?? 1,
                        'request_type' => $requestType,
                        'assigned_person_type' => 'engineer',
                        'assigned_person_id' => $request->engineer_id,
                        'status' => 'pending',
                    ]);
                }
            }

            if ($request->admin_action === 'admin_approved') {
                // Update status to 'admin_approved' when admin approves
                $updateData = [
                    'request_id' => $request->request_id,
                    'product_id' => $request->product_id,
                    'status' => 'admin_approved',
                    'admin_approved_at' => now(),
                ];

                // Update quantity if provided
                // if ($request->has('quantity') && $request->quantity > 0) {
                //     $updateData['requested_quantity'] = $request->quantity;
                // }

                $requestPart->update($updateData);
                $message = 'Request approved successfully.';
            } else {
                // Update status to 'admin_rejected' when admin rejects
                $requestPart->update([
                    'request_id' => $request->request_id,
                    'product_id' => $request->product_id,
                    'status' => 'admin_rejected',
                    'admin_rejected_at' => now(),
                ]);
                $message = 'Request rejected successfully.';
            }

            return redirect()->route('service-request.view-quick-service-request', $request->request_id)
                ->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->route('service-request.view-quick-service-request', $request->request_id)
                ->with('error', 'Error processing request: ' . $e->getMessage());
        }
    }

    /**
     * Assign part to engineer or delivery man after customer approval
     */
    public function assignPartToPerson(Request $request)
    {
        $request->validate([
            'request_id' => 'required|exists:service_requests,id',
            'product_id' => 'required|exists:service_request_products,id',
            'request_part_id' => 'required|exists:service_request_product_request_parts,id',
            'assigned_person_type' => 'required|in:engineer,delivery_man',
            'assigned_person_id' => 'required|exists:staff,id',
        ]);

        try {
            $requestPart = ServiceRequestProductRequestPart::find($request->request_part_id);

            if (! $requestPart) {
                throw new \Exception('Request part not found.');
            }

            // Check if the part is customer approved
            if ($requestPart->status !== 'customer_approved') {
                throw new \Exception('Part must be customer approved before assignment.');
            }

            // Update the request part with assignment details
            $requestPart->update([
                'assigned_person_type' => $request->assigned_person_type,
                'assigned_person_id' => $request->assigned_person_id,
                'assigned_at' => now(),
                'status' => 'assigned',
            ]);

            return redirect()->route('service-request.view-quick-service-request', $request->request_id)
                ->with('success', 'Part assigned successfully.');
        } catch (\Exception $e) {
            return redirect()->route('service-request.view-quick-service-request', $request->request_id)
                ->with('error', 'Error assigning part: ' . $e->getMessage());
        }
    }

    public function recordPartUsage(Request $request, $request_id, $product_id)
    {
        $validated = $request->validate([
            'request_part_id' => 'required|integer',
            'used_quantity' => 'required|integer|min:1',
        ]);

        DB::beginTransaction();

        try {
            $requestPart = ServiceRequestProductRequestPart::where('request_id', $request_id)
                ->where('product_id', $product_id)
                ->whereIn('status', ['picked', 'delivered'])
                ->lockForUpdate()
                ->findOrFail($validated['request_part_id']);

            $requestedQuantity = (int) $requestPart->requested_quantity;
            $usedQuantity = (int) $requestPart->used_quantity;
            $remainingQuantity = $requestedQuantity - $usedQuantity;

            if ($validated['used_quantity'] > $remainingQuantity) {
                DB::rollBack();

                return redirect()->back()->with('error', "Used quantity cannot exceed the remaining quantity ({$remainingQuantity}).");
            }

            $newUsedQuantity = $usedQuantity + $validated['used_quantity'];
            $requestPart->update([
                'used_quantity' => $newUsedQuantity,
                'status' => $newUsedQuantity === $requestedQuantity ? 'used' : $requestPart->status,
                'used_at' => now(),
            ]);

            DB::commit();

            return redirect()
                ->route('service-request.view-quick-service-request', $request_id)
                ->with('success', 'Part usage recorded successfully.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            DB::rollBack();

            return redirect()
                ->route('service-request.view-quick-service-request', $request_id)
                ->with('error', 'This part is not available for use on the selected service request product.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Service Request Part Usage Error: '.$e->getMessage(), [
                'request_id' => $request_id,
                'product_id' => $product_id,
                'request_part_id' => $validated['request_part_id'],
            ]);

            return redirect()
                ->route('service-request.view-quick-service-request', $request_id)
                ->with('error', 'Unable to record part usage. Please try again.');
        }
    }

    public function editQuickServiceRequest($id, $service_type)
    {
        try {
            $request = ServiceRequest::with([
                'customer.addressDetails',
                'customer.companyDetails',
                'customer.panCardDetails',
                'products',
                'parentCategorie',
            ])->findOrFail($id);
            // dd($request);

            $service_type = $service_type;

            // same data as create
            $quickService = CoveredItem::where('service_type', $service_type)->get(); // Collection
            $quickServiceOptions = $quickService
                ->pluck('service_name', 'id', 'service_charge')
                ->prepend('--Select Quick Service--', 0);

            $quickServicePrices = $quickService->pluck('service_charge', 'id');
            // dd($quickServiceOptions);

            $categories = ParentCategory::where('status', 'active')
                ->pluck('name', 'id');

            $brands = Brand::where('status', 'active')
                ->pluck('name', 'id');

            $customers = Customer::all();

            return view('crm/service-request/edit-quick-service-request', compact(
                'request',
                'quickService',
                'quickServiceOptions',
                'quickServicePrices',
                'customers',
                'categories',
                'brands',
                'service_type'
            ));
        } catch (\Exception $e) {
            return redirect()
                ->route('service-request.index')
                ->with('error', 'Quick Service Request not found: ' . $e->getMessage());
        }
    }

    public function updateQuickServiceRequest(Request $request, $id, $service_type)
    {
        // Basic validation – extend as needed
        $request->validate([
            'email' => 'required|email',
            'products' => 'required|array',
            'products.*.product_name' => 'required|string|max:255',
        ]);

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::with(['customer', 'customerAddress', 'customerCompany', 'customerPan', 'products'])
                ->findOrFail($id);

            /*
            * 1. UPDATE / CREATE CUSTOMER (by email) + ADDRESS + COMPANY + PAN
            */
            $customer = Customer::with(['addressDetails', 'companyDetails', 'panCardDetails'])
                ->where('email', $request->email)->first();

            if ($customer) {
                $customer->update([
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'dob' => $request->dob,
                    'gender' => $request->gender,
                ]);
            }

            // Address
            $addr = $customer->addressDetails()->first() ?? new CustomerAddressDetail;
            $addr->branch_name = $request->branch_name;
            $addr->address1 = $request->address1;
            $addr->address2 = $request->address2;
            $addr->country = $request->country;
            $addr->state = $request->state;
            $addr->city = $request->city;
            $addr->pincode = $request->pincode;
            $addr->customer_id = $customer->id;
            $addr->save();

            // Company
            if (! empty($request->company_name) || ! empty($request->gst_no)) {
                $comp = $customer->companyDetails()->first() ?? new CustomerCompanyDetail;
                $comp->company_name = $request->company_name;
                $comp->gst_no = $request->gst_no;
                $comp->comp_address1 = $request->comp_address1;
                $comp->comp_address2 = $request->comp_address2;
                $comp->comp_country = $request->comp_country;
                $comp->comp_state = $request->comp_state;
                $comp->comp_city = $request->comp_city;
                $comp->comp_pincode = $request->comp_pincode;
                $comp->customer_id = $customer->id;
                $comp->save();
            }

            // PAN (if you use separate pan table)
            if (! empty($request->pan_number)) {
                $pan = $customer->panCardDetails()->first() ?? new CustomerPanCardDetail(['customer_id' => $customer->id]);
                $pan->pan_number = $request->pan_number;
                $pan->customer_id = $customer->id;
                $pan->save();
            }

            /*
            * 2. UPDATE SERVICE REQUEST HEADER
            */
            $serviceRequest->update([
                'customer_id' => $customer->id,
                'service_type' => $service_type, // Quick Service
                // 'request_source' => 'system',
                'visit_date' => $request->visit_date,
                'request_date' => $serviceRequest->request_date ?? now(),
                'created_by' => $serviceRequest->created_by ?? Auth::id(),
                'status' => $request->status ?? $serviceRequest->status,
            ]);

            /*
            * 3. UPDATE PRODUCTS (simple strategy: delete old + recreate from form)
            *    This ensures quick_service_id + price (service_charge) are in sync.
            */
            // Update / Create products instead of deleting all and recreating.
            $existingProductIds = $serviceRequest->products()->pluck('id')->toArray();
            $incomingProductIds = [];

            foreach ($request->products as $index => $prod) {
                $imagePath = null;

                // Handle product image upload
                if (isset($prod['product_image']) && $prod['product_image'] instanceof \Illuminate\Http\UploadedFile) {
                    $file = $prod['product_image'];
                    $imageName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $file->move(public_path('uploads/service-request-products'), $imageName);
                    $imagePath = 'uploads/service-request-products/' . $imageName;
                }

                // If an id is provided, try to update the existing product
                if (! empty($prod['id'])) {
                    $product = ServiceRequestProduct::where('id', $prod['id'])
                        ->where('service_requests_id', $serviceRequest->id)
                        ->first();

                    if ($product) {
                        $updateData = [
                            'name' => $prod['product_name'] ?? null,
                            'type' => $prod['product_type'] ?? null,
                            'brand' => $prod['product_brand'] ?? null,
                            'model_no' => $prod['model_no'] ?? null,
                            'hsn' => $prod['hsn'] ?? null,
                            'purchase_date' => $prod['purchase_date'] ?? null,
                            'item_code_id' => $prod['quick_service_id'] ?? null,
                            'service_charge' => $prod['price'] ?? null,
                            'description' => $prod['issue_description'] ?? null,
                        ];

                        if ($imagePath) {
                            if ($product->images && File::exists(public_path($product->images))) {
                                File::delete(public_path($product->images));
                            }
                            $updateData['images'] = $imagePath;
                        }
                        if ($request->status === 'completed') {
                            $updateData['status'] = 'diagnosis_completed';
                        }

                        // Do not force status change for existing products
                        $product->update($updateData);
                        $incomingProductIds[] = $product->id;

                        continue;
                    }
                }

                // Otherwise create a new product (new products start as pending)
                $new = ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $prod['product_name'] ?? null,
                    'type' => $prod['product_type'] ?? null,
                    'brand' => $prod['product_brand'] ?? null,
                    'model_no' => $prod['model_no'] ?? null,
                    'hsn' => $prod['hsn'] ?? null,
                    'purchase_date' => $prod['purchase_date'] ?? null,
                    'item_code_id' => $prod['quick_service_id'] ?? null,
                    'service_charge' => $prod['price'] ?? null,
                    'description' => $prod['issue_description'] ?? null,
                    'images' => $imagePath,
                    'status' => 'pending', // Set initial status as pending for new products
                ]);

                $incomingProductIds[] = $new->id;
            }

            // Approve any newly created pending products
            // ServiceRequestProduct::where('service_requests_id', $serviceRequest->id)
            //     ->where('status', 'pending')
            //     ->update(['status' => 'approved']);

            // Delete any products that were removed in the request
            $toDelete = array_diff($existingProductIds, $incomingProductIds);
            if (! empty($toDelete)) {
                $productsToDelete = ServiceRequestProduct::whereIn('id', $toDelete)->get();
                foreach ($productsToDelete as $p) {
                    if ($p->images && File::exists(public_path($p->images))) {
                        File::delete(public_path($p->images));
                    }
                    $p->delete();
                }
            }

            DB::commit();

            return redirect()
                ->route('service-request.view-quick-service-request', $serviceRequest->id)
                ->with('success', 'Quick Service Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Error updating Quick Service Request: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function destroyQuickServiceRequest($id)
    {
        DB::beginTransaction();
        try {
            $quickServiceRequest = ServiceRequest::findOrFail($id);

            // Delete image if exists
            if ($quickServiceRequest->image && File::exists(public_path($quickServiceRequest->image))) {
                File::delete(public_path($quickServiceRequest->image));
            }

            // Delete the request (engineer assignments will be cascade deleted)
            $quickServiceRequest->delete();

            DB::commit();

            return redirect()->route('service-request.index')->with('success', 'Quick Service Request deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Error deleting Quick Service Request: ' . $e->getMessage());
        }
    }

    /**
     * Submit Diagnosis for a picked product
     */
    public function submitDiagnosis(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'service_request_id' => 'required|exists:service_requests,id',
            'service_request_product_id' => 'required|exists:service_request_products,id',
            'pickup_id' => 'required|exists:service_request_product_pickups,id',
            'diagnosis_list' => 'required|array|min:1',
            'diagnosis_list.*.component' => 'required|string',
            'diagnosis_list.*.report' => 'required|string',
            'diagnosis_list.*.status' => 'required|string',
            'diagnosis_notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: ' . $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::findOrFail($request->service_request_id);
            $product = ServiceRequestProduct::findOrFail($request->service_request_product_id);
            $pickup = ServiceRequestProductPickup::findOrFail($request->pickup_id);

            // Check if pickup status is received
            if ($pickup->status !== 'received') {
                return response()->json([
                    'success' => false,
                    'message' => 'Diagnosis can only be submitted for pickups with received status.',
                ], 422);
            }

            // Check if product status is picked
            if ($product->status !== 'picked') {
                return response()->json([
                    'success' => false,
                    'message' => 'Product status must be picked to submit diagnosis.',
                ], 422);
            }

            // Get active assignment to get the assigned engineer
            $activeAssignment = AssignedEngineer::where('service_request_id', $request->service_request_id)
                ->where('status', 'active')
                ->first();

            $engineerId = $activeAssignment->engineer_id ?? null;

            // If no engineer from active assignment, try to get from pickup
            if (! $engineerId && $pickup->engineer_id) {
                $engineerId = $pickup->engineer_id;
            }

            // If still no engineer, use the assigned person if they're an engineer
            if (! $engineerId && $pickup->assigned_person_type === 'engineer' && $pickup->assigned_person_id) {
                $engineerId = $pickup->assigned_person_id;
            }

            // If still no engineer found, use current logged in user or 0 as fallback
            if (! $engineerId) {
                $engineerId = Auth::id() ?? 0;
            }

            // Prepare diagnosis list with all items having status 'working'
            $diagnosisList = [];
            foreach ($request->diagnosis_list as $item) {
                $diagnosisList[] = [
                    'name' => $item['component'],
                    'report' => $item['report'],
                    'status' => $item['status'] ?? 'working', // Default to working
                ];
            }

            // Find existing diagnosis detail record
            $diagnosis = EngineerDiagnosisDetail::where('service_request_id', $request->service_request_id)
                ->where('service_request_product_id', $request->service_request_product_id)
                ->first();

            // If no existing diagnosis found, return error
            if (! $diagnosis) {
                return response()->json([
                    'success' => false,
                    'message' => 'No existing diagnosis found for this product. Please contact administrator.',
                ], 422);
            }

            // Update existing diagnosis record
            $diagnosis->update([
                'covered_item_id' => $product->item_code_id,
                'diagnosis_list' => json_encode($diagnosis->keepEarthing($diagnosisList)),
                'diagnosis_notes' => $request->diagnosis_notes,
                'completed_at' => now(),
            ]);

            // Refresh the model to get updated values
            $diagnosis->refresh();

            // In-house: the device stays in the workshop until the repair is decided.
            // Next: repair estimate -> customer approval -> repair completed (or release without repair),
            // see RepairEstimateService. Completing that step moves it on to the return flow.
            $product->status = \App\Services\RepairEstimateService::PRODUCT_AWAITING;
            $product->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Diagnosis submitted. Now prepare the repair estimate for the customer (or release the device if no repair is needed).',
                'data' => [
                    'diagnosis_id' => $diagnosis->id,
                    'product_status' => $product->status,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Error submitting diagnosis: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function assignQuickServiceEngineer(Request $request)
    {
        /** ---------------- VALIDATION ---------------- */
        $rules = [
            'service_type' => 'required|in:amc,quick_service,installation,repair',
            'assignment_type' => 'required|in:individual,group',
        ];

        if ($request->service_type == 'amc') {
            $rules['amc_id'] = 'required|exists:amcs,id';
        } else {
            $rules['service_request_id'] = 'required|exists:service_requests,id';
        }

        if ($request->assignment_type === 'individual') {
            $rules['engineer_id'] = 'required|exists:staff,id';
        }

        if ($request->assignment_type === 'group') {
            $rules['group_name'] = 'required|string|max:255';
            $rules['engineer_ids'] = 'required|array|min:1';
            $rules['engineer_ids.*'] = 'exists:staff,id';
            $rules['supervisor_id'] = 'required|exists:staff,id';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            if ($request->service_type == 'amc') {
                $amc = Amc::with('amcProducts')->findOrFail($request->amc_id);

                $amcScheduleMeeting = AmcScheduleMeeting::where('amc_id', $amc->id)->where('status', 'scheduled')->first();

                if ($request->filled('service_request_id')) {
                    $serviceRequest = ServiceRequest::where('id', $request->service_request_id)->first();
                } else {
                    $serviceRequest = ServiceRequest::create([
                        'request_id' => uniqid(),
                        'service_type' => $request->service_type,
                        'customer_id' => $amc->customer_id,
                        'customer_address_id' => $amc->customer_address_id ?? null,
                        'request_date' => now(),
                        'request_source' => 'system',
                        'visit_date' => $amcScheduleMeeting->scheduled_at,
                        'reschedule_date' => null,
                        'created_by' => Auth::guard('web')->id(),
                        'is_engineer_assigned' => 'not_assigned',
                        'status' => 'pending',
                        'amc_status' => 'active',
                        'amc_plan_id' => $amc->amc_plan_id,
                    ]);

                    // Create Service Request Products in service_request_products table
                    $products = $amc->amcProducts;
                    foreach ($products as $productData) {

                        // add logic for getting item_code_id using product_type
                        \App\Models\ServiceRequestProduct::create([
                            'service_requests_id' => $serviceRequest->id,
                            'name' => $productData->name,
                            'type' => $productData->type,
                            'model_no' => $productData->model_no,
                            'sku' => $productData->sku ?? null,
                            'hsn' => $productData->hsn ?? null,
                            'purchase_date' => $productData->purchase_date,
                            'brand' => $productData->brand,
                            'images' => $productData->images,
                            'item_code_id' => $productData->item_code_id ?? null,
                            'service_charge' => '0',
                            'status' => 'Pending',
                        ]);
                    }
                }
            } else {
                $serviceRequest = ServiceRequest::findOrFail($request->service_request_id);
            }

            /** Only approved requests can be assigned */
            if ($serviceRequest->service_type == 'amc') {
                if (! in_array($serviceRequest->status, ['active', 'pending', 'escalated'])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Engineer can only be assigned to active AMC requests.',
                    ], 422);
                }
            } else {
                // 'pending': a field engineer can be sent directly, without a remote support job first.
                // 'assigned_engineer' / 'engineer_approved': reassign before the work has started.
                if (! in_array($serviceRequest->status, ['pending', 'active', 'admin_approved', 'engineer_not_approved', 'in_transfer', 'escalated', ...ServiceRequest::REASSIGNABLE_STATUSES])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Engineer can only be assigned to approved requests.',
                    ], 422);
                }
            }

            /** ---------------- PREVIOUS ASSIGNMENT ---------------- */
            $previousAssignment = AssignedEngineer::where('service_request_id', $serviceRequest->id)
                ->where('status', 'active')
                ->first();

            if ($previousAssignment && in_array($serviceRequest->status, ServiceRequest::REASSIGNABLE_STATUSES, true)
                && $request->assignment_type === 'individual' && $previousAssignment->assignment_type === 'individual'
                && (int) $previousAssignment->engineer_id === (int) $request->engineer_id) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'This engineer is already assigned. Please select a different engineer.',
                ], 422);
            }

            if ($previousAssignment) {
                $previousAssignment->update([
                    'status' => 'inactive',
                    'transferred_at' => now(),
                ]);
            }

            if ($serviceRequest->service_type == 'amc') {
                $amcScheduleMeeting = AmcScheduleMeeting::where('amc_id', $amc->id)
                        ->where('service_request_id', $request->service_request_id)
                        ->where('status', 'in_progress')->first();
                // $amcScheduleMeeting->update([
                //     'service_request_id' => $serviceRequest->id,
                // ]);
            }

            /** ---------------- ASSIGN ENGINEER ---------------- */
            if ($request->assignment_type === 'individual') {

                $assignment = AssignedEngineer::create([
                    'service_request_id' => $serviceRequest->id,
                    'amc_schedule_meeting_id' => $serviceRequest->service_type == 'amc' ? $amcScheduleMeeting->id ?? null : null,
                    'engineer_id' => $request->engineer_id,
                    'assignment_type' => 'individual',
                    'assigned_at' => now(),
                    'status' => 'active',
                ]);

                if ($previousAssignment) {
                    $previousAssignment->update([
                        'transferred_to' => $request->engineer_id,
                    ]);
                }

                $engineer = Staff::find($request->engineer_id);
                $message = 'Engineer ' . $engineer->first_name . ' ' . $engineer->last_name . ' assigned successfully';

                /** ---------------- CASE TRANSFER UPDATE ---------------- */
                $caseTransfers = CaseTransferRequest::where('service_request_id', $serviceRequest->id)->where('status', '!=', 'rejected')->get();
                foreach ($caseTransfers as $caseTransfer) {
                    $caseTransfer->update([
                        'new_engineer_id' => $request->engineer_id,
                        'status' => 'approved',
                        'approved_at' => now(),
                    ]);
                }
            } else {

                $assignment = AssignedEngineer::create([
                    'service_request_id' => $serviceRequest->id,
                    'amc_schedule_meeting_id' => $serviceRequest->service_type == 'amc' ? $amcScheduleMeeting->id ?? null : null,
                    'engineer_id' => $request->supervisor_id,
                    'assignment_type' => 'group',
                    'group_name' => $request->group_name,
                    'assigned_at' => now(),
                    'status' => 'active',
                ]);

                foreach ($request->engineer_ids as $engineerId) {
                    $assignment->groupEngineers()->attach($engineerId, [
                        'is_supervisor' => ($engineerId == $request->supervisor_id),
                    ]);
                }

                $message = 'Group "' . $request->group_name .
                    '" assigned successfully with ' . count($request->engineer_ids) . ' engineers';

                /** ---------------- CASE TRANSFER UPDATE ---------------- */
                $caseTransfer = CaseTransferRequest::where('service_request_id', $serviceRequest->id)->where('status', '!=', 'rejected')->latest('id')->first();
                if ($caseTransfer) {
                    $caseTransfer->update([
                        'new_engineer_id' => $request->supervisor_id,
                        'status' => 'approved',
                        'approved_at' => now(),
                    ]);
                }
            }

            /** ---------------- UPDATE SERVICE REQUEST ---------------- */
            $oldStatus = $serviceRequest->status;

            $serviceRequest->update([
                'status' => 'assigned_engineer',
                'is_engineer_assigned' => 'assigned',
            ]);

            // Update all products from 'approved' to 'processing' when engineer is assigned
            ServiceRequestProduct::where('service_requests_id', $serviceRequest->id)
                ->where('status', 'approved')
                ->update(['status' => 'processing']);

            /** ---------------- LOGGING ---------------- */
            Log::info('Engineer Assigned', [
                'service_request_id' => $serviceRequest->id,
                'old_status' => $oldStatus,
                'new_status' => 'assigned_engineer',
                'assignment_id' => $assignment->id,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $message,
                'old_status' => $oldStatus,
                'amc_schedule_meeting_id' => $amcScheduleMeeting->id ?? null,
                'new_status' => 'assigned_engineer',
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Engineer Assignment Failed', [
                'error' => 'Engineer Error' . $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error assigning engineer: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign function
     *
     * @param Request $request
     * @return void
     */
    public function assignQuickServiceRemoteEngineer(Request $request)
    {
        $request->validate([
            'service_request_id' => 'required|integer',
            'engineer_id' => 'required|exists:staff,id',
        ], [
            'engineer_id.required' => 'Select a remote engineer.',
        ]);

        if ($request->request_type == "amc") {
            $amc = Amc::with('amcProducts')->findOrFail($request->service_request_id);
            // Next open visit that has no case yet.
            $amcScheduleMeet = AmcScheduleMeeting::where('amc_id', $amc->id)
                ->where('status', 'scheduled')
                ->whereNull('service_request_id')
                ->orderBy('scheduled_at')
                ->first();

            if (! $amcScheduleMeet) {
                return redirect()->back()->with('error', 'Every scheduled visit of this AMC already has an engineer.');
            }

            DB::beginTransaction();
            $serviceRequest = ServiceRequest::create([
                'request_id' => uniqid(),
                'service_type' => 'amc',
                'customer_id' => $amc->customer_id,
                'customer_address_id' => $amc->customer_address_id ?? null,
                'request_date' => now(),
                'request_source' => 'system',
                'visit_date' => $amcScheduleMeet->scheduled_at,
                'reschedule_date' => null,
                'created_by' => Auth::guard('web')->id(),
                'is_engineer_assigned' => 'not_assigned',
                'status' => 'pending',
                'amc_plan_id' => $amc->amc_plan_id,
            ]);

            // Every covered device becomes a product of the visit's case.
            foreach ($amc->amcProducts as $productData) {
                ServiceRequestProduct::create([
                    'service_requests_id' => $serviceRequest->id,
                    'name' => $productData->name,
                    'type' => $productData->type,
                    'model_no' => $productData->model_no,
                    // 'mac_address' => $productData->mac_address ?? '',
                    'sku' => $productData->sku ?? null,
                    'hsn' => $productData->hsn ?? null,
                    'purchase_date' => $productData->purchase_date,
                    'brand' => $productData->brand,
                    'images' => $productData->images,
                    'description' => $productData->description,
                    'item_code_id' => $productData->item_code_id ?? null,
                    'service_charge' => '0',
                    'status' => 'pending',
                ]);
            }

            $amcScheduleMeet->service_request_id = $serviceRequest->id;
            $amcScheduleMeet->save();
        } else {
            $serviceRequest = ServiceRequest::where('id', $request->service_request_id)->first();
            if (! $serviceRequest) {
                return redirect()->back()->with('error', 'Service request not found.');
            }
        }

        if ($serviceRequest->status == "pending") {
            $remoteSupportJob = RemoteSupportJob::create([
                'service_request_id' => $serviceRequest->id,
                'amc_schedule_meeting_id' => isset($amcScheduleMeet) ? $amcScheduleMeet->id : null,
                'staff_id' => $request->engineer_id,
                'assigned_at' => now(),
            ]);

            $serviceRequest->is_engineer_assigned = 'assigned';
            $serviceRequest->status = 'assigned_engineer';
            $serviceRequest->save();

            if (DB::transactionLevel() > 0) {
                DB::commit();
            }

            return redirect()->back()->with('success', 'Remote engineer assigned successfully; a remote support case was created.');
        }

        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        return redirect()->back()->with('error', 'A remote engineer can only be assigned while the request is pending.');
    }



    /**
     * Assign pickup for a service request product.
     */
    public function assignPickup(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'service_request_id' => 'required|exists:service_requests,id',
            'assigned_person_type' => 'required|in:delivery_man,engineer',
            'assigned_person_id' => 'required|exists:staff,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::findOrFail($request->service_request_id);

            // Only allow pickup assignment for picking status
            if ($serviceRequest->status !== 'picking') {
                return response()->json([
                    'success' => false,
                    'message' => 'Pickup can only be assigned when service request status is picking.',
                ], 422);
            }

            // Get the active assignment for this service request
            $activeAssignment = AssignedEngineer::where('service_request_id', $serviceRequest->id)
                ->where('status', 'active')
                ->first();

            if (! $activeAssignment) {
                return response()->json([
                    'success' => false,
                    'message' => 'No active engineer assignment found for this service request.',
                ], 422);
            }

            // Get diagnosis details to extract reason for picking products
            $pickingProductIds = [];
            $reason = '';
            $diagnosisDetails = EngineerDiagnosisDetail::where('service_request_id', $serviceRequest->id)
                ->get();

            foreach ($diagnosisDetails as $diagnosis) {
                if ($diagnosis->diagnosis_list) {
                    $diagnosisList = json_decode($diagnosis->diagnosis_list, true);
                    if (is_array($diagnosisList)) {
                        foreach ($diagnosisList as $item) {
                            if (isset($item['status']) && $item['status'] === 'picking') {
                                $pickingProductIds[] = $diagnosis->service_request_product_id;
                                // Extract component names and reports as reason
                                $reasonParts[] = ($item['name'] ?? '') . ': ' . ($item['report'] ?? '');
                            }
                        }
                    }
                }
            }

            if (! empty($reasonParts)) {
                $reason = implode('; ', $reasonParts);
            }

            // Check if pickup record already exists for this request
            $pickups = ServiceRequestProductPickup::where('request_id', $serviceRequest->id)->get();

            if ($pickups->isEmpty()) {
                // No approval has been asked for yet: raise the request instead of assigning it
                $productId = ! empty($pickingProductIds) ? $pickingProductIds[0] : ($serviceRequest->products->first()->id ?? null);

                if (! $productId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No products found for this service request.',
                    ], 422);
                }

                $pickup = ServiceRequestProductPickup::create([
                    'request_id' => $serviceRequest->id,
                    'product_id' => $productId,
                    'engineer_id' => $activeAssignment->id,
                    'reason' => $reason,
                    'status' => 'pending',
                ]);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Pickup request created. Approve it and wait for the customer to approve before assigning.',
                    'pickup' => $pickup,
                ], 200);
            }

            // Customer approval is required; before pickup the person can still be changed
            $assignable = $pickups->whereIn('status', ['customer_approved', 'assigned', 'approved']);

            if ($assignable->isEmpty()) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Pickup can only be assigned after the customer has approved it. Current status: '.$pickups->first()->status,
                ], 422);
            }

            foreach ($assignable as $pickup) {
                $pickup->update([
                    'assigned_person_type' => $request->assigned_person_type,
                    'assigned_person_id' => $request->assigned_person_id,
                    'status' => 'assigned',
                    'assigned_at' => now(),
                    'otp' => null,
                    'otp_expiry' => null,
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pickup assigned successfully.',
                'pickup' => $pickup,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Pickup Assignment Failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error assigning pickup: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Admin action for pickup (approve/cancel).
     */
    public function pickupAdminAction(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_id' => 'required|exists:service_request_product_pickups,id',
            'action' => 'required|in:approved,cancelled',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $pickup = ServiceRequestProductPickup::findOrFail($request->pickup_id);

            // dd($pickup);
            // Only allow admin action for pending status
            if ($pickup->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Admin action can only be performed when pickup status is pending.',
                ], 422);
            }

            // Update pickup status based on action
            if ($request->action === 'approved') {
                $pickup->update([
                    'status' => 'admin_approved',
                    'admin_approved_at' => now(),
                ]);
            } elseif ($request->action === 'cancelled') {
                $pickup->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pickup request ' . $request->action . ' successfully.',
                'pickup' => $pickup,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Pickup Admin Action Failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error processing admin action: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update pickup status to received and update product/service request status
     */
    public function pickupReceived(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_id' => 'required|exists:service_request_product_pickups,id',
            'status' => 'required|in:received',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $pickup = ServiceRequestProductPickup::findOrFail($request->pickup_id);

            // Only allow received action for picked status
            if ($pickup->status !== 'picked') {
                return response()->json([
                    'success' => false,
                    'message' => 'Received action can only be performed when pickup status is picked.',
                ], 422);
            }

            // Update pickup status to received
            $pickup->update([
                'status' => 'received',
                'received_at' => now(),
            ]);

            // Update the product status to picked
            $product = $pickup->serviceRequestProduct;
            if ($product) {
                $product->update([
                    'status' => 'picked',
                ]);
            }

            // Update the service request status to picked
            $serviceRequest = $pickup->serviceRequest;
            if ($serviceRequest) {
                $serviceRequest->update([
                    'status' => 'picked',
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pickup marked as received successfully. Product and Service Request status updated to picked.',
                'pickup' => $pickup,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Pickup Received Action Failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error processing received action: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign return for a service request product.
     */
    public function assignReturn(Request $request)
    {
        // Validate assigned_person_type first
        $assignedPersonType = $request->assigned_person_type;
        if (! in_array($assignedPersonType, ['delivery_man', 'engineer'])) {
            return response()->json([
                'success' => false,
                'message' => 'Please select an Assigned Person Type (Delivery Man or Engineer)',
            ], 422);
        }

        // Validate assigned person ID based on type
        if ($assignedPersonType === 'delivery_man') {
            $validator = Validator::make($request->all(), [
                'request_id' => 'required|exists:service_requests,id',
                'product_id' => 'required|exists:service_request_products,id',
                'pickups_id' => 'required|exists:service_request_product_pickups,id',
                'assigned_person_type' => 'required|in:delivery_man,engineer',
                'assigned_person_id' => 'required|exists:staff,id',
            ]);
        } else {
            $validator = Validator::make($request->all(), [
                'request_id' => 'required|exists:service_requests,id',
                'product_id' => 'required|exists:service_request_products,id',
                'pickups_id' => 'required|exists:service_request_product_pickups,id',
                'assigned_person_type' => 'required|in:delivery_man,engineer',
                'assigned_person_id' => 'required|exists:staff,id',
            ]);
        }

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $serviceRequest = ServiceRequest::findOrFail($request->request_id);
            $product = ServiceRequestProduct::findOrFail($request->product_id);
            $pickup = ServiceRequestProductPickup::findOrFail($request->pickups_id);

            // Get assigned person type and id
            if ($assignedPersonType === 'delivery_man') {
                $assignedPersonId = $request->assigned_person_id;
            } else {
                $assignedPersonId = $request->assigned_person_id;
            }

            if (empty($assignedPersonId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a ' . ($assignedPersonType === 'delivery_man' ? 'Delivery Man' : 'Engineer'),
                ], 422);
            }

            // Validate that pickup status is received
            if ($pickup->status !== 'received') {
                return response()->json([
                    'success' => false,
                    'message' => 'Return can only be assigned when pickup status is received.',
                ], 422);
            }

            // Validate that product status is diagnosis_completed
            if ($product->status !== 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => 'Return can only be assigned when product status is diagnosis_completed.',
                ], 422);
            }

            // Check if return record already exists for this pickup
            $existingReturn = ServiceRequestProductReturn::where('pickups_id', $pickup->id)->first();

            if ($existingReturn) {
                return response()->json([
                    'success' => false,
                    'message' => 'Return has already been assigned for this pickup.',
                ], 422);
            }

            // Create new return record
            $return = ServiceRequestProductReturn::create([
                'request_id' => $serviceRequest->id,
                'product_id' => $product->id,
                'pickups_id' => $pickup->id,
                'assigned_person_type' => $assignedPersonType,
                'assigned_person_id' => $assignedPersonId,
                'status' => 'assigned',
                'assigned_at' => now(),
            ]);

            // Update pickup status to 'returned'
            $pickup->update([
                'status' => 'returned',
                'returned_at' => now(),
            ]);

            // Check and update service request status based on return/pickup/product conditions
            StatusUpdateHelper::checkAllStatusConditions($pickup->request_id);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Return assigned successfully.',
                'return' => $return,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Return Assignment Failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error assigning return: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update return status to picked.
     */
    public function returnPicked(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'return_id' => 'required|exists:service_request_product_returns,id',
            'return_status' => 'required|in:picked',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $return = ServiceRequestProductReturn::findOrFail($request->return_id);

            // Only allow picked status update when current status is accepted
            if ($return->status !== 'accepted') {
                return response()->json([
                    'success' => false,
                    'message' => 'Return status can only be updated to picked when current status is accepted.',
                ], 422);
            }

            // Update return status to picked
            $return->update([
                'status' => 'picked',
                'picked_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Return status updated to picked successfully.',
                'return' => $return,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Return Picked Update Failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error updating return status: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mark part as picked from warehouse and update status.
     */
    public function partPicked(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'request_part_id' => 'required|exists:service_request_product_request_parts,id',
        ]);

        if ($validator->fails()) {
            return redirect()
                ->back()
                ->with('error', $validator->errors()->first());
        }

        DB::beginTransaction();

        try {
            $requestPart = ServiceRequestProductRequestPart::findOrFail($request->request_part_id);

            // Check if status allows picking (should be after assigned or ap_approved)
            $allowedStatuses = ['assigned', 'ap_approved', 'warehouse_approved'];
            if (! in_array($requestPart->status, $allowedStatuses)) {
                return redirect()
                    ->back()
                    ->with('error', 'Part cannot be picked in current status: ' . $requestPart->status);
            }

            if ($blocker = app(\App\Services\SparePartWorkflowService::class)->pickBlocker($requestPart)) {
                DB::rollBack();

                return redirect()->back()->with('error', $blocker);
            }

            // Update status to picked and set picked_at timestamp
            $requestPart->update([
                'status' => 'picked',
                'picked_at' => now(),
            ]);

            DB::commit();

            return redirect()
                ->back()
                ->with('success', 'Part marked as picked successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Part Picked Update Failed', [
                'error' => $e->getMessage(),
                'request_part_id' => $request->request_part_id,
            ]);

            return redirect()
                ->back()
                ->with('error', 'Error updating part status: ' . $e->getMessage());
        }
    }
}
