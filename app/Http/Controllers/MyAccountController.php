<?php

namespace App\Http\Controllers;

use App\Jobs\SendFcmNotification;
use App\Models\Amc;
use App\Models\AmcProduct;
use App\Models\AmcTicket;
use App\Models\CustomerAddressDetail;
use App\Models\Quotation;
use App\Models\QuotationProduct;
use App\Models\Staff;
use App\Models\Warranty;
use App\Notifications\CrmActivityNotification;
use App\Services\QuotationWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class MyAccountController extends Controller
{
    /**
     * Display the user's addresses page.
     */
    public function addresses()
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to view your orders.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to see your address.');
        }

        // Debug: Check what Auth::guard('customer_web')->id() returns
        $customerId = Auth::guard('customer_web')->id();

        // If using Customer model, get the actual customer ID
        $customer = Auth::user();
        if ($customer instanceof \App\Models\Customer) {
            $customerId = $customer->id;
        }

        $addresses = CustomerAddressDetail::where('customer_id', $customerId)
            ->orderBy('created_at', 'desc')
            ->get();

        return view('frontend.my-account-address', compact('addresses'));
    }

    /**
     * Store a new address.
     */
    public function storeAddress(Request $request): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to add addresses.',
            ], 401);
        }

        // Get customer ID from authenticated user
        $customer = Auth::user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $request->validate([
            'address1' => 'required|string|max:500',
            'address2' => 'nullable|string|max:500',
            'state' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'pincode' => 'required|string|max:10',
        ]);

        try {
            DB::beginTransaction();

            // Check if this address should be set as default (is_primary = 'yes')
            $isPrimary = $request->has('is_default') ? 'yes' : 'no';

            // If this address is being set as default, remove default from others
            if ($isPrimary === 'yes') {
                CustomerAddressDetail::where('customer_id', $customerId)
                    ->update(['is_primary' => 'no']);
            }

            $address = CustomerAddressDetail::create([
                'customer_id' => $customerId,
                'branch_name' => $request->input('branch_name', 'Primary'),
                'address1' => $request->address1,
                'address2' => $request->address2,
                'state' => $request->state,
                'city' => $request->city,
                'country' => $request->country,
                'pincode' => $request->pincode,
                'is_primary' => $isPrimary,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Address added successfully!',
                'address' => $address,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error adding address: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while adding the address.',
            ], 500);
        }
    }

    /**
     * Get address data for editing.
     */
    public function getAddress($id): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to access addresses.',
            ], 401);
        }

        $customer = Auth::user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $address = CustomerAddressDetail::where('id', $id)
            ->where('customer_id', $customerId)
            ->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Address not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'address' => $address,
        ]);
    }

    /**
     * Update an existing address.
     */
    public function updateAddress(Request $request, $id): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to update addresses.',
            ], 401);
        }

        $customer = Auth::user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $address = CustomerAddressDetail::where('id', $id)
            ->where('customer_id', $customerId)
            ->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Address not found.',
            ], 404);
        }

        $request->validate([
            'address1' => 'required|string|max:500',
            'address2' => 'nullable|string|max:500',
            'state' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'pincode' => 'required|string|max:10',
        ]);

        try {
            DB::beginTransaction();

            // Check if this address should be set as default (is_primary = 'yes')
            $isPrimary = $request->has('is_default') ? 'yes' : 'no';

            // If this address is being set as default, remove default from others
            if ($isPrimary === 'yes' && $address->is_primary !== 'yes') {
                CustomerAddressDetail::where('customer_id', $customerId)
                    ->where('id', '!=', $id)
                    ->update(['is_primary' => 'no']);
            }

            $address->update([
                'branch_name' => $request->input('branch_name', $address->branch_name),
                'address1' => $request->address1,
                'address2' => $request->address2,
                'state' => $request->state,
                'city' => $request->city,
                'country' => $request->country,
                'pincode' => $request->pincode,
                'is_primary' => $isPrimary,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Address updated successfully!',
                'address' => $address->fresh(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating address: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating the address.',
            ], 500);
        }
    }

    /**
     * Delete an address.
     */
    public function deleteAddress($id): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to delete addresses.',
            ], 401);
        }

        $customer = Auth::user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $address = CustomerAddressDetail::where('id', $id)
            ->where('customer_id', $customerId)
            ->first();

        if (! $address) {
            return response()->json([
                'success' => false,
                'message' => 'Address not found.',
            ], 404);
        }

        try {
            $address->delete();

            return response()->json([
                'success' => true,
                'message' => 'Address deleted successfully!',
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting address: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while deleting the address.',
            ], 500);
        }
    }

    /**
     * Show account details page
     */
    public function accountDetails()
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to access your account.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to see your account detail.');
        }

        $customer = Auth::guard('customer_web')->user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();
        $primaryAddress = CustomerAddressDetail::where('is_primary', 'yes')
            ->where('customer_id', $customerId)
            ->first();
        // dd($customer,$primaryAddress);

        return view('frontend.my-account-edit', compact('customer', 'primaryAddress'));
    }

    /**
     * Display the user's AMC service requests
     */
    public function amcServices()
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to access your account.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to see your Amc detail.');
        }

        // Debug: Check what Auth::guard('customer_web')->id() returns
        $customerId = Auth::guard('customer_web')->id();

        // If using Customer model, get the actual customer ID
        $customer = Auth::guard('customer_web')->user();
        if ($customer instanceof \App\Models\Customer) {
            $customerId = $customer->id;
        }

        // Get AMC services for the logged-in user (by email)
        // $servicesRequest = \App\Models\ServiceRequest::where('customer_id', $customer->id)
        //     ->whereNotNull('amc_plan_id') // Only AMC services
        //     ->with('customer') // Load relationship (if defined in model)
        //     ->orderBy('created_at', 'desc')
        //     ->get();

        $servicesRequest = Amc::with('customer')
            ->withCount('amcProducts')
            ->where('customer_id', $customerId)
            ->whereNotNull('amc_plan_id')
            ->orderBy('created_at', 'desc')
            ->get();

        $warranties = $this->getCustomerWarranties($customer);

        return view('frontend.my-account-amc', compact('servicesRequest', 'warranties') + MyAccountServiceRequestController::overview((int) $customerId, MyAccountServiceRequestController::requestedType(request())));
    }

    /**
     * Display the customer's product warranties and warranty claim turnaround times.
     */
    public function warranties()
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to see your warranty details.');
        }

        $customer = Auth::guard('customer_web')->user();
        $warranties = $this->getCustomerWarranties($customer);

        return view('frontend.my-account-warranty', compact('warranties'));
    }

    private function getCustomerWarranties($customer)
    {
        if (! $customer) {
            return collect();
        }

        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();
        $phone = trim((string) ($customer->phone ?? ''));

        $amcSerials = AmcProduct::whereHas('amc', fn ($q) => $q->where('customer_id', $customerId))
            ->pluck('mac_address')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Warranty::with([
            'product.brand',
            'product.parentCategorie',
            'product.subCategorie',
            'order',
            'claims',
            'openClaim',
        ])
            ->where(function ($query) use ($customerId, $phone, $amcSerials) {
                $query->where('customer_id', $customerId)
                    ->orWhereHas('order', fn ($oq) => $oq->where('customer_id', $customerId));

                if ($phone !== '') {
                    $query->orWhere('customer_phone', $phone);
                }

                if (! empty($amcSerials)) {
                    $query->orWhereIn('serial_number', $amcSerials)
                        ->orWhereIn('original_serial_number', $amcSerials);
                }
            })
            ->latest('id')
            ->get();
    }

    /**
     * Display detailed view of a specific AMC service
     */
    public function viewAmcService($id)
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to access your account.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to see your AMC Detail page.');
        }

        $customer = Auth::guard('customer_web')->user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:amcs,id',
        ]);

        if ($validator->fails()) {
            return redirect()->route('my-account-amc')->with('error', 'AMC service not found.');
        }

        try {

            $amcService = Amc::with([
                'amcPlan',
                'customer',
                'customer.companyDetails',
                'customer.branches',
                'amcProducts',
                'amcScheduleMeetings',
                'amcScheduleMeetings.activeAssignment.engineer',
                'amcScheduleMeetings.activeAssignment.transferredTo',
                'amcScheduleMeetings.remoteSupportJob.engineer',
                'amcScheduleMeetings.serviceRequest',
            ])
                ->withCount('amcProducts')
                ->where('id', $id)->where('customer_id', $customerId)->firstOrFail();

            return view('frontend.my-account-amc-view', compact('amcService'));
        } catch (\Exception $e) {
            Log::error('Error viewing AMC service: '.$e->getMessage());

            return redirect()->route('my-account-amc')->with('error', 'Error loading AMC service details.');
        }
    }

    /**
     * Display the user's Non-AMC service requests
     */
    public function nonAmcServices()
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->route('login')->with('error', 'Please login to access your account.');
        }

        $user = Auth::user();

        // Get Non-AMC services for the logged-in user (by email)
        $nonAmcServices = \App\Models\NonAmcService::where('email', $user->email)
            ->with(['products'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('frontend.my-account-non-amc', compact('nonAmcServices'));
    }

    /**
     * Update user profile
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.Auth::guard('customer_web')->id(),
            'phone' => 'nullable|string|max:20',
        ]);

        try {
            $user = Auth::user();

            $user->update([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'name' => $request->first_name.' '.$request->last_name, // Update full name
                'email' => $request->email,
                'phone' => $request->phone,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating profile: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating profile: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show change password page
     */
    public function changePassword()
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to access your account.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to change password.');
        }
        return view('frontend.my-account-password');
    }

    /**
     * Update user password
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|string|min:8|confirmed',
            'new_password_confirmation' => 'required',
        ], [
            'new_password.min' => 'New password must be at least 8 characters long.',
            'new_password.confirmed' => 'New password and confirm password do not match.',
            'current_password.required' => 'Current password is required.',
            'new_password.required' => 'New password is required.',
            'new_password_confirmation.required' => 'Confirm password is required.',
        ]);

        try {
            $user = Auth::user();

            // Verify current password
            if (! Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Current password is incorrect.',
                ], 422);
            }

            // Check if new password is different from current password
            if (Hash::check($request->new_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'New password must be different from current password.',
                ], 422);
            }

            // Update password
            $user->update([
                'password' => Hash::make($request->new_password),
            ]);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'success' => true,
                'message' => 'Password updated successfully. Please login again with your new password.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating password: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating your password.',
            ], 500);
        }
    }

    // Ticket Page
    public function ticket()
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to view your tickets.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to see your ticket.');
        }

        $customer = Auth::guard('customer_web')->user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $amcTickets = AmcTicket::with(['amc'])
            ->where('customer_id', $customerId)
            ->orderBy('created_at', 'desc')
            ->get();

        return view('frontend.my-account-ticket', compact('amcTickets'));
    }

    /**
     * Lookup a product by scanned barcode or serial number inside customer AMC.
     */
    public function lookupAmcProductByBarcode(Request $request, $id, QuotationWorkflowService $workflow): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to look up product details.',
            ], 401);
        }

        $customerId = $this->currentCustomerId();
        $code = trim((string) $request->query('code', ''));

        if ($code === '') {
            return response()->json([
                'success' => false,
                'message' => 'Please scan or enter a barcode or serial number.',
            ], 422);
        }

        $amc = Amc::with(['amcPlan', 'amcProducts'])
            ->where('id', $id)
            ->where('customer_id', $customerId)
            ->first();

        if (! $amc) {
            return response()->json([
                'success' => false,
                'message' => 'AMC service not found.',
            ], 404);
        }

        $resolved = $this->resolveCustomerBarcodeProduct($amc, $customerId, $code, $workflow);

        if (! $resolved) {
            return response()->json([
                'success' => false,
                'message' => 'No product found matching barcode or serial number "' . $code . '" for your account.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product details found.',
            'data'    => $resolved,
        ]);
    }

    /**
     * Store a new AMC ticket (with optional scanned barcode / product snapshot).
     */
    public function storeAmcTicket(Request $request, QuotationWorkflowService $workflow): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to raise a ticket.',
            ], 401);
        }

        $customer = Auth::guard('customer_web')->user();
        $customerId = $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();

        $request->validate([
            'amc_id'               => 'required|exists:amcs,id',
            'subject'              => 'required|string|max:255',
            'description'          => 'nullable|string',
            'priority'             => 'nullable|in:low,medium,high',
            'barcode_value'        => 'nullable|string|max:255',
            'serial_number'        => 'nullable|string|max:255',
            'amc_product_id'       => 'nullable|integer',
            'quotation_product_id' => 'nullable|integer',
            'product_name'         => 'nullable|string|max:255',
            'product_brand'        => 'nullable|string|max:255',
            'product_model'        => 'nullable|string|max:255',
            'product_type'         => 'nullable|string|max:255',
            'warranty_status'      => 'nullable|string|max:100',
        ]);

        try {
            $amc = Amc::with(['amcPlan', 'amcProducts'])
                ->where('id', $request->amc_id)
                ->where('customer_id', $customerId)
                ->first();

            if (! $amc) {
                return response()->json([
                    'success' => false,
                    'message' => 'AMC service not found.',
                ], 404);
            }

            $lookupCode = trim((string) ($request->input('barcode_value') ?: $request->input('serial_number')));
            $resolved = $lookupCode !== ''
                ? $this->resolveCustomerBarcodeProduct($amc, (int) $customerId, $lookupCode, $workflow)
                : null;

            $ticket = \App\Models\AmcTicket::create([
                'ticket_no'            => \App\Models\AmcTicket::generateTicketNo(),
                'customer_id'          => $customerId,
                'amc_id'               => $request->amc_id,
                'amc_product_id'       => $resolved['amc_product_id'] ?? $request->input('amc_product_id'),
                'quotation_product_id' => $resolved['quotation_product_id'] ?? $request->input('quotation_product_id'),
                'service_id'           => $amc->request_id,
                'barcode_value'        => $resolved['barcode_value'] ?? $request->input('barcode_value'),
                'serial_number'        => $resolved['serial_number'] ?? $request->input('serial_number'),
                'product_name'         => $resolved['product_name'] ?? $request->input('product_name'),
                'product_brand'        => $resolved['brand'] ?? $request->input('product_brand'),
                'product_model'        => $resolved['model'] ?? $request->input('product_model'),
                'product_type'         => $resolved['device_type'] ?? $request->input('product_type'),
                'warranty_status'      => $resolved['warranty_status'] ?? $request->input('warranty_status'),
                'subject'              => $request->subject,
                'description'          => $request->description,
                'product_snapshot'     => $resolved,
                'priority'             => $request->input('priority', 'low') ?: 'low',
                'status'               => 'pending',
            ]);

            $this->notifyCrmNewSupportTicket($ticket, $amc);

            return response()->json([
                'success' => true,
                'message' => 'Ticket raised successfully!',
                'ticket' => $ticket->fresh(),
            ]);
        } catch (\Exception $e) {
            Log::error('Error creating AMC ticket: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error creating ticket: '.$e->getMessage(),
            ], 500);
        }
    }

    private function resolveCustomerBarcodeProduct(Amc $amc, int $customerId, string $code, QuotationWorkflowService $workflow): ?array
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $barcodeData = $workflow->lookupByBarcode($trimmed);
        $quotationProduct = null;

        if ($barcodeData && ! empty($barcodeData['product_id'])) {
            $quotationProduct = QuotationProduct::with('quotation.leadDetails')
                ->find($barcodeData['product_id']);
            $ownerCustomerId = (int) ($quotationProduct?->quotation?->leadDetails?->customer_id ?? 0);

            // Allow only if linked to this customer (or fallback check in AMC products)
            if ($ownerCustomerId !== 0 && $ownerCustomerId !== $customerId) {
                $barcodeData = null;
                $quotationProduct = null;
            }
        }

        $amc->loadMissing(['amcProducts', 'amcPlan']);
        $amcProduct = $amc->amcProducts->first(function (AmcProduct $p) use ($trimmed) {
            return strcasecmp((string) $p->barcode, $trimmed) === 0
                || strcasecmp((string) $p->mac_address, $trimmed) === 0
                || strcasecmp((string) $p->sku, $trimmed) === 0
                || stripos((string) $p->description, 'Barcode: ' . $trimmed) !== false;
        });

        if (! $amcProduct && $barcodeData) {
            $serial = (string) ($barcodeData['serial_number'] ?? '');
            $barVal = (string) ($barcodeData['barcode_value'] ?? '');
            $amcProduct = $amc->amcProducts->first(function (AmcProduct $p) use ($serial, $barVal) {
                return ($serial !== '' && strcasecmp((string) $p->mac_address, $serial) === 0)
                    || ($barVal !== '' && stripos((string) $p->description, 'Barcode: ' . $barVal) !== false);
            });
        }

        if (! $barcodeData && ! $amcProduct) {
            return null;
        }

        $extractedBarcode = $barcodeData['barcode_value'] ?? $amcProduct?->barcode;
        if (! $extractedBarcode && $amcProduct && preg_match('/Barcode:\s*([A-Za-z0-9\-_]+)/i', (string) $amcProduct->description, $m)) {
            $extractedBarcode = $m[1];
        }

        return [
            'amc_product_id'       => $amcProduct?->id,
            'quotation_product_id' => $quotationProduct?->id ?? ($barcodeData['product_id'] ?? null),
            'barcode_value'        => $extractedBarcode ?: $trimmed,
            'barcode_image_url'    => $barcodeData['barcode_image_url'] ?? null,
            'product_name'         => $barcodeData['product_name'] ?? $amcProduct?->name,
            'brand'                => $barcodeData['brand'] ?? $amcProduct?->brand,
            'model'                => $barcodeData['model'] ?? $amcProduct?->model_no,
            'device_type'          => $barcodeData['device_type'] ?? ($amcProduct?->productType?->device_type ?? $amcProduct?->type),
            'serial_number'        => $barcodeData['serial_number'] ?? $amcProduct?->mac_address,
            'sku'                  => $barcodeData['sku'] ?? $amcProduct?->sku,
            'hsn'                  => $barcodeData['hsn'] ?? $amcProduct?->hsn,
            'os_version'           => $barcodeData['os_version'] ?? null,
            'purchase_date'        => $barcodeData['purchase_date'] ?? ($amcProduct?->purchase_date ? \Carbon\Carbon::parse($amcProduct->purchase_date)->format('Y-m-d') : null),
            'physical_condition'   => $barcodeData['physical_condition'] ?? null,
            'installed_software'   => $barcodeData['installed_software'] ?? null,
            'existing_issues'      => $barcodeData['existing_issues'] ?? null,
            'description'          => $barcodeData['description'] ?? $amcProduct?->description,
            'warranty_status'      => $barcodeData['warranty_status'] ?? null,
            'warranty_type'        => $barcodeData['warranty_type'] ?? null,
            'warranty_start_date'  => $barcodeData['warranty_start_date'] ?? null,
            'warranty_expiry_date' => $barcodeData['warranty_expiry_date'] ?? null,
            'warranty_provider'    => $barcodeData['warranty_provider'] ?? null,
            'warranty_ref_number'  => $barcodeData['warranty_ref_number'] ?? null,
            'amc_plan_name'        => $barcodeData['amc_plan_name'] ?? $amc->amcPlan?->plan_name,
            'amc_category'         => $barcodeData['amc_category'] ?? null,
            'amc_start_date'       => $barcodeData['amc_start_date'] ?? null,
            'amc_valid_till'       => $barcodeData['amc_valid_till'] ?? null,
            'quotation_number'     => $barcodeData['quotation_number'] ?? null,
        ];
    }

    private function notifyCrmNewSupportTicket(AmcTicket $ticket, Amc $amc): void
    {
        try {
            $recipients = Staff::query()
                ->where(function ($q) {
                    $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'Inactive', 'deleted']);
                })
                ->get();

            if ($recipients->isEmpty()) {
                return;
            }

            $productSummary = $ticket->product_name
                ? " ({$ticket->product_name}" . ($ticket->serial_number ? " / SN: {$ticket->serial_number}" : '') . ')'
                : '';

            $url = route('support-ticket.view', $ticket->id);
            $title = 'New AMC Support Ticket Raised';
            $body = "Ticket #{$ticket->ticket_no}{$productSummary}: {$ticket->subject}";

            $payload = [
                'title'      => $title,
                'message'    => $body,
                'category'   => 'support_ticket',
                'route_name' => 'support_ticket_created',
                'url'        => $url,
                'created_at' => now()->toIso8601String(),
            ];

            $recipients->each(fn (Staff $staff) => $staff->notify(new CrmActivityNotification($payload)));

            SendFcmNotification::dispatch(
                $recipients->pluck('id')->all(),
                $title,
                $body,
                [
                    'category'  => 'support_ticket',
                    'type'      => 'support_ticket_created',
                    'ticket_id' => (string) $ticket->id,
                    'ticket_no' => (string) $ticket->ticket_no,
                    'url'       => $url,
                ]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function currentCustomerId(): ?int
    {
        $customer = Auth::guard('customer_web')->user();
        if (! $customer) {
            return null;
        }

        return $customer instanceof \App\Models\Customer ? $customer->id : $customer->getAuthIdentifier();
    }

    private function customerQuotationsQuery(int $customerId)
    {
        return Quotation::with(['leadDetails.customer', 'products', 'amcDetail.amcPlan', 'messages'])
            ->where('status', '!=', 'draft')
            ->whereHas('leadDetails', function ($q) use ($customerId) {
                $q->where('customer_id', $customerId);
            })
            ->orderByDesc('sent_at')
            ->orderByDesc('created_at');
    }

    private function findCustomerQuotation(int $id, int $customerId): ?Quotation
    {
        return Quotation::with(['leadDetails.customer', 'leadDetails.customerAddress', 'products', 'amcDetail.amcPlan', 'messages'])
            ->where('id', $id)
            ->where('status', '!=', 'draft')
            ->whereHas('leadDetails', function ($q) use ($customerId) {
                $q->where('customer_id', $customerId);
            })
            ->first();
    }

    public function dashboard()
    {
        $quotations = collect();
        $services = [];
        if (Auth::guard('customer_web')->check() && ($customerId = $this->currentCustomerId())) {
            $quotations = $this->customerQuotationsQuery($customerId)->get();
            $services = MyAccountServiceRequestController::overview((int) Auth::guard('customer_web')->id(), MyAccountServiceRequestController::requestedType(request()));
        }

        return view('frontend.my-account', compact('quotations') + $services);
    }

    public function quotations()
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to view your quotations.');
        }

        $customerId = $this->currentCustomerId();
        $quotations = $this->customerQuotationsQuery($customerId)->get();

        return view('frontend.my-account-quotations', compact('quotations'));
    }

    public function viewQuotation($id)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to view quotation details.');
        }

        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        return view('frontend.my-account-quotation-view', compact('quotation'));
    }

    public function approveQuotation(Request $request, $id, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to approve quotations.');
        }

        $customer = Auth::guard('customer_web')->user();
        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        if (! in_array($quotation->status, ['sent', 'draft'])) {
            return redirect()->back()->with('error', 'This quotation has already been processed.');
        }

        $workflow->acceptByCustomer(
            $quotation,
            $customer instanceof \App\Models\Customer ? $customer : null,
            $request->input('message')
        );

        return redirect()->back()->with('success', "Quotation {$quotation->quote_number} approved successfully.");
    }

    public function rejectQuotation(Request $request, $id, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to reject quotations.');
        }

        $request->validate([
            'reason' => 'nullable|string|max:2000',
        ]);

        $customer = Auth::guard('customer_web')->user();
        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        if (! in_array($quotation->status, ['sent', 'draft'])) {
            return redirect()->back()->with('error', 'This quotation has already been processed.');
        }

        $workflow->rejectByCustomer(
            $quotation,
            $customer instanceof \App\Models\Customer ? $customer : null,
            $request->input('reason')
        );

        return redirect()->back()->with('success', "Quotation {$quotation->quote_number} rejected.");
    }

    public function storeQuotationMessage(Request $request, $id, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Please login to send a message.'], 401);
            }
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to send a message.');
        }

        $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $customer = Auth::guard('customer_web')->user();
        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Quotation not found.'], 404);
            }
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        $senderName = $customer instanceof \App\Models\Customer
            ? trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''))
            : 'Customer';

        $msg = $workflow->addMessage(
            $quotation,
            'customer',
            $customerId,
            $senderName,
            $request->input('message')
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Message sent successfully.',
                'data'    => $msg,
            ]);
        }

        return redirect()->back()->with('success', 'Your message has been sent to our team.');
    }

    public function downloadQuotationPdf($id, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to download quotations.');
        }

        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        return $workflow->downloadQuotationPdf($quotation);
    }

    public function downloadProductBarcode($id, $productId, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to download barcodes.');
        }

        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        $workflow->ensureBarcodesForQuotation($quotation);
        $product = $quotation->products()->find($productId);

        if (! $product || ! $product->barcode_image_url || ! file_exists(public_path($product->barcode_image_url))) {
            return redirect()->back()->with('error', 'Barcode image not found.');
        }

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $product->barcode_value) ?: $product->id;

        return response()->download(
            public_path($product->barcode_image_url),
            'Barcode-' . $safeCode . '.png',
            ['Content-Type' => 'image/png']
        );
    }

    public function downloadBarcodesPdf($id, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to download barcodes.');
        }

        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        return $workflow->downloadBarcodesPdf($quotation);
    }

    public function downloadBarcodesWord($id, QuotationWorkflowService $workflow)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to download barcodes.');
        }

        $customerId = $this->currentCustomerId();
        $quotation = $this->findCustomerQuotation((int) $id, $customerId);

        if (! $quotation) {
            return redirect()->route('my-account-quotations')->with('error', 'Quotation not found.');
        }

        return $workflow->downloadBarcodesWord($quotation);
    }
}
