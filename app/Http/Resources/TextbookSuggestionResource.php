<?php

namespace App\Http\Resources;

use App\Models\TextbookSuggestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TextbookSuggestion
 */
class TextbookSuggestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'isbn' => $this->isbn,
            'subject' => $this->subject,
            'class_level' => $this->class_level,
            'school' => $this->school,
            'notes' => $this->notes,
            'status' => $this->status,
            'submitted_by' => $this->whenLoaded('user', fn () => $this->user?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
