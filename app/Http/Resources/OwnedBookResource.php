<?php

namespace App\Http\Resources;

use App\Models\OwnedBook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin OwnedBook
 */
class OwnedBookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'cover_image_url' => $this->cover_path ? url(Storage::disk('public')->url($this->cover_path)) : null,
            'class_level' => $this->whenLoaded('classLevel', fn () => $this->classLevel?->name),
            'textbook' => TextbookResource::make($this->whenLoaded('textbook')),
            'listing' => ListingResource::make($this->whenLoaded('listing')),
            'status' => $this->status,
            'acquired_at' => $this->acquired_at?->toDateString(),
        ];
    }
}
