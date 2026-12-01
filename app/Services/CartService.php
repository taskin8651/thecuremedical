<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function current(Request $request): Cart
    {
        $customer = Auth::guard('customer')->user();
        $token = $request->session()->get('cart_token');
        $guestCart = $token ? Cart::query()->where('session_token', $token)->where('status', 'active')->first() : null;

        if (! $customer) {
            if (! $token) {
                $token = Str::random(60);
                $request->session()->put('cart_token', $token);
            }

            return Cart::query()->firstOrCreate(
                ['session_token' => $token, 'status' => 'active'],
                ['customer_id' => null]
            );
        }

        return DB::transaction(function () use ($customer, $guestCart, $request) {
            $cart = Cart::query()->where('customer_id', $customer->id)->where('status', 'active')->latest('id')->lockForUpdate()->first();

            if (! $cart && $guestCart) {
                $guestCart->forceFill(['customer_id' => $customer->id, 'session_token' => null])->save();
                $cart = $guestCart;
            } else {
                $cart ??= Cart::query()->create(['customer_id' => $customer->id, 'status' => 'active']);
                if ($guestCart && $guestCart->id !== $cart->id) {
                    $this->merge($cart, $guestCart);
                    $guestCart->update(['status' => 'merged']);
                }
            }

            $request->session()->forget('cart_token');

            return $cart;
        });
    }

    public function count(Request $request): int
    {
        $customerId = Auth::guard('customer')->id();
        $token = $request->session()->get('cart_token');
        $cart = Cart::query()->where('status', 'active')
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when(! $customerId && $token, fn ($q) => $q->where('session_token', $token))
            ->when(! $customerId && ! $token, fn ($q) => $q->whereRaw('1 = 0'))
            ->latest('id')->first();

        return $cart?->items()->sum('quantity') ?? 0;
    }

    public function add(Request $request, Product $product, int $quantity): Cart
    {
        $this->assertRequestable($product, $quantity);
        $cart = $this->current($request);

        return DB::transaction(function () use ($cart, $product, $quantity) {
            $cart = $this->lockActiveCart($cart);
            $item = $cart->items()->where('product_id', $product->id)->first();
            $next = ($item?->quantity ?? 0) + $quantity;
            $this->assertRequestable($product, $next);
            $cart->items()->updateOrCreate(
                ['product_id' => $product->id],
                ['quantity' => $next, 'unit_price' => null]
            );

            return $cart->load('items.product');
        });
    }

    public function update(Cart $cart, int $itemId, int $quantity): void
    {
        DB::transaction(function () use ($cart, $itemId, $quantity) {
            $item = $this->lockActiveCart($cart)->items()->findOrFail($itemId);
            $this->assertRequestable($item->product, $quantity);
            $item->update(['quantity' => $quantity, 'unit_price' => null]);
        });
    }

    public function remove(Cart $cart, int $itemId): void
    {
        DB::transaction(fn () => $this->lockActiveCart($cart)->items()->findOrFail($itemId)->delete());
    }

    private function lockActiveCart(Cart $cart): Cart
    {
        $locked = Cart::query()->lockForUpdate()->findOrFail($cart->id);
        abort_unless($locked->status === 'active', 409, 'This cart has changed. Please review your cart again.');

        return $locked;
    }

    public function assertRequestable(?Product $product, int $quantity): void
    {
        if (! $product?->canBeRequested()) {
            throw ValidationException::withMessages(['product' => 'This product is not available for online orders. Please contact the pharmacist.']);
        }
        if ($quantity < 1 || $quantity > 1000) {
            throw ValidationException::withMessages(['quantity' => 'Choose a quantity between 1 and 1000.']);
        }
    }

    private function merge(Cart $target, Cart $source): void
    {
        foreach ($source->items()->with('product')->get() as $item) {
            $product = $item->product;
            if (! $product?->canBeRequested()) {
                continue;
            }

            $current = $target->items()->where('product_id', $item->product_id)->first();
            $quantity = ($current?->quantity ?? 0) + $item->quantity;
            $quantity = min($quantity, 1000);
            if ($quantity < 1) {
                continue;
            }

            $target->items()->updateOrCreate(
                ['product_id' => $item->product_id],
                ['quantity' => $quantity, 'unit_price' => null]
            );
        }
    }
}
