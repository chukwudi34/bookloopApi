<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'reference', 'user_id', 'subtotal_kobo', 'delivery_fee_kobo', 'discount_kobo',
    'total_kobo', 'currency', 'delivery_option', 'delivery_address',
    'payment_method', 'status', 'paid_at', 'delivered_at', 'cancelled_at',
])]
class Order extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal_kobo' => 'integer',
            'delivery_fee_kobo' => 'integer',
            'discount_kobo' => 'integer',
            'total_kobo' => 'integer',
            'paid_at' => 'datetime',
            'delivered_at' => 'datetime',
            'delivery_code' => 'encrypted',
            'delivery_code_issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function isPaid(): bool
    {
        return in_array($this->status, ['paid', 'processing', 'shipped', 'delivered'], true);
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, ['pending', 'paid', 'processing'], true)
            && $this->delivered_at === null;
    }
}
