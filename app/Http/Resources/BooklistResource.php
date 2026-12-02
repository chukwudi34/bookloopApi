<?php

namespace App\Http\Resources;

use App\Models\Booklist;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Booklist
 */
class BooklistResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'school' => $this->whenLoaded('school', fn () => $this->school?->name),
            'class_level' => $this->whenLoaded('classLevel', fn () => $this->classLevel?->name),
            'session' => $this->whenLoaded('academicSession', fn () => $this->academicSession?->name),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'textbook_id' => $item->textbook_id,
                'title' => $item->textbook?->title,
                'subject' => $item->textbook?->subject?->name,
                'class_level' => $item->textbook?->classLevel?->name,
                'new_price_kobo' => $item->textbook?->new_price_kobo,
                'cover_url' => $item->textbook?->cover_path
                    ? url(Storage::disk('public')->url($item->textbook->cover_path))
                    : null,
                'is_required' => $item->is_required,
                'matched_listing_id' => $item->matched_listing_uuid ?? null,
                'matched_price_kobo' => $item->matched_price_kobo ?? null,
                'already_owned' => (bool) ($item->already_owned ?? false),
            ])),
        ];
    }
}
