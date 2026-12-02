<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'seller_id', 'textbook_id', 'title', 'author', 'publisher', 'edition', 'isbn',
    'subject_id', 'class_level_id', 'school_id', 'city', 'condition',
    'condition_detail', 'listing_mode', 'price_kobo', 'original_price_kobo',
    'description', 'quantity', 'status', 'featured', 'reserved_until',
])]
class Listing extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_kobo' => 'integer',
            'original_price_kobo' => 'integer',
            'quantity' => 'integer',
            'featured' => 'boolean',
            'reserved_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Listing $listing): void {
            $listing->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function textbook(): BelongsTo
    {
        return $this->belongsTo(Textbook::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('sort_order');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function wishlistedBy(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function isAvailable(): bool
    {
        return $this->status === 'available';
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', 'available');
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (! $term) {
            return;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        $query->where(function (Builder $builder) use ($like): void {
            $builder->where('title', 'like', $like)
                ->orWhere('author', 'like', $like)
                ->orWhere('publisher', 'like', $like)
                ->orWhere('isbn', 'like', $like)
                ->orWhereHas('classLevel', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('subject', fn (Builder $q) => $q->where('name', 'like', $like))
                ->orWhereHas('school', fn (Builder $q) => $q->where('name', 'like', $like));
        });
    }
}
