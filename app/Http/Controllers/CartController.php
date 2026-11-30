<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use Illuminate\Http\Request;
use App\Http\Resources\CartResource;

class CartController extends Controller
{
    // Display only the authenticated user's cart
    public function index(Request $request)
    {
        return CartResource::collection(
            Cart::with('cartItems.product')
                ->where('user_id', $request->user()->id)
                ->get()
        );
    }

    // Create a cart for the authenticated user
    public function store(Request $request)
    {
        $user = $request->user();

        $cart = Cart::firstOrCreate([
            'user_id' => $user->id,
        ]);

        return (new CartResource($cart->load('cartItems.product')))
            ->response()
            ->setStatusCode(201);
    }

    // Display the authenticated user's cart only
    public function show(Request $request, Cart $cart)
    {
        abort_unless($cart->user_id === $request->user()->id, 403);

        return new CartResource(
            $cart->load(['user', 'cartItems.product'])
        );
    }

    // Users cannot change cart ownership
    public function update(Request $request, Cart $cart)
    {
        abort_unless($cart->user_id === $request->user()->id, 403);

        return response()->json([
            'message' => 'Cart updated successfully.',
            'cart' => new CartResource($cart->load('cartItems.product')),
        ]);
    }

    // Delete only the authenticated user's cart
    public function destroy(Request $request, Cart $cart)
    {
        abort_unless($cart->user_id === $request->user()->id, 403);

        $cart->delete();

        return response()->json([
            'message' => 'Cart deleted successfully.',
        ]);
    }
}