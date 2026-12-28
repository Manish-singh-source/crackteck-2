<?php

namespace App\Http\Controllers;

use App\Actions\CreatePaymentOrderAction;
use App\Actions\VerifyCheckoutSignatureAction;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CustomerAddressDetail;
use App\Models\EcommerceProduct;
use App\Models\InventoryUpdateLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReturnOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class CheckoutController extends Controller
{
    /**
     * Display the checkout page.
     */
    public function index(Request $request)
    {
        // Check if user is authenticated
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to proceed with checkout.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to Buy this product.');
        }

        $user = Auth::guard('customer_web')->user();

        // Determine checkout source and get items
        $checkoutData = $this->getCheckoutData($request);
        // dd($checkoutData);

        if (! $checkoutData['items'] || $checkoutData['items']->isEmpty()) {
            return redirect()->route('shop-cart')->with('error', 'No items found for checkout.');
        }

        // Store navigation source in session for coupon validation
        $source = $request->get('source', 'direct');
        Session::put('checkout_navigation_source', $source);
        // Get user's saved addresses
        $userAddresses = CustomerAddressDetail::with('customer')
            ->where('customer_id', $user->id)
            ->get();
        // dd($userAddresses);

        // Calculate totals
        $totals = $this->calculateTotals($checkoutData['items']);

        return view('frontend.checkout', compact(
            'checkoutData',
            'userAddresses',
            'totals',
            'user'
        ));
    }

    /**
     * Get checkout data based on source (cart or buy now).
     */
    private function getCheckoutData(Request $request)
    {
        $source = $request->get('source', 'cart');
        $userId = Auth::guard('customer_web')->id();

        if ($source === 'buy_now') {
            // Single product checkout
            $productId = $request->get('product_id');
            $quantity = $request->get('quantity', 1);

            if (! $productId) {
                return ['source' => 'buy_now', 'items' => collect()];
            }

            $product = EcommerceProduct::with('warehouseProduct')
                ->where('id', $productId)
                ->where('status', 'active')
                ->first();

            if (! $product) {
                return ['source' => 'buy_now', 'items' => collect()];
            }

            // Create a cart-like structure for consistency
            $item = (object) [
                'id' => 'buy_now_'.$productId,
                'ecommerce_product_id' => $product->id,
                'quantity' => $quantity,
                'ecommerceProduct' => $product,
            ];

            return [
                'source' => 'buy_now',
                'items' => collect([$item]),
                'product_id' => $productId,
                'quantity' => $quantity,
            ];
        } else {
            // Cart checkout
            $cartItems = Cart::with([
                'ecommerceProduct.warehouseProduct.brand',
                'ecommerceProduct.warehouseProduct.parentCategorie',
                'ecommerceProduct.warehouseProduct.subCategorie',
            ])
                ->where('customer_id', $userId)
                ->orderBy('created_at', 'desc')
                ->get();

            return [
                'source' => 'cart',
                'items' => $cartItems,
            ];
        }
    }

    /**
     * Calculate checkout totals.
     */
    private function calculateTotals($items)
    {
        $subtotal = 0;
        $shippingCharges = 0;
        $freeShippingItems = 0;
        $discountAmount = 0;
        $appliedCoupon = null;

        foreach ($items as $item) {
            $product = $item->ecommerceProduct;
            $warehouseProduct = $product->warehouseProduct;

            // Use final_price for consistency with the view
            $itemPrice = $warehouseProduct->final_price ?? $warehouseProduct->selling_price ?? 0;
            $itemTotal = $itemPrice * $item->quantity;
            $subtotal += $itemTotal;

            // Calculate shipping for this item
            $itemShipping = $product->shipping_charges ?? 0;
            if ($itemShipping == 0) {
                $freeShippingItems++;
            } else {
                $shippingCharges += $itemShipping;
            }
        }

        // Check for applied coupon in session
        $appliedCouponData = Session::get('applied_coupon');
        if ($appliedCouponData) {
            $discountAmount = $appliedCouponData['discount_amount'] ?? 0;
            $appliedCoupon = $appliedCouponData;
        }

        $finalTotal = max(0, $subtotal + $shippingCharges - $discountAmount);

        return [
            'subtotal' => $subtotal,
            'shipping_charges' => $shippingCharges,
            'discount_amount' => $discountAmount,
            'total' => $finalTotal,
            'free_shipping_items' => $freeShippingItems,
            'has_free_shipping' => $shippingCharges == 0,
            'applied_coupon' => $appliedCoupon,
        ];
    }

    /**
     * Get user addresses via AJAX.
     */
    public function getUserAddresses(): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        $addresses = CustomerAddressDetail::getUserAddresses(Auth::guard('customer_web')->id());

        return response()->json([
            'success' => true,
            'addresses' => $addresses->map(function ($address) {
                return [
                    'id' => $address->id,
                    'label' => $address->label ?? 'Address '.$address->id,
                    'full_name' => $address->full_name,
                    'formatted_address' => $address->formatted_address,
                    'first_name' => $address->first_name,
                    'last_name' => $address->last_name,
                    'country' => $address->country,
                    'state' => $address->state,
                    'city' => $address->city,
                    'zipcode' => $address->zipcode,
                    'address_line_1' => $address->address_line_1,
                    'address_line_2' => $address->address_line_2,
                    'is_default' => $address->is_default,
                ];
            }),
        ]);
    }

    /**
     * Process order placement.
     */
    public function store(Request $request)
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        // Validate request
        $validated = $request->validate([

            'source' => 'required|in:cart,buy_now',
            'email' => 'required|email',

            // Shipping address
            'shipping_first_name' => 'required|string|max:255',
            'shipping_last_name' => 'required|string|max:255',
            'shipping_country' => 'required|string|max:255',
            'shipping_state' => 'required|string|max:255',
            'shipping_city' => 'required|string|max:255',
            'shipping_zipcode' => 'required|string|max:20',
            'shipping_address_line_1' => 'required|string',
            'shipping_address_line_2' => 'nullable|string',
            'shipping_phone' => 'required|string|max:20',

            'previous_address' => 'nullable|integer',

            // Billing address
            'billing_same_as_shipping' => 'boolean',
            'billing_first_name' => 'nullable|string|max:255',
            'billing_last_name' => 'nullable|string|max:255',
            'billing_country' => 'nullable|string|max:255',
            'billing_state' => 'nullable|string|max:255',
            'billing_city' => 'nullable|string|max:255',
            'billing_zipcode' => 'nullable|string|max:20',
            'billing_address_line_1' => 'nullable|string',
            'billing_address_line_2' => 'nullable|string',
            'billing_phone' => 'nullable|string|max:20',

            // Payment
            'payment_method' => 'required|in:mastercard,cod',
            'card_name' => 'nullable|string|max:255',
            'card_number' => 'nullable|string|max:19',
            'card_expiry' => 'nullable|string|max:7',
            'card_cvv' => 'nullable|string|max:4',

            // Buy now specific
            'product_id' => 'nullable|exists:ecommerce_products,id',
            'quantity' => 'nullable|integer|min:1',
        ]);

        try {
            DB::beginTransaction();

            // Get checkout items
            $checkoutData = $this->getCheckoutData($request);

            if (! $checkoutData['items'] || $checkoutData['items']->isEmpty()) {
                throw new \Exception('No items found for checkout.');
            }

            // Calculate totals
            $totals = $this->calculateTotals($checkoutData['items']);

            // Create order
            $order = $this->createOrder($validated, $totals, $checkoutData['source'], $checkoutData);

            // Create payment record
            $isCashOnDelivery = $validated['payment_method'] === 'cod';
            OrderPayment::create([
                'order_id' => $order->id,
                'payment_id' => 'PMT-'.strtoupper(uniqid()),
                'transaction_id' => $isCashOnDelivery ? 'TXN-'.strtoupper(uniqid()) : null,
                'payment_method' => $isCashOnDelivery ? 'cod' : 'online',
                'payment_gateway' => $isCashOnDelivery ? 'cod' : 'razorpay',
                'amount' => $totals['total'],
                'currency' => 'INR',
                'status' => $isCashOnDelivery ? 'pending' : 'processing',
                'processed_at' => $isCashOnDelivery ? now() : null,
            ]);

            // Generate invoice
            $this->generateInvoice($order);

            // Create order items
            $this->createOrderItems($order, $checkoutData);

            // Update product quantities in warehouse and e-commerce
            $this->updateProductQuantities($order);

            // Record coupon usage if coupon was applied
            if ($totals['applied_coupon']) {
                $couponController = new CouponApplicationController;
                $couponController->recordCouponUsage(
                    $totals['applied_coupon']['id'],
                    Auth::guard('customer_web')->id(),
                    $order->id,
                    $totals['discount_amount']
                );

                // Clear applied coupon from session
                Session::forget('applied_coupon');
            }

            // Clear cart if checkout from cart
            if ($checkoutData['source'] === 'cart') {
                Cart::where('customer_id', Auth::guard('customer_web')->id())->delete();
            }

            // Clear checkout navigation source from session
            Session::forget('checkout_navigation_source');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $isCashOnDelivery ? 'Order placed successfully!' : 'Order created successfully. Complete the Razorpay payment to confirm it.',
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'payment_method' => $validated['payment_method'],
                'redirect' => route('order-details', ['orderNumber' => $order->order_number]),
            ]);
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Checkout error: '.$e->getMessage(), [
                'customer_id' => Auth::guard('customer_web')->id(),
                'request_data' => $request->all(),
            ]);

            // dd($e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error' => 'An error occurred while processing your order. Please try again.',
            ], 500);
        }
    }
    public function createRazorpayOrder(Request $request, Order $order, CreatePaymentOrderAction $action): JsonResponse
    {
        if ((int) $order->customer_id !== (int) Auth::guard('customer_web')->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found for the authenticated customer.',
            ], 404);
        }

        try {
            $result = $action->execute($order);

            return response()->json([
                'success' => true,
                'message' => 'Razorpay order created successfully.',
                'data' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'amount_paise' => $order->payable_amount_paise,
                    'currency' => $result['payment']->currency,
                    'razorpay' => [
                        'key_id' => config('services.razorpay.key_id'),
                        'order_id' => $result['gateway_order']['id'],
                        'amount' => $result['gateway_order']['amount'],
                        'currency' => $result['gateway_order']['currency'],
                    ],
                ],
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to create Razorpay order.',
                'error' => $exception->getMessage(),
            ], 500);
        }
    }

    public function verifyRazorpayPayment(Request $request, VerifyCheckoutSignatureAction $action): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => 'required|integer|exists:orders,id',
            'razorpay_order_id' => 'required|string|exists:payments,gateway_order_id',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);

        $order = Order::findOrFail($validated['order_id']);

        if ((int) $order->customer_id !== (int) Auth::guard('customer_web')->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found for the authenticated customer.',
            ], 404);
        }

        $payment = Payment::where('order_id', $order->id)
            ->where('gateway_order_id', $validated['razorpay_order_id'])
            ->firstOrFail();

        try {
            $verifiedPayment = $action->execute(
                $order,
                $payment,
                $validated['razorpay_payment_id'],
                $validated['razorpay_signature'],
            );

            return response()->json([
                'success' => true,
                'message' => 'Payment verified successfully.',
                'data' => [
                    'payment' => $verifiedPayment,
                    'order' => $order->fresh(),
                    'redirect' => route('order-details', ['orderNumber' => $order->order_number]),
                ],
            ]);
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to verify the Razorpay payment.',
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    /**
     * Create order record.
     */
    private function createOrder($validated, $totals, $source, $checkoutData)
    {
        // Get first item for tax calculation
        $firstItem = $checkoutData['items']->first();
        $warehouseProduct = $firstItem->ecommerceProduct->warehouseProduct ?? null;
        $taxAmount = 0;

        if ($warehouseProduct) {
            $itemPrice = $warehouseProduct->final_price ?? $warehouseProduct->selling_price ?? 0;
            $taxAmount = $itemPrice * ($warehouseProduct->tax ?? 0) / 100;
        }

        // Calculate total items
        $totalItems = $checkoutData['items']->sum('quantity');

        // Check if any product in the order is returnable
        $isReturnable = false;
        $returnDays = 0;

        foreach ($checkoutData['items'] as $item) {
            $ecommerceProduct = $item->ecommerceProduct;
            if ($ecommerceProduct && $ecommerceProduct->is_returnable) {
                $isReturnable = true;
                $returnDays = 7; // 7 days return policy
                break; // If any product is returnable, mark the order as returnable
            }
        }

        // Check if previous_address is available, if not then save the new shipping address
        $shippingAddressId = $validated['previous_address'] ?? null;

        if (empty($shippingAddressId)) {
            // Create new address in customer_address_details table
            $customerAddress = CustomerAddressDetail::create([
                'customer_id' => Auth::guard('customer_web')->id(),
                'branch_name' => $validated['shipping_first_name'].' '.$validated['shipping_last_name'],
                'address1' => $validated['shipping_address_line_1'],
                'address2' => $validated['shipping_address_line_2'] ?? null,
                'city' => $validated['shipping_city'],
                'state' => $validated['shipping_state'],
                'country' => $validated['shipping_country'],
                'pincode' => $validated['shipping_zipcode'],
            ]);

            $shippingAddressId = $customerAddress->id;
        }

        $orderData = [
            'customer_id' => Auth::guard('customer_web')->id(),
            'order_source' => $source,
            'email' => $validated['email'],

            // Totals
            'total_items' => $totalItems,
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $taxAmount * $totalItems,
            'discount_amount' => $totals['discount_amount'],
            'coupon_code' => $totals['applied_coupon']['code'] ?? null,
            'coupon_id' => $totals['applied_coupon']['id'] ?? null,
            'shipping_charges' => $totals['shipping_charges'],
            'packaging_charges' => 0,
            'total_amount' => $totals['total'],

            // Shipping address
            'shipping_address_id' => $shippingAddressId,

            // Billing address
            'billing_same_as_shipping' => $validated['billing_same_as_shipping'],

            // Payment
            'payment_method' => $validated['payment_method'],

            // Status
            'status' => 'pending',
            'payment_status' => 'pending',

            // Additional fields
            'expected_delivery_date' => null,
            'customer_notes' => null,
            'admin_notes' => null,
            'source_platform' => 'website',
            'tracking_number' => null,
            'tracking_url' => null,
            'is_returnable' => $isReturnable,
            'return_days' => $returnDays,
            'return_status' => null,
            'refund_amount' => 0,
            'refund_status' => null,
            'is_priority' => false,
            'requires_signature' => false,
            'is_gift' => false,
            'assigned_person_type' => 'delivery_man',
            'assigned_person_id' => null,
            'billing_address_id' => null,
        ];

        // Add billing address if different from shipping
        if (! ($validated['billing_same_as_shipping'] ?? true)) {
            $orderData = array_merge($orderData, [
                'billing_first_name' => $validated['billing_first_name'],
                'billing_last_name' => $validated['billing_last_name'],
                'billing_country' => $validated['billing_country'],
                'billing_state' => $validated['billing_state'],
                'billing_city' => $validated['billing_city'],
                'billing_zipcode' => $validated['billing_zipcode'],
                'billing_address_line_1' => $validated['billing_address_line_1'],
                'billing_address_line_2' => $validated['billing_address_line_2'],
                'billing_phone' => $validated['billing_phone'],
            ]);
        } else {
            $orderData = array_merge($orderData, [
                'billing_first_name' => $validated['shipping_first_name'],
                'billing_last_name' => $validated['shipping_last_name'],
                'billing_country' => $validated['shipping_country'],
                'billing_state' => $validated['shipping_state'],
                'billing_city' => $validated['shipping_city'],
                'billing_zipcode' => $validated['shipping_zipcode'],
                'billing_address_line_1' => $validated['shipping_address_line_1'],
                'billing_address_line_2' => $validated['shipping_address_line_2'],
                'billing_phone' => $validated['shipping_phone'],
            ]);
        }

        // Add payment details for credit card
        if ($validated['payment_method'] === 'mastercard') {
            $orderData = array_merge($orderData, [
                'card_name' => $validated['card_name'] ?? null,
                'card_last_four' => ! empty($validated['card_number']) ? substr($validated['card_number'], -4) : null,
                'card_expiry' => $validated['card_expiry'] ?? null,
            ]);
        }

        return Order::create($orderData);
    }

    /**
     * Create order items.
     */
    private function createOrderItems($order, $checkoutData)
    {
        foreach ($checkoutData['items'] as $item) {
            if ($checkoutData['source'] === 'buy_now') {
                OrderItem::createFromProduct(
                    $item->ecommerceProduct,
                    $item->quantity,
                    $order->id
                );
            } else {
                OrderItem::createFromCartItem($item, $order->id);
            }
        }
    }

    /**
     * Update product quantities in warehouse and e-commerce after order placement.
     */
    private function updateProductQuantities($order)
    {
        foreach ($order->orderItems as $orderItem) {
            // order_items.product_id is the warehouse product
            $warehouseProduct = $orderItem->product;

            if (! $warehouseProduct) {
                Log::warning('Product not found for order item', [
                    'order_item_id' => $orderItem->id,
                    'product_id' => $orderItem->product_id,
                ]);

                continue;
            }

            $orderedQuantity = $orderItem->quantity;
            // Units reserved for an invoice, transfer or engineer cannot be sold here.
            $warehouseProduct = \App\Models\Product::whereKey($warehouseProduct->id)->lockForUpdate()->firstOrFail();
            $free = \App\Services\Warehouse\StockFigures::free($warehouseProduct);
            if ($free < $orderedQuantity) {
                throw new \Exception($free > 0 ? "Only {$free} of {$warehouseProduct->product_name} left in stock." : "{$warehouseProduct->product_name} is out of stock.");
            }
            $oldQuantity = $warehouseProduct->stock_quantity;
            $newQuantity = max(0, $oldQuantity - $orderedQuantity);

            // Update warehouse product quantity
            $warehouseProduct->update([
                'stock_quantity' => $newQuantity,
                'stock_status' => \App\Models\Product::stockStatusFor($newQuantity),
            ]);

            // Log the inventory update
            InventoryUpdateLog::create([
                'product_id' => $warehouseProduct->id,
                'ecommerce_order_id' => $order->id,
                'old_quantity' => $oldQuantity,
                'ordered_quantity' => $orderedQuantity,
                'new_quantity' => $newQuantity,
                'order_number' => $order->order_number,
                'update_type' => 'order_placed',
                'notes' => "Order placed by user ID: {$order->customer_id}",
            ]);

            Log::info('Product quantity updated', [
                'product_id' => $warehouseProduct->id,
                'product_name' => $warehouseProduct->product_name,
                'old_quantity' => $oldQuantity,
                'ordered_quantity' => $orderedQuantity,
                'new_quantity' => $newQuantity,
                'order_number' => $order->order_number,
            ]);
        }
    }

    /**
     * Save user address for future use.
     */
    public function saveAddress(Request $request): JsonResponse
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
            ], 401);
        }

        $validated = $request->validate([
            'address_type' => 'required|in:shipping,billing,both',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'state' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'zipcode' => 'required|string|max:20',
            'address_line_1' => 'required|string',
            'address_line_2' => 'nullable|string',
            'phone' => 'required|string|max:20',
            'label' => 'nullable|string|max:255',
            'is_default' => 'boolean',
        ]);

        try {
            $validated['customer_id'] = Auth::guard('customer_web')->id();
            $address = CustomerAddressDetail::create($validated);

            if ($validated['is_default'] ?? false) {
                $address->setAsDefault();
            }

            return response()->json([
                'success' => true,
                'message' => 'Address saved successfully!',
                'address' => [
                    'id' => $address->id,
                    'label' => $address->label ?? 'Address '.$address->id,
                    'formatted_address' => $address->formatted_address,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Address save error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to save address. Please try again.',
            ], 500);
        }
    }

    /**
     * Display order details page.
     */
    public function orderDetails($orderNumber)
    {
        if (! Auth::guard('customer_web')->check()) {
            return redirect()->route('login')->with('error', 'Please login to view order details.');
        }

        // Find order by order number and ensure it belongs to the authenticated user
        $order = Order::with([
            'orderItems.ecommerceProduct.warehouseProduct',
            'customer.addressDetails',
            'customer.primaryAddress',
            'shippingAddress',
        ])
            ->where('order_number', $orderNumber)
            ->where('customer_id', Auth::guard('customer_web')->id())
            ->first();

        if (! $order) {
            return redirect()->route('my-account-orders')->with('error', 'Order not found.');
        }

        // Calculate totals
        $totals = $this->calculateOrderTotals($order);

        return view('frontend.order-details', compact('order', 'totals'));
    }

    /**
     * Calculate order totals including tax information.
     */
    private function calculateOrderTotals($order)
    {
        $subtotal = $order->orderItems->sum('line_total');
        $totalTax = $order->orderItems->sum('igst_amount');
        $totalAmount = $order->orderItems->sum('line_total');
        $shippingCharges = $order->shipping_charges ?? 0;
        $discountAmount = $order->discount_amount ?? 0;
        
        // Calculate grand total with discount
        $grandTotal = $totalAmount + $shippingCharges - $discountAmount;

        // Calculate rounding off
        $roundedTotal = round($grandTotal);
        $roundingOff = $roundedTotal - $grandTotal;

        return [
            'subtotal' => $subtotal,
            'total_tax' => $totalTax,
            'total_amount' => $totalAmount,
            'shipping_charges' => $shippingCharges,
            'discount_amount' => $discountAmount,
            'grand_total' => $grandTotal,
            'rounded_total' => $roundedTotal,
            'rounding_off' => $roundingOff,
            'total_in_words' => $this->convertNumberToWords($roundedTotal),
        ];
    }

    /**
     * Convert number to words (Indian format).
     */
    private function convertNumberToWords($number)
    {
        $number = (int) $number;

        if ($number == 0) {
            return 'Zero Rupees Only';
        }

        $words = [
            0 => '',
            1 => 'One',
            2 => 'Two',
            3 => 'Three',
            4 => 'Four',
            5 => 'Five',
            6 => 'Six',
            7 => 'Seven',
            8 => 'Eight',
            9 => 'Nine',
            10 => 'Ten',
            11 => 'Eleven',
            12 => 'Twelve',
            13 => 'Thirteen',
            14 => 'Fourteen',
            15 => 'Fifteen',
            16 => 'Sixteen',
            17 => 'Seventeen',
            18 => 'Eighteen',
            19 => 'Nineteen',
            20 => 'Twenty',
            30 => 'Thirty',
            40 => 'Forty',
            50 => 'Fifty',
            60 => 'Sixty',
            70 => 'Seventy',
            80 => 'Eighty',
            90 => 'Ninety',
        ];

        $result = '';

        if ($number >= 10000000) { // Crores
            $crores = (int) ($number / 10000000);
            $result .= $this->convertNumberToWords($crores).' Crore ';
            $number %= 10000000;
        }

        if ($number >= 100000) { // Lakhs
            $lakhs = (int) ($number / 100000);
            $result .= $this->convertNumberToWords($lakhs).' Lakh ';
            $number %= 100000;
        }

        if ($number >= 1000) { // Thousands
            $thousands = (int) ($number / 1000);
            $result .= $this->convertNumberToWords($thousands).' Thousand ';
            $number %= 1000;
        }

        if ($number >= 100) { // Hundreds
            $hundreds = (int) ($number / 100);
            $result .= $words[$hundreds].' Hundred ';
            $number %= 100;
        }

        if ($number >= 20) {
            $tens = (int) ($number / 10) * 10;
            $result .= $words[$tens].' ';
            $number %= 10;
        }

        if ($number > 0) {
            $result .= $words[$number].' ';
        }

        return trim($result).' Rupees Only';
    }

    /**
     * Generate invoice for the order.
     */
    private function generateInvoice($order)
    {
        try {
            // Fetch order with all related data
            $order = Order::with(['customer', 'orderItems.ecommerceProduct.warehouseProduct'])
                ->findOrFail($order->id);

            // Calculate totals
            $subtotal = $order->orderItems->sum(function ($item) {
                $warehouseProduct = $item->ecommerceProduct->warehouseProduct ?? null;
                $price = $warehouseProduct->final_price ?? $warehouseProduct->selling_price ?? 0;

                return $price * $item->quantity;
            });

            $totals = [
                'subtotal' => $subtotal,
                'tax_amount' => $order->tax_amount ?? 0,
                'shipping_charges' => $order->shipping_charges ?? 0,
                'discount_amount' => $order->discount_amount ?? 0,
                'grand_total' => $order->total_amount,
                'rounded_total' => round($order->total_amount),
            ];

            // Prepare data for the invoice template
            $invoiceData = [
                'order' => $order,
                'totals' => $totals,
                'invoice_number' => 'INV-'.($order->order_number ?? $order->id),
                'invoice_date' => $order->created_at->format('d/m/Y'),
                'amount_in_words' => $this->convertNumberToWords($totals['grand_total']),
                'company' => [
                    'name' => 'SRB Computers',
                    'address' => 'Tech Park, Mumbai - 400001',
                    'gstin' => '27AABCC1234M1Z2',
                    'phone' => '+91 98765 43210',
                    'email' => 'info@srbcomputers.com',
                ],
            ];

            // Generate PDF using the existing invoice view
            $pdf = Pdf::loadView('e-commerce.orders.invoice', $invoiceData);

            // Set paper size and orientation
            $pdf->setPaper('A4', 'portrait');

            // Set options for better rendering
            $pdf->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'defaultFont' => 'Arial',
            ]);

            // Generate filename
            $filename = 'invoice-'.($order->order_number ?? $order->id).'.pdf';

            // Return PDF download response
            return $pdf->download($filename);
        } catch (\Exception $e) {
            Log::error('Error generating invoice: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Display user's order history page.
     */
    public function myAccountOrders()
    {
        if (! Auth::guard('customer_web')->check()) {
            // return redirect()->route('login')->with('error', 'Please login to view your orders.');
            return redirect()->back()->with('open_login_modal', true)->with('error', 'Please login to See your Order details.');
        }

        // Get user's orders with pagination
        $orders = Order::with(['orderItems'])
            ->where('customer_id', Auth::guard('customer_web')->id())
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('frontend.my-account-orders', compact('orders'));
    }

    /**
     * Cancel an order.
     */
    public function cancelOrder(Request $request)
    {
        try {
            if (! Auth::guard('customer_web')->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please login to cancel order.',
                ], 401);
            }

            $request->validate([
                'order_number' => 'required|string|exists:orders,order_number',
                'customer_notes' => 'nullable|string|max:1000',
            ]);

            $order = Order::where('order_number', $request->order_number)
                ->where('customer_id', Auth::guard('customer_web')->id())
                ->first();

            if (! $order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found.',
                ], 404);
            }

            // Debug: log the current status
            Log::info('Order status: '.$order->status.' - Customer ID: '.Auth::guard('customer_web')->id());

            // Check if order can be cancelled
            $cancellableStatuses = [
                Order::STATUS_PENDING,
                Order::STATUS_ADMIN_APPROVED,
                Order::STATUS_ASSIGNED_DELIVERY_MAN,
                Order::STATUS_ORDER_ACCEPTED,
                Order::STATUS_PRODUCT_TAKEN,
            ];

            if (! in_array($order->status, $cancellableStatuses)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This order cannot be cancelled. Current status: '.$order->status,
                ], 400);
            }

            // Update order status to cancelled
            $order->status = Order::STATUS_CANCELLED;
            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->customer_notes = $request->customer_notes ?? null;
            $order->save();

            return response()->json([
                'success' => true,
                'message' => 'Order cancelled successfully.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error cancelling order: '.$e->getMessage().' - '.$e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Initiate return for an order.
     */
    public function returnOrder(Request $request)
    {
        if (! Auth::guard('customer_web')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to return order.',
            ], 401);
        }

        $request->validate([
            'order_number' => 'required|string|exists:orders,order_number',
            'customer_notes' => 'nullable|string|max:1000',
        ]);

        $order = Order::where('order_number', $request->order_number)
            ->where('customer_id', Auth::guard('customer_web')->id())
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        // Check if order status is delivered
        if ($order->status !== Order::STATUS_DELIVERED) {
            return response()->json([
                'success' => false,
                'message' => 'Only delivered orders can be returned.',
            ], 400);
        }

        // Check if order is returnable
        if (! $order->is_returnable) {
            return response()->json([
                'success' => false,
                'message' => 'This order is not returnable.',
            ], 400);
        }

        // Check if return days have passed
        if ($order->delivered_at) {
            $returnDeadline = $order->delivered_at->addDays($order->return_days ?? 30);
            if (now()->greaterThan($returnDeadline)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Return period has expired. You can no longer return this order.',
                ], 400);
            }
        }

        // Check if a return order already exists
        $existingReturn = ReturnOrder::where('order_number', $order->order_number)
            ->where('customer_id', Auth::guard('customer_web')->id())
            ->first();

        if ($existingReturn) {
            return response()->json([
                'success' => false,
                'message' => 'A return request already exists for this order.',
            ], 400);
        }

        try {
            DB::beginTransaction();

            // Create return order
            $returnOrder = ReturnOrder::create([
                'return_order_number' => ReturnOrder::generateReturnOrderNumber(),
                'order_number' => $order->order_number,
                'customer_id' => $order->customer_id,
                'refund_amount' => $order->total_amount,
                'refund_status' => 'pending',
                'status' => ReturnOrder::STATUS_PENDING,
            ]);

            // Update order return status
            $order->return_status = 'pending';
            $order->customer_notes = $request->customer_notes ?? null;
            $order->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Return request initiated successfully.',
                'data' => [
                    'return_order_number' => $returnOrder->return_order_number,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error initiating return: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to initiate return. Please try again.',
            ], 500);
        }
    }
}



