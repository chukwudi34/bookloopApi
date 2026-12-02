<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController
{
    public function index(Request $request): JsonResponse
    {
        $listings = Listing::query()
            ->whereHas('wishlistedBy', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with(['images', 'seller', 'subject', 'classLevel', 'school'])
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(ListingResource::collection($listings), 'Wishlist retrieved');
    }

    public function store(Request $request, Listing $listing): JsonResponse
    {
        $request->user()->wishlist()->firstOrCreate(['listing_id' => $listing->id]);

        return ApiResponse::success(['listing_id' => $listing->uuid], 'Saved to wishlist', 201);
    }

    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        $request->user()->wishlist()->where('listing_id', $listing->id)->delete();

        return ApiResponse::success(null, 'Removed from saved books');
    }
}
