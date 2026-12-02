<?php

namespace App\Http\Resources;

use App\Models\Listing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Listing
 */
class ListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $images = $this->whenLoaded('images', fn () => $this->images
            ->map(fn ($image) => url(Storage::disk('public')->url($image->path)))
            ->values());

        return [
            'id' => $this->uuid,
            'title' => $this->title,
            'author' => $this->author,
            'publisher' => $this->publisher,
            'edition' => $this->edition,
            'isbn' => $this->isbn,
            'class_level' => $this->whenLoaded('classLevel', fn () => $this->classLevel?->name),
            'subject' => $this->whenLoaded('subject', fn () => $this->subject?->name),
            'school' => $this->whenLoaded('school', fn () => $this->school?->name),
            'location' => $this->city,
            'condition' => $this->condition,
            'condition_detail' => $this->condition_detail,
            'listing_mode' => $this->listing_mode,
            'price_kobo' => $this->price_kobo,
            'original_price_kobo' => $this->original_price_kobo,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'status' => $this->status,
            'featured' => $this->featured,
            'reserved_until' => $this->reserved_until?->toIso8601String(),
            'rating' => round((float) ($this->reviews_avg_rating ?? $this->reviews->avg('rating') ?? 0), 1),
            'review_count' => $this->reviews_count ?? $this->reviews->count(),
            'cover_image_url' => $this->whenLoaded('images', fn () => $images->first()),
            'gallery' => $this->whenLoaded('images', fn () => $images),
            'textbook' => TextbookResource::make($this->whenLoaded('textbook')),
            'seller' => UserResource::make($this->whenLoaded('seller')),
            'created_at' => $this->created_at?->toDateString(),
        ];
    }
}
