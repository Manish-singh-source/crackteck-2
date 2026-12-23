<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ReturnOrder;
use App\Models\ServiceRequestProductPickup;
use App\Models\ServiceRequestProductRequestPart;
use App\Models\Staff;
use App\Models\StaffAadharDetail;
use App\Models\StaffPanCardDetail;
use App\Models\StaffVehicleDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DeliveryOrderController extends Controller
{
    protected function getRoleId($roleId)
    {
        return [
            1 => 'engineer',
            2 => 'delivery_man',
            3 => 'sales_person',
            4 => 'customers',
        ][$roleId] ?? null;
    }

    public function sendDltSms($phoneNumbers, $templateId, $variablesValues)
    {
        $apiKey = env('FAST2SMS_API_KEY');
        $senderId = env('FAST2SMS_SENDER_ID');

        $payload = [
            'route' => 'dlt',
            'sender_id' => $senderId,
            'message' => $templateId, // Template ID (numeric)
            'variables_values' => $variablesValues, // OTP value
            'flash' => 0,
            'numbers' => is_array($phoneNumbers) ? implode(',', $phoneNumbers) : $phoneNumbers,
        ];

        try {
            $response = Http::withHeaders([
                'authorization' => $apiKey,
            ])->asForm()->post('https://www.fast2sms.com/dev/bulkV2', $payload);

            // Log the response for debugging
            Log::info('Fast2SMS Response', [
                'status' => $response->status(),
                'body' => $response->body(),
                'payload' => $payload,
            ]);

            if ($response->successful()) {
                $responseData = $response->json();

                return $responseData['return'] ?? false;
            }

            Log::error('Fast2SMS Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        } catch (\Exception $e) {
            Log::error('Fast2SMS Exception: ' . $e->getMessage());

            return false;
        }
    }

    public function acceptOrder(Request $request, $order_id)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            $order = Order::where('id', $order_id)->first();

            if (! $order) {
                return response()->json(['message' => 'Order not found'], 404);
            }

            if ($order->assigned_person_id != $request->user_id) {
                return response()->json(['message' => 'Order already accepted by another person'], 400);
            }

            $order->update(['status' => 'order_accepted', 'accepted_at' => now()]);
            $order->save();

            return response()->json(['message' => 'Order accepted successfully'], 200);
        }
    }

    public function allOrders(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }
        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            $orders = Order::with(['orderItems.product.warehouse', 'orderItems.productSerial', 'customer.addressDetails', 'shippingAddress'])
                ->where('assigned_person_id', $request->user_id);

            if ($request->filled('status')) {
                $orders->where('status', $request->status);
            }

            $orders = $orders->get();

            $orders->transform(function ($order) {
                $order->orderItems->transform(function ($item) {
                    $item->product_serial_code = $item->productSerial->auto_generated_serial ?? null;
                    $item->product_serial_codes = $item->pickedSerials()->map(fn ($s) => $s->manual_serial ?: $s->auto_generated_serial)->values();
                    $item->product_details = $item->product;
                    $item->warehouse_details = $item->product->warehouse ?? null;
                    unset($item->product, $item->productSerial);
                    return $item;
                });

                return $order;
            });

            return response()->json(['orders' => $orders], 200);
        }
    }

    public function orderDetails(Request $request, $order_id)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);
        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {

            $order = Order::with(['orderItems.product.warehouse', 'orderItems.productSerial', 'customer.addressDetails', 'shippingAddress'])
                ->where('id', $order_id)
                ->first();

            if (!$order) {
                return response()->json(['message' => 'Order not found'], 404);
            }

            $order->orderItems->transform(function ($item) {
                $item->product_serial_code = $item->productSerial->auto_generated_serial ?? null;
                    $item->product_serial_codes = $item->pickedSerials()->map(fn ($s) => $s->manual_serial ?: $s->auto_generated_serial)->values();
                $item->product_details = $item->product;
                $item->warehouse_details = $item->product->warehouse ?? null;
                unset($item->product, $item->productSerial);
                return $item;
            });

            return response()->json(['order' => $order], 200);
        }
    }

    public function updateOrderProfile(Request $request, $order_id)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
            'profile' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            if ($request->hasFile('profile')) {
                $file = $request->file('profile');
                $filename = time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/orders/profile'), $filename);
                $request->merge(['profile' => 'uploads/e-commerce/orders/profile/' . $filename]);
            }

            $order = Order::where('id', $order_id)->first();

            if (! $order) {
                return response()->json(['message' => 'Order not found'], 404);
            }
            $order->profile = $filename;
            $order->save();

            return response()->json(['message' => 'Order updated successfully'], 200);
        }
    }

    public function updateOrderOtp(Request $request, $order_id)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            $order = Order::with('customer')->where('id', $order_id)->first();

            if (! $order) {
                return response()->json(['message' => 'Order not found'], 404);
            }

            if ($order->status != 'product_taken') {
                return response()->json(['success' => false, 'message' => 'Please first pick the product from warehouse'], 400);
            }

            $customer = $order->customer;
            if (!$customer || !$customer->phone) {
                return response()->json(['message' => 'Customer phone number not found'], 404);
            }

            $otp = rand(1000, 9999);
            $order->otp = $otp;
            $order->otp_expiry = now()->addMinutes(5);
            $order->save();

            $templateId = env('FAST2SMS_TEMPLATE_ID');

            $success = $this->sendDltSms(
                $customer->phone,
                $templateId,
                $otp
            );

            if (! $success) {
                return response()->json(['message' => 'Failed to send OTP'], 500);
            }

            return response()->json(['message' => 'OTP sent successfully'], 200);
        }
    }

    public function verifyOrderOtp(Request $request, $order_id)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
            'otp' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            $order = Order::where('id', $order_id)->first();

            if (! $order) {
                return response()->json(['message' => 'Order not found'], 404);
            }

            if ($order->otp != $request->otp) {
                return response()->json(['message' => 'Invalid OTP'], 400);
            }

            if (now()->gt($order->otp_expiry)) {
                return response()->json(['message' => 'OTP expired'], 400);
            }

            $order->otp = null;
            $order->otp_expiry = null;
            $order->status = 'delivered';
            $order->delivered_at = now();
            $order->save();

            // Update all order items status to delivered
            foreach ($order->orderItems as $orderItem) {
                $orderItem->item_status = 'delivered';
                $orderItem->save();
            }

            return response()->json(['message' => 'OTP verified successfully'], 200);
        }
    }

    public function deliveredOrderDetails(Request $request, $order_id)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            $order = Order::where('id', $order_id)->where('status', 'delivered')->first();

            if (! $order) {
                return response()->json(['message' => 'Order not found'], 404);
            }

            return response()->json(['order' => $order], 200);
        }
    }

    public function getVehicleDetails(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $vehicleDetails = StaffVehicleDetail::where('staff_id', $request->user_id)->first();

            if (! $vehicleDetails) {
                return response()->json(['message' => 'Vehicle details not found'], 404);
            }

            return response()->json(['vehicle_details' => $vehicleDetails], 200);
        }
    }

    public function vehicleRegistration(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'vehicle_type' => 'required|string',
            'vehicle_number' => 'required|string',
            'driving_license_no' => 'required|string',
            'driving_license_back_path' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'driving_license_front_path' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            if ($request->hasFile('driving_license_front_path')) {
                $file = $request->file('driving_license_front_path');
                $filename = time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/vehicles'), $filename);
                $request->merge(['driving_license_front_path' => 'uploads/e-commerce/delivery/vehicles/' . $filename]);
                $driving_license_front_path = 'uploads/e-commerce/delivery/vehicles/' . $filename;
            }

            if ($request->hasFile('driving_license_back_path')) {
                $file = $request->file('driving_license_back_path');
                $filename = time() . '_back.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/vehicles'), $filename);
                $request->merge(['driving_license_back_path' => 'uploads/e-commerce/delivery/vehicles/' . $filename]);
                $driving_license_back_path = 'uploads/e-commerce/delivery/vehicles/' . $filename;
            }

            $deliveryMan = Staff::where('id', $request->user_id)->first();
            if (! $deliveryMan) {
                return response()->json(['message' => 'Delivery man not found'], 404);
            }

            $alreadyExists = StaffVehicleDetail::where('staff_id', $request->user_id)->exists();

            if ($alreadyExists) {
                return response()->json([
                    'success' => false,
                    'message' => 'You can not add more than one vehicle detail.',
                ], 409);
            }

            $vehicalRegistration = new StaffVehicleDetail;
            $vehicalRegistration->staff_id = $request->user_id;
            $vehicalRegistration->vehicle_type = $request->vehicle_type;
            $vehicalRegistration->vehicle_number = $request->vehicle_number;
            $vehicalRegistration->driving_license_no = $request->driving_license_no;

            $vehicalRegistration->driving_license_back_path = $request->driving_license_back_path;
            if ($request->hasFile('driving_license_front_path')) {
                $vehicalRegistration->driving_license_front_path = $driving_license_front_path;
            }
            if ($request->hasFile('driving_license_back_path')) {
                $vehicalRegistration->driving_license_back_path = $driving_license_back_path;
            }
            $vehicalRegistration->save();

            return response()->json(['message' => 'Vehicle registered successfully'], 200);
        }
    }

    public function updateVehicleRegistration(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'vehicle_type' => 'required|string',
            'vehicle_number' => 'required|string',
            'driving_license_no' => 'required|string',
            'driving_license_back_path' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'driving_license_front_path' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $vehicalRegistration = StaffVehicleDetail::where('staff_id', $request->user_id)->first();
            if (! $vehicalRegistration) {
                return response()->json(['message' => 'Vehicle registration not found'], 404);
            }

            $vehicalRegistration->vehicle_type = $request->vehicle_type;
            $vehicalRegistration->vehicle_number = $request->vehicle_number;
            $vehicalRegistration->driving_license_no = $request->driving_license_no;

            if ($request->hasFile('driving_license_front_path')) {
                $file = $request->file('driving_license_front_path');
                $filename = time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/vehicles'), $filename);
                $request->merge(['driving_license_front_path' => 'uploads/e-commerce/delivery/vehicles/' . $filename]);
                $driving_license_front_path = 'uploads/e-commerce/delivery/vehicles/' . $filename;
            }

            if ($request->hasFile('driving_license_back_path')) {
                $file = $request->file('driving_license_back_path');
                $filename = time() . '_back.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/vehicles'), $filename);
                $request->merge(['driving_license_back_path' => 'uploads/e-commerce/delivery/vehicles/' . $filename]);
                $driving_license_back_path = 'uploads/e-commerce/delivery/vehicles/' . $filename;
            }

            $vehicalRegistration->save();

            return response()->json(['message' => 'Vehicle registration updated successfully'], 200);
        }
    }

    public function getAadharDetails(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $deliveryMan = Staff::where('id', $request->user_id)->first();

            if (! $deliveryMan) {
                return response()->json(['message' => 'Delivery man not found'], 404);
            }

            $aadharDetails = StaffAadharDetail::where('staff_id', $request->user_id)->first();

            if (! $aadharDetails) {
                return response()->json(['message' => 'Aadhar details not found'], 404);
            }

            return response()->json(['aadhar_details' => $aadharDetails], 200);
        }
    }

    public function storeAadhar(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'aadhar_number' => 'required|string',
            'aadhar_front_path' => 'required|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
            'aadhar_back_path' => 'required|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            if ($request->hasFile('aadhar_front_path')) {
                $file = $request->file('aadhar_front_path');
                $frontFile = time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/aadhar'), $frontFile);
                $request->merge(['aadhar_front_path' => 'uploads/e-commerce/delivery/aadhar/' . $frontFile]);
                $aadhar_front_path = 'uploads/e-commerce/delivery/aadhar/' . $frontFile;
            }

            if ($request->hasFile('aadhar_back_path')) {
                $file = $request->file('aadhar_back_path');
                $backFile = time() . '_back.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/aadhar'), $backFile);
                $request->merge(['aadhar_back_path' => 'uploads/e-commerce/delivery/aadhar/' . $backFile]);
                $aadhar_back_path = 'uploads/e-commerce/delivery/aadhar/' . $backFile;
            }

            $deliveryMan = Staff::where('id', $request->user_id)->first();
            if (! $deliveryMan) {
                return response()->json(['message' => 'Delivery man not found'], 404);
            }

            $alreadyExists = StaffAadharDetail::where('staff_id', $request->user_id)->exists();

            if ($alreadyExists) {
                return response()->json([
                    'success' => false,
                    'message' => 'You can not add more than one Aadhar detail.',
                ], 409);
            }

            $aadharDetails = new StaffAadharDetail;
            $aadharDetails->staff_id = $request->user_id;
            $aadharDetails->aadhar_number = $request->aadhar_number;
            if ($request->hasFile('aadhar_front_path')) {
                $aadharDetails->aadhar_front_path = $aadhar_front_path;
            }
            if ($request->hasFile('aadhar_back_path')) {
                $aadharDetails->aadhar_back_path = $aadhar_back_path;
            }
            $aadharDetails->save();

            return response()->json(['message' => 'Aadhar details added successfully'], 200);
        }
    }

    public function updateAadhar(Request $request)
    {
        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'aadhar_number' => 'required|string',
            'aadhar_front_path' => 'nullable|file|mimes:jpeg,png,jpg,gif|max:2048',
            'aadhar_back_path' => 'nullable|file|mimes:jpeg,png,jpg,gif|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $aadharDetails = StaffAadharDetail::where('staff_id', $request->user_id)->first();
            if (! $aadharDetails) {
                return response()->json(['message' => 'Aadhar details not found'], 404);
            }

            $aadharDetails->aadhar_number = $request->aadhar_number;

            if ($request->hasFile('aadhar_front_path')) {
                $file = $request->file('aadhar_front_path');
                $frontFile = time() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/aadhar'), $frontFile);
                $aadharDetails->aadhar_front_path = 'uploads/e-commerce/delivery/aadhar/' . $frontFile;
            }

            if ($request->hasFile('aadhar_back_path')) {
                $file = $request->file('aadhar_back_path');
                $backFile = time() . '_back.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/aadhar'), $backFile);
                $aadharDetails->aadhar_back_path = 'uploads/e-commerce/delivery/aadhar/' . $backFile;
            }

            $aadharDetails->save();

            return response()->json(['message' => 'Aadhar details updated successfully'], 200);
        }
    }

    public function getPanCardDetails(Request $request)
    {

        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $deliveryMan = Staff::where('id', $request->user_id)->first();

            if (! $deliveryMan) {
                return response()->json(['message' => 'Delivery man not found'], 404);
            }

            $panCardDetails = StaffPanCardDetail::where('staff_id', $request->user_id)->first();

            if (! $panCardDetails) {
                return response()->json(['message' => 'PAN card details not found'], 404);
            }

            return response()->json(['pan_card_details' => $panCardDetails], 200);
        }
    }

    public function storePanCard(Request $request)
    {

        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'pan_number' => 'required|string',
            'pan_card_front_path' => 'required|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
            'pan_card_back_path' => 'nullable|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            if ($request->hasFile('pan_card_front_path')) {
                $file = $request->file('pan_card_front_path');
                $panFrontFile = time() . '_front.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/pan'), $panFrontFile);
                $request->merge(['pan_card_front_path' => 'uploads/e-commerce/delivery/pan/' . $panFrontFile]);
                $pan_card_front_path = 'uploads/e-commerce/delivery/pan/' . $panFrontFile;
            }

            if ($request->hasFile('pan_card_back_path')) {
                $file = $request->file('pan_card_back_path');
                $panBackFile = time() . '_back.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/pan'), $panBackFile);
                $request->merge(['pan_card_back_path' => 'uploads/e-commerce/delivery/pan/' . $panBackFile]);
                $pan_card_back_path = 'uploads/e-commerce/delivery/pan/' . $panBackFile;
            }

            $deliveryMan = Staff::where('id', $request->user_id)->first();
            if (! $deliveryMan) {
                return response()->json(['message' => 'Delivery man not found'], 404);
            }

            $alreadyExists = StaffPanCardDetail::where('staff_id', $request->user_id)->exists();

            if ($alreadyExists) {
                return response()->json([
                    'success' => false,
                    'message' => 'You can not add more than one Pan Detail.',
                ], 409);
            }

            $panCardDetails = new StaffPanCardDetail;
            $panCardDetails->staff_id = $request->user_id;
            $panCardDetails->pan_number = $request->pan_number;
            $panCardDetails->pan_card_front_path = 'uploads/e-commerce/delivery/pan/' . $panFrontFile;
            $panCardDetails->pan_card_back_path = 'uploads/e-commerce/delivery/pan/' . $panBackFile;
            $panCardDetails->save();

            return response()->json(['message' => 'PAN card details added successfully'], 200);
        }
    }

    public function updatePanCard(Request $request)
    {

        $roleValidated = Validator::make($request->all(), ([
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'pan_number' => 'required|string',
            'pan_card_front_path' => 'nullable|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
            'pan_card_back_path' => 'nullable|file|mimes:jpeg,png,jpg,gif,pdf|max:2048',
        ]));

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }
        if ($staffRole == 'delivery_man') {
            $panCardDetails = StaffPanCardDetail::where('staff_id', $request->user_id)->first();
            if (! $panCardDetails) {
                return response()->json(['message' => 'PAN card details not found'], 404);
            }

            $panCardDetails->pan_number = $request->pan_number;
            if ($request->hasFile('pan_card_front_path')) {
                $file = $request->file('pan_card_front_path');
                $panFrontFile = time() . '_front.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/pan'), $panFrontFile);
                $panCardDetails->pan_card_front_path = 'uploads/e-commerce/delivery/pan/' . $panFrontFile;
            }

            if ($request->hasFile('pan_card_back_path')) {
                $file = $request->file('pan_card_back_path');
                $panBackFile = time() . '_back.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/e-commerce/delivery/pan'), $panBackFile);
                $panCardDetails->pan_card_back_path = 'uploads/e-commerce/delivery/pan/' . $panBackFile;
            }

            $panCardDetails->save();

            return response()->json(['message' => 'PAN card details updated successfully'], 200);
        }
    }

    // ======================================= Return Order APIs for Delivery Man ========================================

    /**
     * Get all return orders assigned to delivery man
     */
    public function allReturnOrders(Request $request)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrders = ReturnOrder::with(['customer', 'order'])
                ->where('delivery_man_id', $request->user_id);

            if ($request->filled('status')) {
                $returnOrders->where('status', $request->status);
            }

            $returnOrders = $returnOrders->get();

            return response()->json(['return_orders' => $returnOrders], 200);
        }
    }

    /**
     * Get particular return order details
     */
    public function returnOrderDetails(Request $request, $id)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrder = ReturnOrder::with(['customer', 'order', 'deliveryMan'])
                ->where('id', $id)
                ->where('delivery_man_id', $request->user_id)
                ->first();

            if (! $returnOrder) {
                return response()->json(['message' => 'Return order not found'], 404);
            }

            return response()->json(['return_order' => $returnOrder], 200);
        }
    }

    /**
     * Accept a return order
     */
    public function acceptReturnOrder(Request $request, $id)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrder = ReturnOrder::where('id', $id)
                ->where('delivery_man_id', $request->user_id)
                ->first();

            if (! $returnOrder) {
                return response()->json(['message' => 'Return order not found'], 404);
            }

            if ($returnOrder->status != 'assigned') {
                return response()->json(['message' => 'Return order cannot be accepted. Current status: ' . $returnOrder->status], 400);
            }

            if ($returnOrder->delivery_man_id != $request->user_id) {
                return response()->json(['message' => 'This return order is assigned to another delivery man'], 400);
            }

            $returnOrder->update([
                'status' => 'accepted',
                'return_accepted_at' => now(),
            ]);

            return response()->json(['message' => 'Return order accepted successfully'], 200);
        }
    }

    /**
     * Generate OTP for return order
     */
    public function returnOrderOtp(Request $request, $id)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrder = ReturnOrder::where('id', $id)
                ->where('delivery_man_id', $request->user_id)
                ->first();

            if (! $returnOrder) {
                return response()->json(['message' => 'Return order not found'], 404);
            }

            // Only allow OTP generation when status is 'accepted'
            if ($returnOrder->status != 'accepted') {
                return response()->json(['message' => 'OTP can only be generated when return order is accepted. Current status: ' . $returnOrder->status], 400);
            }

            $otp = rand(1000, 9999);
            $returnOrder->otp = $otp;
            $returnOrder->otp_expiry = now()->addMinutes(5);
            $returnOrder->save();

            // Get customer phone number
            $customer = Customer::where('id', $returnOrder->customer_id)->first();

            if ($customer) {
                // Send OTP via SMS (commented out - uncomment when SMS is configured)
                // $templateId = env('FAST2SMS_TEMPLATE_ID');
                // $this->sendDltSms($customer->phone, $templateId, $otp);
            }

            return response()->json(['message' => 'OTP sent successfully', 'otp' => $otp], 200);
        }
    }

    /**
     * Verify OTP for return order
     */
    public function verifyReturnOrderOtp(Request $request, $id)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
            'otp' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrder = ReturnOrder::where('id', $id)
                ->where('delivery_man_id', $request->user_id)
                ->first();

            if (! $returnOrder) {
                return response()->json(['message' => 'Return order not found'], 404);
            }

            if ($returnOrder->otp != $request->otp) {
                return response()->json(['message' => 'Invalid OTP'], 400);
            }

            if (now()->gt($returnOrder->otp_expiry)) {
                return response()->json(['message' => 'OTP expired'], 400);
            }

            // Update status to picked
            $returnOrder->update([
                'otp' => null,
                'otp_expiry' => null,
                'otp_verified_at' => now(),
                'status' => 'picked',
                'return_picked_at' => now(),
            ]);

            return response()->json(['message' => 'OTP verified successfully. Return order marked as picked.'], 200);
        }
    }

    /**
     * Get only picked return order details
     */
    public function pickedReturnOrderDetails(Request $request, $id)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrder = ReturnOrder::with(['customer', 'order', 'deliveryMan'])
                ->where('id', $id)
                ->where('delivery_man_id', $request->user_id)
                ->where('status', 'picked')
                ->first();

            if (! $returnOrder) {
                return response()->json(['message' => 'Picked return order not found'], 404);
            }

            return response()->json(['return_order' => $returnOrder], 200);
        }
    }

    /**
     * Mark return order as received in warehouse
     */
    public function receiveReturnOrder(Request $request, $id)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man') {
            $returnOrder = ReturnOrder::where('id', $id)
                ->where('delivery_man_id', $request->user_id)
                ->first();

            if (! $returnOrder) {
                return response()->json(['message' => 'Return order not found'], 404);
            }

            // Only allow receiving when status is 'picked'
            if ($returnOrder->status != 'picked') {
                return response()->json(['message' => 'Return order must be in picked status to receive in warehouse. Current status: ' . $returnOrder->status], 400);
            }

            // Update return order status to received
            $returnOrder->update([
                'status' => 'received',
                'return_delivered_at' => now(),
            ]);

            // Update main order status to 'returned'
            $order = Order::where('order_number', $returnOrder->order_number)->first();
            if ($order) {
                $order->update([
                    'status' => 'returned',
                ]);
            }

            return response()->json(['message' => 'Return order received in warehouse successfully'], 200);
        }
    }

    public function trackYourWork(Request $request)
    {
        $roleValidated = Validator::make($request->all(), [
            'role_id' => 'required|in:1,2',
            'user_id' => 'required',
        ]);

        if ($roleValidated->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $roleValidated->errors()], 422);
        }

        $staffRole = $this->getRoleId($request->role_id);

        if (! $staffRole) {
            return response()->json(['success' => false, 'message' => 'Invalid role_id provided.'], 400);
        }

        if ($staffRole == 'delivery_man' || $staffRole == 'engineer') {
            $perPage = $request->filled('per_page') ? (int) $request->per_page : 10;

            // Orders
            $orderTotalAssigned = Order::where('assigned_person_id', $request->user_id)->count();
            $orderDelivered = Order::where('assigned_person_id', $request->user_id)->where('status', 'delivered')->count();
            $orderPending = Order::where('assigned_person_id', $request->user_id)->whereIn('status', ['pending', 'admin_approved', 'assigned_delivery_man', 'order_accepted'])->count();
            $orderInProgress = Order::where('assigned_person_id', $request->user_id)->where('status', 'product_taken')->count();
            $orderCancelled = Order::where('assigned_person_id', $request->user_id)->where('status', 'cancelled')->count();
            $orderReturned = Order::where('assigned_person_id', $request->user_id)->where('status', 'returned')->count();

            $orderList = Order::with(['orderItems.product.warehouse', 'customer', 'shippingAddress'])
                ->where('assigned_person_id', $request->user_id)
                ->orderBy('id', 'desc')
                ->paginate($perPage);

            // Return Orders
            $returnTotalAssigned = ReturnOrder::where('delivery_man_id', $request->user_id)->count();
            $returnCompleted = ReturnOrder::where('delivery_man_id', $request->user_id)->where('status', 'received')->count();
            $returnPending = ReturnOrder::where('delivery_man_id', $request->user_id)->whereIn('status', ['assigned', 'accepted', 'picked'])->count();
            $returnCancelled = ReturnOrder::where('delivery_man_id', $request->user_id)->where('status', 'cancelled')->count();

            $returnOrderList = ReturnOrder::with(['customer', 'order'])
                ->where('delivery_man_id', $request->user_id)
                ->orderBy('id', 'desc')
                ->paginate($perPage);

            // Service Request Product Pickups
            $pickupTotalAssigned = ServiceRequestProductPickup::where('assigned_person_id', $request->user_id)->count();
            $pickupCompleted = ServiceRequestProductPickup::where('assigned_person_id', $request->user_id)->where('status', 'received')->count();
            $pickupPending = ServiceRequestProductPickup::where('assigned_person_id', $request->user_id)->whereIn('status', ['pending', 'assigned', 'approved', 'picked'])->count();
            $pickupCancelled = ServiceRequestProductPickup::where('assigned_person_id', $request->user_id)->where('status', 'cancelled')->count();

            $pickupList = ServiceRequestProductPickup::with(['serviceRequest', 'serviceRequestProduct'])
                ->where('assigned_person_id', $request->user_id)
                ->orderBy('id', 'desc')
                ->paginate($perPage);

            // Service Request Product Request Parts
            $partTotalAssigned = ServiceRequestProductRequestPart::where('assigned_person_id', $request->user_id)->count();
            $partCompleted = ServiceRequestProductRequestPart::where('assigned_person_id', $request->user_id)->where('status', 'delivered')->count();
            $partPending = ServiceRequestProductRequestPart::where('assigned_person_id', $request->user_id)->whereIn('status', ['pending', 'admin_approved', 'assigned', 'warehouse_approved', 'picked', 'in_transit'])->count();
            $partCancelled = ServiceRequestProductRequestPart::where('assigned_person_id', $request->user_id)->where('status', 'cancelled')->count();

            $partList = ServiceRequestProductRequestPart::with(['serviceRequest', 'serviceRequestProduct', 'product'])
                ->where('assigned_person_id', $request->user_id)
                ->orderBy('id', 'desc')
                ->paginate($perPage);

            return response()->json([
                'orders' => [
                    'total_assigned' => $orderTotalAssigned,
                    'delivered' => $orderDelivered,
                    'pending' => $orderPending,
                    'in_progress' => $orderInProgress,
                    'cancelled' => $orderCancelled,
                    'returned' => $orderReturned,
                    'data' => $orderList,
                ],
                'return_orders' => [
                    'total_assigned' => $returnTotalAssigned,
                    'completed' => $returnCompleted,
                    'pending' => $returnPending,
                    'cancelled' => $returnCancelled,
                    'data' => $returnOrderList,
                ],
                'service_request_product_pickups' => [
                    'total_assigned' => $pickupTotalAssigned,
                    'completed' => $pickupCompleted,
                    'pending' => $pickupPending,
                    'cancelled' => $pickupCancelled,
                    'data' => $pickupList,
                ],
                'service_request_product_request_parts' => [
                    'total_assigned' => $partTotalAssigned,
                    'completed' => $partCompleted,
                    'pending' => $partPending,
                    'cancelled' => $partCancelled,
                    'data' => $partList,
                ],
            ], 200);
        }
    }
}
