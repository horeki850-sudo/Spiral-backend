<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use App\Http\Resources\OrderItemResource;

class OrderItemController extends Controller
{
    // Admins can view all order items.
    // Customers can only view their own order items.
    public function index(Request $request)
    {
        $query = OrderItem::with(['order', 'product']);

        if ($request->user()->role !== 'admin') {
            $query->whereHas('order', function ($orderQuery) use ($request) {
                $orderQuery->where('user_id', $request->user()->id);
            });
        }

        return OrderItemResource::collection($query->get());
    }

    // View one order item if it belongs to the customer.
    public function show(Request $request, OrderItem $orderItem)
    {
        abort_unless(
            $request->user()->role === 'admin' ||
            $orderItem->order->user_id === $request->user()->id,
            403
        );

        return new OrderItemResource(
            $orderItem->load(['order', 'product'])
        );
    }
}
