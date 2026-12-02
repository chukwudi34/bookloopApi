<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Resources\ListingResource;
use App\Http\Resources\OrderResource;
use App\Models\Listing;
use App\Models\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminOrderController
{
    public function listings(Request $request): JsonResponse
    {
        $listings = Listing::query()
            ->with(['images', 'seller', 'subject', 'classLevel', 'school'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($q) => $q->search($request->string('q')->toString()))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(ListingResource::collection($listings), 'Listings retrieved');
    }

    public function updateListingStatus(Request $request, Listing $listing): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['available', 'reserved', 'sold', 'paused', 'draft'])],
        ]);

        $listing->forceFill($data)->save();

        return ApiResponse::success(ListingResource::make($listing->load('images', 'seller')), 'Listing status updated');
    }

    public function orders(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with(['items', 'user', 'latestPayment'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(OrderResource::collection($orders), 'Orders retrieved');
    }

    public function showOrder(Order $order): JsonResponse
    {
        return ApiResponse::success(
            OrderResource::make($order->load(['items.listing', 'user', 'latestPayment', 'refunds'])),
            'Order retrieved'
        );
    }
}
