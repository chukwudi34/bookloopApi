<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Order;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'seller_id' => ['required', 'integer', 'exists:users,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = Order::query()
            ->whereKey($data['order_id'])
            ->where('user_id', $request->user()->id)
            ->with('items')
            ->firstOrFail();

        abort_unless($order->isPaid(), 422, 'You can only review a seller after paying for an order.');
        abort_unless(
            $order->items->contains('seller_id', (int) $data['seller_id']),
            422,
            'That seller is not part of this order.'
        );

        $review = Review::query()->updateOrCreate(
            ['reviewer_id' => $request->user()->id, 'order_id' => $order->id],
            [
                'seller_id' => $data['seller_id'],
                'listing_id' => $order->items->firstWhere('seller_id', (int) $data['seller_id'])?->listing_id,
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]
        );

        return ApiResponse::success([
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'seller_rating' => $review->seller ? $review->seller->averageRating() : null,
        ], 'Review submitted', 201);
    }
}
