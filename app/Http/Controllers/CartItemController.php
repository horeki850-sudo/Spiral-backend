<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use Illuminate\Http\Request;
use App\Http\Resources\CartItemResource;

class CartItemController extends Controller
{
    // Display only the authenticated user's cart items
    public function index(Request $request)
    {
        return CartItemResource::collection(
            CartItem::with(['cart', 'product'])
                ->whereHas('cart', function ($query) use ($request) {
                    $query->where('user_id', $request->user()->id);
                })
                ->get()
        );
    }

    // Add a product to the authenticated user's cart
    public function store(Request $request)
    {
        $validated = $request->validate([
            'cart_id' => 'required|exists:carts,id',
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $cart = Cart::findOrFail($validated['cart_id']);

        abort_unless(
            $cart->user_id === $request->user()->id,
            403
        );

        $product = \App\Models\Product::findOrFail(
            $validated['product_id']
        );

        if ($validated['quantity'] > $product->stock) {
            return response()->json([
                'message' => 'Requested quantity exceeds available stock.',
            ], 422);
        }

        $cartItem = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->first();

        if ($cartItem) {
            $newQuantity = $cartItem->quantity + $validated['quantity'];

            if ($newQuantity > $product->stock) {
                return response()->json([
                    'message' => 'Requested quantity exceeds available stock.',
                ], 422);
            }

            $cartItem->update([
                'quantity' => $newQuantity,
            ]);
        } else {
            $cartItem = CartItem::create($validated);
        }

        return (new CartItemResource(
            $cartItem->load(['cart', 'product'])
        ))->response()->setStatusCode(201);
    }

    // Display a cart item only if it belongs to the user
    public function show(Request $request, CartItem $cartItem)
    {
        abort_unless(
            $cartItem->cart->user_id === $request->user()->id,
            403
        );

        return new CartItemResource(
            $cartItem->load(['cart', 'product'])
        );
    }

    // Update only the quantity
    public function update(Request $request, CartItem $cartItem)
    {
        abort_unless(
            $cartItem->cart->user_id === $request->user()->id,
            403
        );

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $product = $cartItem->product;

        if ($validated['quantity'] > $product->stock) {
            return response()->json([
                'message' => 'Requested quantity exceeds available stock.',
            ], 422);
        }

        $cartItem->update([
            'quantity' => $validated['quantity'],
        ]);

        return new CartItemResource(
            $cartItem->load(['cart', 'product'])
        );
    }

    // Delete only the user's own cart item
    public function destroy(Request $request, CartItem $cartItem)
    {
        abort_unless(
            $cartItem->cart->user_id === $request->user()->id,
            403
        );

        $cartItem->delete();

        return response()->json([
            'message' => 'Cart item deleted successfully.',
        ]);
    }
}
