<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Customer;
use App\Models\EcommerceProduct;
use App\Models\InventoryUpdateLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Services\Warehouse\StockFigures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cart pricing and order placement for the Customer App.
 * Product prices are GST-inclusive (as on the website): GST is shown as part of the price, never added on top.
 */
class CustomerCartService
{
    /**
     * @param  array<int,array{ecommerce_product_id:int,quantity:int,with_installation?:bool,cart_id?:int}>  $items
     * @return array{lines:Collection,summary:array}
     */
    public function price(Customer $customer, array $items, ?string $couponCode = null): array
    {
        $products = EcommerceProduct::with('warehouseProduct.brand')
            ->whereIn('id', array_column($items, 'ecommerce_product_id'))->get()->keyBy('id');

        $lines = collect($items)->map(function (array $item) use ($products) {
            $product = $products->get($item['ecommerce_product_id']);
            $warehouse = $product?->warehouseProduct;
            if (! $product || ! $warehouse) {
                return null;
            }
            $quantity = max(1, (int) $item['quantity']);
            $price = round((float) $warehouse->final_price, 2);
            $rate = (float) $warehouse->tax;
            $offersInstallation = (bool) (int) $product->with_installation;
            $installation = $offersInstallation && ! empty($item['with_installation']);
            $free = StockFigures::free($warehouse);
            $min = max(1, (int) $product->min_order_qty);
            $max = (int) $product->max_order_qty ?: null;

            $problem = match (true) {
                $product->status !== 'active' => 'This product is no longer available.',
                $free < 1 => 'Out of stock.',
                $quantity > $free => "Only {$free} unit(s) in stock.",
                $quantity < $min => "Minimum order quantity is {$min}.",
                $max && $quantity > $max => "Maximum order quantity is {$max}.",
                default => null,
            };

            return [
                'cart_id' => $item['cart_id'] ?? null,
                'ecommerce_product_id' => $product->id,
                'warehouse_product_id' => $warehouse->id,
                'name' => $warehouse->product_name,
                'brand' => $warehouse->brand?->name,
                'model_no' => $warehouse->model_no,
                'image' => $warehouse->main_product_image,
                'quantity' => $quantity,
                'unit_price' => $price,
                'tax_rate' => $rate,
                'gst_per_unit' => $rate > 0 ? round($price * $rate / (100 + $rate), 2) : 0,
                'line_total' => round($price * $quantity, 2),
                // Charged once per line, as on the product page.
                'shipping_charges' => round((float) $product->shipping_charges, 2),
                'installation_available' => $offersInstallation,
                'installation_charge_per_unit' => $offersInstallation ? round((float) $product->installation_charge, 2) : 0,
                'with_installation' => $installation,
                'installation_charges' => $installation ? round((float) $product->installation_charge * $quantity, 2) : 0,
                'cod_available' => (bool) $product->cod || $warehouse->cod === 'yes',
                'stock' => $free,
                'min_quantity' => $min,
                'max_quantity' => $max,
                'problem' => $problem,
                'is_returnable' => (bool) $product->is_returnable,
                'sku' => $warehouse->sku,
                'hsn_code' => $warehouse->hsn_code,
            ];
        })->filter()->values();

        $subtotal = round($lines->sum('line_total'), 2);
        $shipping = round($lines->sum('shipping_charges'), 2);
        $installation = round($lines->sum('installation_charges'), 2);
        $coupon = $this->coupon($customer, $couponCode, $lines, $products, $subtotal);
        $lines = $coupon['lines'];
        $discount = round($lines->sum('discount'), 2);
        $total = round($subtotal + $shipping + $installation - $discount, 2);
        // A discount lowers the taxable value, so the GST inside it goes down with it.
        $gst = round($lines->sum(fn ($l) => $l['gst_per_unit'] * $l['quantity'] - $l['discount'] * $l['tax_rate'] / (100 + $l['tax_rate'])), 2);

        return ['lines' => $lines, 'summary' => [
            'items' => (int) $lines->sum('quantity'),
            'subtotal' => $subtotal,
            'gst_included' => $gst,
            'delivery_charges' => $shipping,
            'installation_charges' => $installation,
            'discount' => $discount,
            'coupon' => $coupon['result'],
            'total' => $total,
            'cod' => $this->codEligibility($lines, $total),
            'credit' => $this->creditEligibility($customer, $total),
            'has_problems' => $lines->contains(fn ($l) => $l['problem'] !== null),
        ]];
    }

