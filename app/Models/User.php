<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name', 'email', 'password', 'handle', 'phone', 'city', 'avatar_path',
    'school_id', 'wallet_balance_kobo', 'is_admin', 'is_verified_seller',
    'response_time_label', 'last_seen_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_verification_expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'wallet_balance_kobo' => 'integer',
            'is_admin' => 'boolean',
            'is_verified_seller' => 'boolean',
        ];
    }

    /**
     * Send the branded BookLoop reset email instead of Laravel's generic one.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token, $this->getEmailForPasswordReset()));
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'seller_id');
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function ownedBooks(): HasMany
    {
        return $this->hasMany(OwnedBook::class);
    }

    public function wishlist(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function notificationPreference(): HasOne
    {
        return $this->hasOne(NotificationPreference::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class, 'seller_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'buyer_id');
    }

    public function sellerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'seller_id');
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'seller_id');
    }

    /**
     * Selling handle shown in the UI, e.g. "@adeola_books".
     */
    public function getHandleAttribute(?string $value): string
    {
        return $value ?: '@'.Str::slug($this->name, '_');
    }

    public function nameInitials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return strtoupper(collect($parts)->take(2)->map(fn (string $part) => mb_substr($part, 0, 1))->implode(''));
    }

    public function averageRating(): float
    {
        return round((float) $this->reviewsReceived()->avg('rating'), 1);
    }

    public function reviewCount(): int
    {
        return $this->reviewsReceived()->count();
    }
}
