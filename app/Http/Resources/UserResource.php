<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Include private fields (email, phone) even when the request is unauthenticated,
     * e.g. the response to the user who just registered or logged in.
     */
    private bool $includePrivateFields = false;

    public function withPrivateFields(): static
    {
        $this->includePrivateFields = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isSelf = $this->includePrivateFields || $request->user()?->id === $this->id;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'avatar_url' => $this->avatar_path ? url(Storage::disk('public')->url($this->avatar_path)) : null,
            'initials' => $this->nameInitials(),
            'city' => $this->city,
            'wallet_balance_kobo' => $this->wallet_balance_kobo,
            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone !== null,
            'is_admin' => $this->is_admin,
            'is_verified_seller' => $this->is_verified_seller,
            'rating' => $this->averageRating(),
            'review_count' => $this->reviewCount(),
            'member_since' => $this->created_at?->format('Y'),
            'response_time_label' => $this->response_time_label,
            'school' => $this->whenLoaded('school', fn () => $this->school?->name),
            'children' => ChildResource::collection($this->whenLoaded('children')),
            'email' => $this->when($isSelf, $this->email),
            'phone' => $this->when($isSelf, $this->phone),
        ];
    }
}