    /**
     * Checks a coupon with the website's rules and spreads its discount over the lines it covers.
     *
     * @return array{lines:Collection,result:?array}
     */
    private function coupon(Customer $customer, ?string $code, Collection $lines, Collection $products, float $subtotal): array
    {
        $lines = $lines->map(fn ($l) => $l + ['discount' => 0.0]);
        $code = strtoupper(trim((string) $code));
        if ($code === '' || $lines->isEmpty()) {
            return ['lines' => $lines, 'result' => null];
        }
        $refused = fn (string $message) => ['lines' => $lines, 'result' => ['code' => $code, 'applied' => false, 'message' => $message]];

        $coupon = Coupon::where('code', $code)->first();
        if (! $coupon) {
            return $refused('Invalid coupon code.');
        }
        $cart = $lines->map(fn ($l) => (object) ['ecommerceProduct' => $products->get($l['ecommerce_product_id']), 'quantity' => $l['quantity']]);
        if ($errors = $coupon->getValidationErrors($customer->id, $cart, $subtotal)) {
            return $refused($errors[0]);
        }

        $covered = $lines->filter(fn ($l) => $coupon->appliesToProduct($products->get($l['ecommerce_product_id'])));
        $base = round($covered->sum('line_total'), 2);
        $value = (float) $coupon->discount_value;
        $discount = $coupon->type === 'percentage' ? $base * $value / 100 : min($value, $base);
        if ((float) $coupon->max_discount > 0) {
            $discount = min($discount, (float) $coupon->max_discount);
        }
        $discount = round(min($discount, $base), 2);
        if ($discount <= 0) {
            return $refused('This coupon cannot be applied to this order.');
        }

        $left = $discount;
        $last = $covered->keys()->last();
        $lines = $lines->map(function ($l, $key) use (&$left, $last, $covered, $discount, $base) {
            if ($covered->has($key)) {
                // The last line takes what rounding leaves over.
                $l['discount'] = $key === $last ? round($left, 2) : round($discount * $l['line_total'] / $base, 2);
                $left -= $l['discount'];
            }

            return $l;
        });

        return ['lines' => $lines, 'result' => ['code' => $code, 'applied' => true, 'id' => $coupon->id, 'title' => $coupon->title, 'discount' => $discount, 'message' => 'You saved Rs. '.number_format($discount, 2)]];
    }

    private function codEligibility(Collection $lines, float $total): array
    {
        $limit = (float) config('customer_app.cod_limit');
        $blocked = $lines->where('cod_available', false)->pluck('name');
        $reason = match (true) {
            $blocked->isNotEmpty() => 'Cash on Delivery is not available for: '.$blocked->join(', ').'.',
            $limit > 0 && $total > $limit => 'Cash on Delivery is available for orders up to Rs. '.number_format($limit, 2).'.',
            default => null,
        };

        return ['available' => $reason === null, 'reason' => $reason];
    }

    public function creditEligibility(Customer $customer, float $total = 0): array
    {
        $summary = app(CustomerAccountService::class)->statement($customer)['summary'];
        $approved = (float) ($customer->credit_limit ?? 0) > 0;
        $reason = match (true) {
            ! $approved => 'Credit is not enabled on your account.',
            $summary['overdue'] > 0 => 'Please clear your overdue bills to use credit.',
            $total > (float) $summary['credit_available'] => 'This amount is more than your available credit.',
            default => null,
        };

        return [
            'eligible' => $approved,
            'available' => $reason === null,
            'reason' => $reason,
            'limit' => (float) ($customer->credit_limit ?? 0),
            'available_amount' => max(0, (float) ($summary['credit_available'] ?? 0)),
            'credit_days' => (int) ($customer->credit_days ?? 0),
        ];
    }

