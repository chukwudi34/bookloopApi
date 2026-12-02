<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ListingResource;
use App\Models\ClassLevel;
use App\Models\Listing;
use App\Models\School;
use App\Models\Subject;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ListingController
{
    private const RELATIONS = ['images', 'seller', 'subject', 'classLevel', 'school'];

    public function index(Request $request): JsonResponse
    {
        $listings = Listing::query()
            ->with(self::RELATIONS)
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->when(! $request->boolean('include_unavailable'), fn ($q) => $q->available())
            ->search($request->string('q')->toString() ?: null)
            ->when($request->filled('class_level'), fn ($q) => $q->whereHas('classLevel', fn ($c) => $c->where('name', $request->string('class_level'))))
            ->when($request->filled('subject'), fn ($q) => $q->whereHas('subject', fn ($c) => $c->where('name', $request->string('subject'))))
            ->when($request->filled('city'), fn ($q) => $q->where('city', $request->string('city')))
            ->when($request->filled('condition'), fn ($q) => $q->where('condition', $request->string('condition')))
            ->when($request->filled('mode'), fn ($q) => $q->where('listing_mode', $request->string('mode')))
            ->when($request->filled('min_price_kobo'), fn ($q) => $q->where('price_kobo', '>=', $request->integer('min_price_kobo')))
            ->when($request->filled('max_price_kobo'), fn ($q) => $q->where('price_kobo', '<=', $request->integer('max_price_kobo')))
            ->when($request->filled('seller_id'), fn ($q) => $q->where('seller_id', $request->integer('seller_id')))
            ->when($request->boolean('featured'), fn ($q) => $q->where('featured', true))
            ->when($request->filled('sort'), fn ($q) => $this->applySort($q, $request->string('sort')->toString()))
            ->orderByDesc('featured')
            ->paginate(min((int) $request->integer('per_page', 20), 60));

        return ApiResponse::paginated(ListingResource::collection($listings), 'Listings retrieved');
    }

    public function show(Listing $listing): JsonResponse
    {
        $listing->load(self::RELATIONS)->loadCount('reviews')->loadAvg('reviews', 'rating');

        return ApiResponse::success(ListingResource::make($listing), 'Listing retrieved');
    }

    public function mine(Request $request): JsonResponse
    {
        $listings = $request->user()->listings()
            ->with(self::RELATIONS)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(ListingResource::collection($listings), 'Your listings retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $listing = DB::transaction(function () use ($request, $data): Listing {
            $listing = $request->user()->listings()->create([
                ...$data,
                'status' => 'available',
                'featured' => false,
            ]);

            $this->storeImages($request, $listing);

            return $listing;
        });

        return ApiResponse::success(
            ListingResource::make($listing->load(self::RELATIONS)),
            'Listing published successfully',
            201
        );
    }

    public function update(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwner($request, $listing);

        $listing->update($this->validated($request, $listing));

        $this->storeImages($request, $listing);

        return ApiResponse::success(
            ListingResource::make($listing->fresh()->load(self::RELATIONS)),
            'Listing updated successfully'
        );
    }

    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwner($request, $listing);

        $listing->delete();

        return ApiResponse::success(null, 'Listing removed');
    }

    public function uploadImages(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwner($request, $listing);

        $request->validate([
            'images' => ['required', 'array', 'max:6'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $this->storeImages($request, $listing);

        return ApiResponse::success(
            ListingResource::make($listing->fresh()->load(self::RELATIONS)),
            'Listing images uploaded'
        );
    }

    public function pause(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwner($request, $listing);

        $listing->forceFill(['status' => 'paused'])->save();

        return ApiResponse::success(ListingResource::make($listing->load(self::RELATIONS)), 'Listing paused');
    }

    public function activate(Request $request, Listing $listing): JsonResponse
    {
        $this->authorizeOwner($request, $listing);
        abort_if($listing->quantity < 1, 422, 'This listing has no copies left to sell.');

        $listing->forceFill(['status' => 'available'])->save();

        return ApiResponse::success(ListingResource::make($listing->load(self::RELATIONS)), 'Listing activated');
    }

    public function reserve(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->isAvailable(), 422, 'This book is no longer available.');

        $hours = (int) config('bookloop.reservation_hours');

        $listing->forceFill([
            'status' => 'reserved',
            'reserved_until' => now()->addHours($hours),
        ])->save();

        return ApiResponse::success(
            ListingResource::make($listing->load(self::RELATIONS)),
            "Book reserved for {$hours} hours"
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Listing $listing = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:200'],
            'publisher' => ['nullable', 'string', 'max:200'],
            'edition' => ['nullable', 'string', 'max:120'],
            'isbn' => ['nullable', 'string', 'max:40'],
            'class_level' => ['nullable', 'string', 'max:40'],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'subject' => ['nullable', 'string', 'max:80'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'school' => ['nullable', 'string', 'max:160'],
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'city' => ['nullable', 'string', 'max:80'],
            'condition' => ['required', 'string', Rule::in(['New', 'Like New', 'Good', 'Fair', 'Used'])],
            'condition_detail' => ['nullable', 'string', 'max:120'],
            'listing_mode' => ['required', 'string', Rule::in(['sale', 'exchange', 'donate', 'Sale', 'Exchange', 'Donate'])],
            'price_kobo' => ['nullable', 'integer', 'min:0'],
            'original_price_kobo' => ['nullable', 'integer', 'min:0'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'description' => ['nullable', 'string', 'max:4000'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        foreach (['images'] as $fileKey) {
            unset($data[$fileKey]);
        }

        if (isset($data['class_level']) && ! isset($data['class_level_id'])) {
            $data['class_level_id'] = ClassLevel::query()->firstOrCreate(['name' => $data['class_level']])->id;
        }

        if (isset($data['subject']) && ! isset($data['subject_id'])) {
            $name = $data['subject'];
            $data['subject_id'] = Subject::query()->firstOrCreate(
                ['name' => $name],
                ['slug' => Str::slug($name)]
            )->id;
        }

        if (isset($data['school']) && ! isset($data['school_id'])) {
            $name = $data['school'];
            $data['school_id'] = School::query()->firstOrCreate(
                ['name' => $name],
                ['slug' => Str::slug($name)]
            )->id;
        }

        $data['listing_mode'] = strtolower((string) $data['listing_mode']);
        $data['quantity'] ??= 1;

        if (! isset($data['price_kobo']) && $listing !== null) {
            $data['price_kobo'] = $listing->price_kobo;
        }

        return $data;
    }

    private function storeImages(Request $request, Listing $listing): void
    {
        if (! $request->hasFile('images')) {
            return;
        }

        foreach ($request->file('images') as $index => $file) {
            $path = $file->store('listings/'.$listing->uuid, 'public');

            $listing->images()->create([
                'path' => $path,
                'sort_order' => $listing->images()->count() + $index,
            ]);
        }
    }

    private function authorizeOwner(Request $request, Listing $listing): void
    {
        abort_unless(
            $listing->seller_id === $request->user()->id || $request->user()->is_admin,
            403,
            'You cannot manage this listing.'
        );
    }

    /**
     * @param  Builder<Listing>  $query
     */
    private function applySort(mixed $query, string $sort): void
    {
        match ($sort) {
            'price_asc' => $query->orderBy('price_kobo'),
            'price_desc' => $query->orderByDesc('price_kobo'),
            'oldest' => $query->orderBy('created_at'),
            'popular' => $query->orderByDesc('reviews_count'),
            default => $query->orderByDesc('created_at'),
        };
    }
}
