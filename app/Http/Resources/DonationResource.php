<?php

namespace App\Http\Resources;

use App\Models\Donation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Donation
 */
class DonationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->id;
        $partner = $this->donor_id === $userId ? $this->recipient : $this->donor;

        return [
            'id' => $this->uuid,
            'direction' => $this->donor_id === $userId ? 'donated' : 'received',
            'book_title' => $this->book_title,
            'book_cover_url' => $this->book_cover_path ? url(Storage::disk('public')->url($this->book_cover_path)) : null,
            'class_level' => $this->whenLoaded('classLevel', fn () => $this->classLevel?->name),
            'school' => $this->whenLoaded('school', fn () => $this->school?->name),
            'partner_name' => $partner?->name,
            'status' => $this->status,
            'collected_at' => $this->collected_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
