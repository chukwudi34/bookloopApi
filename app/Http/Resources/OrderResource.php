<?php

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'listing_id' => $item->listing?->uuid,
                'title' => $item->title,
                'cover_image_url' => $item->cover_path ? url(Storage::disk('public')->url($item->cover_path)) : null,
                'unit_price_kobo' => $item->unit_price_kobo,
                'quantity' => $item->quantity,
                'subtotal_kobo' => $item->subtotal_kobo,
                'settlement_status' => $item->settlement_status,
            ])),
            'subtotal_kobo' => $this->subtotal_kobo,
            'delivery_fee_kobo' => $this->delivery_fee_kobo,
            'discount_kobo' => $this->discount_kobo,
            'total_kobo' => $this->total_kobo,
            'currency' => $this->currency,
            'delivery_option' => $this->delivery_option,
            'delivery_address' => $this->delivery_address,
            'payment_method' => $this->payment_method,
            'status' => $this->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'delivery_code_issued' => $this->delivery_code !== null,
            'created_at' => $this->created_at?->toIso8601String(),
            'latest_payment' => PaymentResource::make($this->whenLoaded('latestPayment')),
        ];
    }
}
