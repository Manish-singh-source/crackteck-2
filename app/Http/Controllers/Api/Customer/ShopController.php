<?php

namespace App\Http\Controllers\Api\Customer;

use App\Actions\GenerateOrderInvoiceAction;
use App\Models\Cart;
use App\Models\CustomerAddressDetail;
use App\Models\EcommerceProduct;
use App\Models\Installation;
use App\Models\Order;
use App\Models\Reward;
use App\Models\Wishlist;
use App\Services\CustomerCartService;
use App\Services\CustomerOrderAssignment;
use App\Services\OrderDeliveryService;
use App\Services\StaffAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cart, wishlist, checkout, order tracking and order invoice. */
class ShopController extends CustomerController
{
    public function __construct(private CustomerCartService $carts) {}

    public function cart(Request $request)
    {
        return $this->cartResponse($request);
    }

    public function addToCart(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'ecommerce_product_id' => 'required|integer|exists:ecommerce_products,id',
            'quantity' => 'nullable|integer|min:1|max:1000',
        ]);

        $line = Cart::firstOrNew(['customer_id' => $customer->id, 'ecommerce_product_id' => $data['ecommerce_product_id']]);
        $quantity = (int) ($line->quantity ?? 0) + (int) ($data['quantity'] ?? 1);
        $this->assertOrderable($customer, (int) $data['ecommerce_product_id'], $quantity);
        $line->quantity = $quantity;
        $line->save();

        return $this->cartResponse($request, 'Added to cart.');
    }

    public function updateCart(Request $request, $id)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, ['quantity' => 'required|integer|min:1|max:1000']);
        $line = Cart::where('customer_id', $customer->id)->findOrFail($id);
        $this->assertOrderable($customer, $line->ecommerce_product_id, (int) $data['quantity']);
        $line->update(['quantity' => $data['quantity']]);

        return $this->cartResponse($request, 'Cart updated.');
    }

    public function removeFromCart(Request $request, $id)
    {
        $customer = $this->customer($request);
        Cart::where('customer_id', $customer->id)->findOrFail($id)->delete();

        return $this->cartResponse($request, 'Removed from cart.');
    }

    /** Price of the cart (or of `items`), with the chosen installation options. */
    public function summary(Request $request)
    {
        $customer = $this->customer($request);
        ['lines' => $lines, 'summary' => $summary] = $this->carts->price($customer, $this->items($request, $customer->id), $request->input('coupon_code'));

        return $this->ok(['items' => $lines, 'summary' => $summary]);
    }

    public function checkout(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, [
            'shipping_address_id' => 'required|integer',
            'payment_method' => 'required|in:online,cod,credit',
            'customer_notes' => 'nullable|string|max:1000',
            'coupon_code' => 'nullable|string|max:50',
        ]);
        if (! CustomerAddressDetail::where('customer_id', $customer->id)->whereKey($data['shipping_address_id'])->exists()) {
            $this->abortWith('Select one of your saved addresses.');
        }

        $order = $this->carts->placeOrder($customer, $this->items($request, $customer->id), (int) $data['shipping_address_id'], $data['payment_method'], $data['customer_notes'] ?? null, $data['coupon_code'] ?? null);

        if ($data['payment_method'] !== 'online') {
            StaffAlert::send('New order (Customer App)', "Order {$order->order_number} of Rs. ".number_format((float) $order->total_amount, 2)." placed on {$data['payment_method']}.", 'order', 'order.view', ['id' => $order->id]);
            app(CustomerOrderAssignment::class)->confirm($order);
        }

        return $this->ok([
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'total' => (float) $order->total_amount,
            'payment_method' => $data['payment_method'],
        ], 'Order placed successfully.', 201);
    }

    /** Coupons won as rewards that this customer can still use. */
    public function coupons(Request $request)
    {
        $customer = $this->customer($request);
        $coupons = Reward::with('coupon')->where('customer_id', $customer->id)->where('status', Reward::STATUS_ACTIVE)->latest('id')->get()
            ->pluck('coupon')->filter(fn ($c) => $c && $c->isCurrentlyValid() && ! $c->hasReachedTotalLimit() && ! $c->hasUserReachedLimit($customer->id))
            ->unique('id')
            ->map(fn ($c) => ['code' => $c->code, 'title' => $c->title, 'discount' => $c->formatted_discount, 'min_purchase_amount' => (float) $c->min_purchase_amount, 'valid_till' => $c->end_date?->toDateString()])
            ->values();

        return $this->ok($coupons);
    }

    public function wishlist(Request $request)
    {
        $customer = $this->customer($request);
        $items = Wishlist::with('ecommerceProduct.warehouseProduct')->where('customer_id', $customer->id)->latest('id')->get()
            ->filter(fn ($w) => $w->ecommerceProduct?->warehouseProduct)
            ->map(fn ($w) => [
                'id' => $w->id,
                'ecommerce_product_id' => $w->ecommerce_product_id,
                'name' => $w->ecommerceProduct->warehouseProduct->product_name,
                'image' => $w->ecommerceProduct->warehouseProduct->main_product_image,
                'price' => (float) $w->ecommerceProduct->warehouseProduct->final_price,
                'stock' => (int) $w->ecommerceProduct->warehouseProduct->stock_quantity,
            ])->values();

        return $this->ok($items);
    }

    public function toggleWishlist(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, ['ecommerce_product_id' => 'required|integer|exists:ecommerce_products,id']);
        $attributes = ['customer_id' => $customer->id, 'ecommerce_product_id' => $data['ecommerce_product_id']];
        $existing = Wishlist::where($attributes)->first();
        $existing ? $existing->delete() : Wishlist::create($attributes);

        return $this->ok(['in_wishlist' => ! $existing], $existing ? 'Removed from wishlist.' : 'Added to wishlist.');
    }

    public function tracking(Request $request, $id)
    {
        $order = $this->order($request, $id);
        $order->load(['orderItems', 'assignedPerson', 'orderPayments', 'returnOrders', 'shippingAddress']);
        $stages = OrderDeliveryService::STAGES;

        $timeline = DB::table('order_status_logs')->where('order_id', $order->id)->orderBy('id')->get()
            ->map(fn ($l) => [
                'status' => $l->to_status,
                'label' => $stages[$l->to_status] ?? ucwords(str_replace('_', ' ', $l->to_status)),
                'at' => $l->created_at,
            ])->values();

        $onTheWay = in_array($order->status, ['order_accepted', 'product_taken'], true);
        $assigned = $onTheWay || $order->status === 'assigned_delivery_man';
        $method = $order->orderPayments->sortByDesc('id')->first()?->payment_method;
        $person = $order->assignedPerson;

        return $this->ok([
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => $stages[$order->status] ?? ucwords(str_replace('_', ' ', $order->status)),
            'placed_at' => $order->created_at,
            'expected_delivery_date' => $order->expected_delivery_date?->toDateString(),
            'delivered_at' => $order->delivered_at,
            'items' => $order->orderItems->map(fn ($i) => ['name' => $i->product_name, 'quantity' => $i->quantity, 'unit_price' => (float) $i->unit_price, 'line_total' => (float) $i->line_total, 'installation' => $i->installation === 'yes'])->values(),
            'subtotal' => (float) $order->subtotal,
            'gst_included' => (float) $order->tax_amount,
            'delivery_charges' => (float) $order->shipping_charges,
            'installation_charges' => (float) $order->installation_charges,
            'discount' => (float) $order->discount_amount,
            'total' => (float) $order->total_amount,
            'payment_method' => $method,
            'payment_status' => $order->payment_status,
            'refund_status' => $order->refund_status,
            'refund_amount' => (float) $order->refund_amount,
            'return_status' => $order->return_status,
            'timeline' => $timeline,
            'delivery_person' => $person && $assigned ? ['name' => trim($person->first_name.' '.$person->last_name), 'phone' => $person->phone, 'role' => $person->staff_role === 'engineer' ? 'Engineer' : 'Delivery person'] : null,
            'installation_status' => $this->installationStatus($order),
            // The customer's own delivery code, to read out at the door.
            'delivery_otp' => $onTheWay && $order->otp && ! $order->otp_verified_at && $order->otp_expiry && now()->lt($order->otp_expiry) ? $order->otp : null,
            'can_cancel' => in_array($order->status, ['pending', 'admin_approved', 'assigned_delivery_man', 'order_accepted', 'product_taken'], true),
            'can_pay' => $order->status !== 'cancelled' && $method === 'online' && $order->payment_status !== 'completed' && $order->payment_status !== 'refunded',
            'can_return' => $order->status === 'delivered' && $order->is_returnable && $order->returnOrders->isEmpty(),
            'has_invoice' => $order->hasInvoice(),
        ]);
    }

    /** Null when nothing in the order is to be installed. */
    private function installationStatus(Order $order): ?string
    {
        if (! $order->orderItems->contains(fn ($i) => $i->installation === 'yes')) {
            return null;
        }
        $job = Installation::where('order_id', $order->id)->where('status', '!=', 'cancelled')->latest('id')->first();

        return match (true) {
            $order->status === 'cancelled' => 'Cancelled',
            $job?->status === 'completed' => 'Installation completed',
            $job !== null => 'Installation in progress',
            $order->status === 'delivered' => 'Delivered, installation to be confirmed',
            $order->status === 'product_taken' => 'Engineer is on the way',
            (bool) $order->assigned_person_id => 'Engineer assigned',
            default => 'Waiting for an engineer',
        };
    }

    public function invoice(Request $request, $id, GenerateOrderInvoiceAction $invoices)
    {
        $order = $this->order($request, $id);
        if (! $order->hasInvoice()) {
            $this->abortWith('The invoice is available once the order is paid.');
        }

        return $invoices->download($order);
    }

    private function order(Request $request, $id): Order
    {
        $customer = $this->customer($request);

        return Order::where('customer_id', $customer->id)->findOrFail($id);
    }

    /** Lines sent by the app ("Buy now"), else the saved cart. `installation_ids` marks products to install. */
    private function items(Request $request, int $customerId): array
    {
        $this->check($request, [
            'items' => 'nullable|array|max:50',
            'items.*.ecommerce_product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
            'items.*.with_installation' => 'nullable|boolean',
            'installation_ids' => 'nullable|array',
            'installation_ids.*' => 'integer',
        ]);
        if ($request->filled('items')) {
            return array_values($request->input('items'));
        }
        return $this->savedCart($customerId, (array) $request->input('installation_ids', []));
    }

    private function savedCart(int $customerId, array $installationIds = []): array
    {
        $install = array_map('intval', $installationIds);

        return Cart::where('customer_id', $customerId)->latest('id')->get()->map(fn ($c) => [
            'cart_id' => $c->id,
            'ecommerce_product_id' => $c->ecommerce_product_id,
            'quantity' => $c->quantity,
            'with_installation' => in_array((int) $c->ecommerce_product_id, $install, true),
        ])->all();
    }

    private function assertOrderable($customer, int $productId, int $quantity): void
    {
        $line = $this->carts->price($customer, [['ecommerce_product_id' => $productId, 'quantity' => $quantity]])['lines']->first();
        if (! $line) {
            $this->abortWith('This product is no longer available.');
        }
        if ($line['problem']) {
            $this->abortWith($line['problem']);
        }
    }

    private function cartResponse(Request $request, string $message = 'Request successful.')
    {
        $customer = $this->customer($request);
        ['lines' => $lines, 'summary' => $summary] = $this->carts->price($customer, $this->savedCart($customer->id));

        return $this->ok(['items' => $lines, 'summary' => $summary], $message);
    }
}
