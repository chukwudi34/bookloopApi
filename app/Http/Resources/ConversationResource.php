<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isBuyer = $user !== null && $this->buyer_id === $user->id;
        $partner = $isBuyer ? $this->seller : $this->buyer;

        return [
            'id' => $this->id,
            'partner' => UserResource::make($this->whenLoaded($isBuyer ? 'seller' : 'buyer')),
            'listing' => ListingResource::make($this->whenLoaded('listing')),
            'partner_name' => $partner?->name,
            'unread_count' => $user ? $this->unreadCountFor($user) : 0,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_message' => $this->whenLoaded('messages', fn () => $this->messages->last()?->body),
            'messages' => MessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
