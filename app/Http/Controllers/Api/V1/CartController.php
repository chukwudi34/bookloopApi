<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Services\Checkout\CheckoutService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success($this->payload($request), 'Cart retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'string'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $listing = $this->resolveListing($data['listing_id']);
        $quantity = (int) ($data['quantity'] ?? 1);

        abort_unless($listing->isAvailable(), 422, 'This book is no longer available.');

        $cart = $this->checkout->cartFor($request->user());
        $item = $cart->items()->firstOrNew(['listing_id' => $listing->id]);

        $nextQuantity = ($item->exists ? $item->quantity : 0) + $quantity;

        abort_if($nextQuantity > $listing->quantity, 422, "Only {$listing->quantity} copy(ies) available.");

        $item->fill(['quantity' => $nextQuantity])->save();

        return ApiResponse::success($this->payload($request), 'Added to My Cart', 201);
    }

    public function update(Request $request, Listing $listing): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:50'],
        ]);

        $cart = $this->checkout->cartFor($request->user());
        $item = $cart->items()->where('listing_id', $listing->id)->first();

        if ($item === null) {
            return ApiResponse::error('That book is not in your cart.', 404);
        }

        if ($data['quantity'] === 0) {
            $item->delete();
        } else {
            abort_if($data['quantity'] > $listing->quantity, 422, "Only {$listing->quantity} copy(ies) available.");
            $item->forceFill(['quantity' => $data['quantity']])->save();
        }

        return ApiResponse::success($this->payload($request), 'Cart updated');
    }

    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        $this->checkout->cartFor($request->user())
            ->items()
            ->where('listing_id', $listing->id)
            ->delete();

        return ApiResponse::success($this->payload($request), 'Removed item from cart');
    }

    public function clear(Request $request): JsonResponse
    {
        $this->checkout->clearCart($request->user());

        return ApiResponse::success($this->payload($request), 'Cart cleared');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $cart = $this->checkout->cartFor($request->user());
        $cart->load('items.listing.images', 'items.listing.seller', 'items.listing.classLevel', 'items.listing.subject', 'items.listing.school');

        $items = $cart->items
            ->filter(fn ($item) => $item->listing !== null)
            ->values();

        $subtotal = $items->sum(fn ($item) => $item->listing->price_kobo * $item->quantity);

        return [
            'items' => $items->map(fn ($item) => [
                'listing' => ListingResource::make($item->listing),
                'listing_id' => $item->listing->uuid,
                'quantity' => $item->quantity,
                'subtotal_kobo' => $item->listing->price_kobo * $item->quantity,
            ])->all(),
            'item_count' => $items->sum('quantity'),
            'subtotal_kobo' => $subtotal,
        ];
    }

    private function resolveListing(string $identifier): Listing
    {
        return Listing::query()
            ->where('uuid', $identifier)
            ->orWhere('id', is_numeric($identifier) ? (int) $identifier : 0)
            ->firstOrFail();
    }
}
