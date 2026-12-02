<?php

namespace App\Http\Resources;

use App\Models\Exchange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Exchange
 */
class ExchangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->id;

        return [
            'id' => $this->uuid,
            'direction' => $this->proposer_id === $userId ? 'outgoing' : 'incoming',
            'offered_listing' => ListingResource::make($this->whenLoaded('offeredListing')),
            'wanted_listing' => ListingResource::make($this->whenLoaded('wantedListing')),
            'cash_adjustment_kobo' => $this->cash_adjustment_kobo,
            'message' => $this->message,
            'status' => $this->status,
            'partner' => UserResource::make($this->whenLoaded(
                $this->proposer_id === $userId ? 'recipient' : 'proposer'
            )),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
