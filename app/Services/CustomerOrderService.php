<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerOrderService
{
    public function place(Customer $customer, Cart $cart, array $data): Order
    {
        return DB::transaction(function () use ($customer, $cart, $data) {
            $cart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            abort_unless($cart->status === 'active' && (int) $cart->customer_id === (int) $customer->id, 409, 'This cart has already been checked out.');

            $cartItems = $cart->items()->orderBy('product_id')->lockForUpdate()->get();
            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $lines = [];
            foreach ($cartItems as $cartItem) {
                $product = Product::query()->whereKey($cartItem->product_id)->lockForUpdate()->first();
                app(CartService::class)->assertRequestable($product, (int) $cartItem->quantity);
                $lines[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => (int) $cartItem->quantity,
                    'unit_price' => 0,
                    'tax_rate' => $product->gst_rate ?? 0,
                    'line_total' => 0,
                ];
            }

            $isDelivery = $data['fulfillment'] === 'delivery';
            $zone = null;
            if ($isDelivery) {
                $activeZones = ShippingZone::query()->where('is_active', true);
                if (isset($data['shipping_zone_id'])) {
                    $zone = (clone $activeZones)->lockForUpdate()->find($data['shipping_zone_id']);
                }
                if (! $zone && (isset($data['shipping_zone_id']) || $activeZones->exists())) {
                    throw ValidationException::withMessages(['shipping_zone_id' => 'Choose an available delivery area.']);
                }
                $allowedPincodes = collect(preg_split('/[,\s]+/', (string) $zone?->pincodes))->filter();
                if ($allowedPincodes->isNotEmpty() && ! $allowedPincodes->contains($data['shipping_pincode'])) {
                    throw ValidationException::withMessages(['shipping_pincode' => 'Delivery is not available for this PIN code.']);
                }
            }

            $address = $isDelivery
                ? trim($data['shipping_address'].', '.$data['shipping_city'])
                : 'Store pickup';

            $order = Order::query()->create([
                'order_number' => 'ORD-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),
                'customer_id' => $customer->id,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'payment_method' => $data['payment_method'],
                'delivery_status' => 'pending',
                'is_sourced' => true,
                'shipping_zone_id' => $zone?->id,
                'shipping_name' => $data['shipping_name'],
                'shipping_phone' => $data['shipping_phone'],
                'shipping_address' => $address,
                'shipping_pincode' => $isDelivery ? $data['shipping_pincode'] : null,
                'shipping_latitude' => $isDelivery ? ($data['shipping_latitude'] ?? null) : null,
                'shipping_longitude' => $isDelivery ? ($data['shipping_longitude'] ?? null) : null,
                'notes' => $data['notes'] ?? null,
                'placed_at' => now(),
            ]);
            $order->items()->createMany($lines);

            if ($isDelivery) {
                $customer->forceFill([
                    'phone' => $data['shipping_phone'],
                    'address' => $data['shipping_address'],
                    'city' => $data['shipping_city'],
                    'pincode' => $data['shipping_pincode'],
                ])->save();
            }

            $cart->update(['status' => 'checked_out']);

            return $order;
        });
    }

    /** Called while the pending order is locked in the confirmation transaction. */
    public function price(Order $order, array $prices, ?float $deliveryCharge): array
    {
        $items = $order->items()->orderBy('product_id')->get();
        if ($items->isEmpty() || count($prices) !== $items->count() || $items->contains(fn ($item) => ! isset($prices[$item->id]))) {
            throw ValidationException::withMessages(['prices' => 'Enter a unit price for every item in this order.']);
        }

        $subtotal = 0.0;
        $tax = 0.0;
        foreach ($items as $item) {
            $product = Product::query()->lockForUpdate()->find($item->product_id);
            if (! $product?->canBeRequested()) {
                throw ValidationException::withMessages(['prices' => $item->product_name.' is no longer eligible for online ordering.']);
            }
            $price = (float) $prices[$item->id];
            $total = round($price * $item->quantity, 2);
            $subtotal += $total;
            $tax += $item->tax_rate > 0 ? round($total * $item->tax_rate / (100 + $item->tax_rate), 2) : 0;
            if ($subtotal > 9999999999.99) {
                throw ValidationException::withMessages(['prices' => 'The order subtotal exceeds the supported amount.']);
            }
            $item->update(['unit_price' => $price, 'line_total' => $total]);
        }

        $shipping = 0.0;
        if ($order->shipping_address !== 'Store pickup') {
            $zone = $order->shippingZone;
            if ($deliveryCharge === null && ! $zone?->is_active) {
                throw ValidationException::withMessages(['shipping_total' => 'Enter a delivery charge for this order. Use 0 for free delivery.']);
            }
            $shipping = $deliveryCharge ?? ($zone->free_above !== null && $subtotal >= $zone->free_above ? 0.0 : (float) $zone->charge);
        }
        $total = round($subtotal + $shipping, 2);
        if ($total > 9999999999.99) {
            throw ValidationException::withMessages(['prices' => 'The order total exceeds the supported amount.']);
        }

        return ['subtotal' => round($subtotal, 2), 'shipping_total' => $shipping, 'tax_total' => round($tax, 2),
            'grand_total' => $total, 'priced_at' => now()];
    }
}
