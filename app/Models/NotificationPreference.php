<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'messages', 'offers', 'orders', 'wishlist_matches', 'reuse_reminders'])]
class NotificationPreference extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'messages' => 'boolean',
            'offers' => 'boolean',
            'orders' => 'boolean',
            'wishlist_matches' => 'boolean',
            'reuse_reminders' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
