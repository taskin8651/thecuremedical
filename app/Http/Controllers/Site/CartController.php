<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(Request $request, CartService $carts)
    {
        $cart = $carts->current($request)->load(['items.product']);

        return view('site.cart', [
            'cart' => $cart,
            'canOrder' => feature('ordering'),
        ]);
    }

    public function add(Request $request, CartService $carts, int $product)
    {
        abort_unless(feature('ordering'), 403, 'Online ordering is currently unavailable.');
        $data = $request->validate(['quantity' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $item = Product::query()->active()->findOrFail($product);
        $carts->add($request, $item, (int) ($data['quantity'] ?? 1));

        return redirect()->route('cart.index')->with('status', $item->name.' added to your cart.');
    }

    public function update(Request $request, CartService $carts, int $item)
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:1000']]);
        $cart = $carts->current($request);
        $carts->update($cart, $item, (int) $data['quantity']);

        if ($request->expectsJson()) {
            return response()->json([
                'quantity' => (int) $data['quantity'],
                'count' => (int) $cart->items()->sum('quantity'),
            ]);
        }

        return back()->with('status', 'Cart updated.');
    }

    public function remove(Request $request, CartService $carts, int $item)
    {
        $cart = $carts->current($request);
        $carts->remove($cart, $item);

        return back()->with('status', 'Item removed from your cart.');
    }
}
