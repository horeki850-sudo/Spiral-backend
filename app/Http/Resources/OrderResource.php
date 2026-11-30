<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,

            'shipping_address' => $this->shipping_address,
            'contact_number' => $this->contact_number,

            'subtotal' => $this->subtotal,
            'shipping_fee' => $this->shipping_fee,
            'tax' => $this->tax,
            'grand_total' => $this->grand_total,
            'total_amount' => $this->total_amount,

            'payment_method' => $this->payment_method,
            'status' => $this->status,

            'order_items' => OrderItemResource::collection(
                $this->whenLoaded('orderItems')
            ),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
