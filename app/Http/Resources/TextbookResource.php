<?php

namespace App\Http\Resources;

use App\Models\Textbook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Textbook
 */
class TextbookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'publisher' => $this->publisher,
            'edition' => $this->edition,
            'isbn' => $this->isbn,
            'subject' => $this->whenLoaded('subject', fn () => $this->subject?->name),
            'class_level' => $this->whenLoaded('classLevel', fn () => $this->classLevel?->name),
            'cover_url' => $this->cover_path ? url(Storage::disk('public')->url($this->cover_path)) : null,
            'new_price_kobo' => $this->new_price_kobo,
            'description' => $this->description,
            'listings_count' => $this->whenCounted('listings'),
        ];
    }
}
