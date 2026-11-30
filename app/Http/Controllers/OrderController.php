<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Cart;
use App\Models\Product;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Http\Resources\OrderResource;

class OrderController extends Controller
{
    // Customers can see their own orders.
    // Admins can see all orders.
    public function index(Request $request)
    {
        $query = Order::with(['user', 'orderItems.product']);

        if ($request->user()->role !== 'admin') {
            $query->where('user_id', $request->user()->id);
        }

        return OrderResource::collection($query->latest()->get());
    }

    // Checkout using the authenticated user's cart.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'shipping_address' => 'required|string|max:1000',
            'contact_number' => 'required|string|max:30',
            'payment_method' => 'required|string|max:50',
        ]);

        $order = DB::transaction(function () use ($request, $validated) {

            $cart = Cart::where('user_id', $request->user()->id)
                ->first();

            if (!$cart) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $cartItems = $cart->cartItems()
                ->lockForUpdate()
                ->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $itemsToOrder = [];
            $subtotal = 0;

            foreach ($cartItems as $cartItem) {

                $product = Product::whereKey($cartItem->product_id)
                    ->lockForUpdate()
                    ->first();

                if (!$product) {
                    throw ValidationException::withMessages([
                        'cart' => ['A product in your cart is no longer available.'],
                    ]);
                }

                if ($cartItem->quantity > $product->stock) {
                    throw ValidationException::withMessages([
                        'stock' => [
                            'Not enough stock for ' . $product->name .
                            '. Available stock: ' . $product->stock
                        ],
                    ]);
                }

                $itemSubtotal = $product->price * $cartItem->quantity;
                $subtotal += $itemSubtotal;

                $itemsToOrder[] = [
                    'product' => $product,
                    'quantity' => $cartItem->quantity,
                    'price' => $product->price,
                ];
            }

            $shippingFee = 100;
            $tax = 0;
            $grandTotal = $subtotal + $shippingFee + $tax;

            $order = Order::create([
                'user_id' => $request->user()->id,
                'shipping_address' => $validated['shipping_address'],
                'contact_number' => $validated['contact_number'],
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'tax' => $tax,
                'grand_total' => $grandTotal,
                'total_amount' => $grandTotal,
                'payment_method' => $validated['payment_method'],
                'status' => 'pending',
            ]);

            foreach ($itemsToOrder as $item) {

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item['product']->id,
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                ]);

                $item['product']->decrement('stock', $item['quantity']);
            }

            // Empty the customer's cart after successful checkout.
            $cart->cartItems()->delete();

            return $order;
        });

        return (new OrderResource(
            $order->load(['user', 'orderItems.product'])
        ))->response()->setStatusCode(201);
    }

    // Buy Now: checkout only the selected product.
    public function buyNow(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'shipping_address' => 'required|string|max:1000',
            'contact_number' => 'required|string|max:30',
            'payment_method' => 'required|string|max:50',
        ]);

        $order = DB::transaction(function () use ($request, $validated) {

            $product = Product::whereKey($validated['product_id'])
                ->lockForUpdate()
                ->first();

            if (!$product) {
                throw ValidationException::withMessages([
                    'product_id' => ['This product is no longer available.'],
                ]);
            }

            if ($validated['quantity'] > $product->stock) {
                throw ValidationException::withMessages([
                    'quantity' => [
                        'Not enough stock for ' . $product->name .
                        '. Available stock: ' . $product->stock
                    ],
                ]);
            }

            $subtotal = $product->price * $validated['quantity'];
            $shippingFee = 100;
            $tax = 0;
            $grandTotal = $subtotal + $shippingFee + $tax;

            $order = Order::create([
                'user_id' => $request->user()->id,
                'shipping_address' => $validated['shipping_address'],
                'contact_number' => $validated['contact_number'],
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'tax' => $tax,
                'grand_total' => $grandTotal,
                'total_amount' => $grandTotal,
                'payment_method' => $validated['payment_method'],
                'status' => 'pending',
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $validated['quantity'],
                'price' => $product->price,
            ]);

            // Deduct only the selected product's purchased quantity.
            $product->decrement('stock', $validated['quantity']);

            // The customer's existing cart is not modified.

            return $order;
        });

        return (new OrderResource(
            $order->load(['user', 'orderItems.product'])
        ))->response()->setStatusCode(201);
    }

    public function show(Request $request, Order $order)
    {
        abort_unless(
            $request->user()->role === 'admin' ||
            $order->user_id === $request->user()->id,
            403
        );

        return new OrderResource(
            $order->load(['user', 'orderItems.product'])
        );
    }

    // Only admins can update an order's status.
    public function update(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'admin', 403);

        $validated = $request->validate([
            'status' => 'required|in:pending,processing,shipped,completed,cancelled',
        ]);

        $order->update($validated);

        return new OrderResource(
            $order->load(['user', 'orderItems.product'])
        );
    }

    // Only admins can delete orders.
    public function destroy(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'admin', 403);

        $order->delete();

        return response()->json([
            'message' => 'Order deleted successfully.',
        ]);
    }
}