    /** Places an order for the given lines, reserving stock, and returns it. */
    public function placeOrder(Customer $customer, array $items, int $addressId, string $method, ?string $note = null, ?string $couponCode = null): Order
    {
        return DB::transaction(function () use ($customer, $items, $addressId, $method, $note, $couponCode) {
            // One order at a time per customer (credit limit) and per product (stock).
            Customer::whereKey($customer->id)->lockForUpdate()->first();
            $warehouseIds = EcommerceProduct::whereIn('id', array_column($items, 'ecommerce_product_id'))->pluck('product_id');
            Product::whereIn('id', $warehouseIds)->lockForUpdate()->get();

            // A coupon's usage limit is shared by all customers.
            Coupon::where('code', strtoupper(trim((string) $couponCode)))->lockForUpdate()->first();
            ['lines' => $lines, 'summary' => $summary] = $this->price($customer, $items, $couponCode);
            if ($lines->isEmpty()) {
                $this->refuse('Your cart is empty.');
            }
            if ($bad = $lines->first(fn ($l) => $l['problem'] !== null)) {
                $this->refuse($bad['name'].': '.$bad['problem']);
            }
            $coupon = $summary['coupon'];
            if ($coupon && ! $coupon['applied']) {
                $this->refuse($coupon['message']);
            }
            if ($method === 'cod' && ! $summary['cod']['available']) {
                $this->refuse($summary['cod']['reason']);
            }
            if ($method === 'credit' && ! $summary['credit']['available']) {
                $this->refuse($summary['credit']['reason']);
            }

            $returnable = $lines->every(fn ($l) => $l['is_returnable']);
            $order = Order::create([
                'customer_id' => $customer->id,
                'total_items' => $summary['items'],
                'subtotal' => $summary['subtotal'],
                'discount_amount' => $summary['discount'],
                'coupon_code' => $coupon['code'] ?? null,
                'tax_amount' => $summary['gst_included'],
                'shipping_charges' => $summary['delivery_charges'],
                'installation_charges' => $summary['installation_charges'],
                'packaging_charges' => 0,
                'total_amount' => $summary['total'],
                'shipping_address_id' => $addressId,
                'billing_same_as_shipping' => true,
                'status' => 'pending',
                'payment_status' => 'pending',
                'source_platform' => 'mobile_app',
                'customer_notes' => $note,
                'is_returnable' => $returnable,
                'return_days' => $returnable ? 7 : 0,
                'assigned_person_type' => 'delivery_man',
            ]);

            foreach ($lines as $line) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['warehouse_product_id'],
                    'product_name' => $line['name'],
                    'product_sku' => $line['sku'],
                    'hsn_code' => $line['hsn_code'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_per_unit' => round($line['discount'] / $line['quantity'], 2),
                    'tax_per_unit' => $line['gst_per_unit'],
                    'line_total' => $line['line_total'],
                    'installation' => $line['with_installation'] ? 'yes' : 'no',
                    'item_status' => 'pending',
                ]);

                $product = Product::find($line['warehouse_product_id']);
                $old = (int) $product->stock_quantity;
                $new = max(0, $old - $line['quantity']);
                BranchStockService::forDocument($order, 'order', fn () => $product->update(['stock_quantity' => $new, 'stock_status' => Product::stockStatusFor($new)]));
                InventoryUpdateLog::create([
                    'product_id' => $product->id,
                    'ecommerce_order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'old_quantity' => $old,
                    'ordered_quantity' => $line['quantity'],
                    'new_quantity' => $new,
                    'update_type' => 'order_placed',
                    'notes' => "Customer app order by customer ID: {$customer->id}",
                ]);
            }

            OrderPayment::create([
                'order_id' => $order->id,
                'payment_id' => 'PMT-'.strtoupper(uniqid()),
                'payment_method' => $method,
                'payment_gateway' => $method === 'online' ? 'razorpay' : $method,
                'amount' => $order->total_amount,
                'currency' => 'INR',
                'status' => 'pending',
            ]);

            if ($coupon) {
                CouponUsage::create(['coupon_id' => $coupon['id'], 'customer_id' => $customer->id, 'order_id' => $order->id, 'discount_amount' => $summary['discount'], 'used_at' => now()]);
                Coupon::whereKey($coupon['id'])->increment('used_count');
            }

            Cart::where('customer_id', $customer->id)->whereIn('ecommerce_product_id', $lines->pluck('ecommerce_product_id'))->delete();

            return $order;
        });
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['cart' => $message]);
    }
}
