<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->id;

        return [
            'id' => $this->id,
            'sender' => $this->sender_id === $userId ? 'me' : 'other',
            'sender_id' => $this->sender_id,
            'text' => $this->body,
            'offer_amount_kobo' => $this->offer_amount_kobo,
            'attachment_url' => $this->attachment_path ? url(Storage::disk('public')->url($this->attachment_path)) : null,
            'read_at' => $this->read_at?->toIso8601String(),
            'timestamp' => $this->created_at?->toIso8601String(),
        ];
    }
}
