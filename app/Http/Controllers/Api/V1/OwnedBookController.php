<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\OwnedBookResource;
use App\Models\OwnedBook;
use App\Models\Textbook;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OwnedBookController
{
    public function index(Request $request): JsonResponse
    {
        $books = $request->user()->ownedBooks()
            ->with(['classLevel', 'textbook.subject', 'listing'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(OwnedBookResource::collection($books), 'My Books retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'textbook_id' => ['nullable', 'integer', 'exists:textbooks,id'],
            'title' => ['required_without:textbook_id', 'string', 'max:200'],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
        ]);

        $textbook = isset($data['textbook_id']) ? Textbook::query()->find($data['textbook_id']) : null;

        $book = $request->user()->ownedBooks()->create([
            'textbook_id' => $textbook?->id,
            'title' => $data['title'] ?? $textbook?->title,
            'cover_path' => $textbook?->cover_path,
            'class_level_id' => $data['class_level_id'] ?? $textbook?->class_level_id,
            'status' => 'active',
            'acquired_at' => now(),
        ]);

        return ApiResponse::success(
            OwnedBookResource::make($book->load(['classLevel', 'textbook'])),
            'Book added to My Books',
            201
        );
    }

    public function update(Request $request, OwnedBook $ownedBook): JsonResponse
    {
        $this->authorizeOwner($request, $ownedBook);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'ready_to_reuse', 'listed', 'sold', 'donated'])],
        ]);

        $ownedBook->update($data);

        return ApiResponse::success(
            OwnedBookResource::make($ownedBook->fresh()->load(['classLevel', 'textbook', 'listing'])),
            'Book updated'
        );
    }

    public function readyForReuse(Request $request, OwnedBook $ownedBook): JsonResponse
    {
        $this->authorizeOwner($request, $ownedBook);

        $ownedBook->forceFill(['status' => 'ready_to_reuse'])->save();

        return ApiResponse::success(
            OwnedBookResource::make($ownedBook->load(['classLevel', 'textbook'])),
            'Book marked ready for reuse'
        );
    }

    public function listForSale(Request $request, OwnedBook $ownedBook): JsonResponse
    {
        $this->authorizeOwner($request, $ownedBook);

        $data = $request->validate([
            'price_kobo' => ['required', 'integer', 'min:0'],
            'condition' => ['required', 'string', Rule::in(['New', 'Like New', 'Good', 'Fair', 'Used'])],
            'condition_detail' => ['nullable', 'string', 'max:120'],
            'listing_mode' => ['nullable', 'string', Rule::in(['sale', 'exchange', 'donate'])],
            'description' => ['nullable', 'string', 'max:4000'],
        ]);

        $listing = $request->user()->listings()->create([
            'textbook_id' => $ownedBook->textbook_id,
            'title' => $ownedBook->title,
            'class_level_id' => $ownedBook->class_level_id,
            'price_kobo' => $data['price_kobo'],
            'original_price_kobo' => $ownedBook->textbook?->new_price_kobo ?? 0,
            'condition' => $data['condition'],
            'condition_detail' => $data['condition_detail'] ?? null,
            'listing_mode' => $data['listing_mode'] ?? 'sale',
            'description' => $data['description'] ?? null,
            'quantity' => 1,
            'status' => 'available',
        ]);

        if ($ownedBook->cover_path) {
            $listing->images()->create(['path' => $ownedBook->cover_path, 'sort_order' => 0]);
        }

        $ownedBook->forceFill(['status' => 'listed', 'listing_id' => $listing->id])->save();

        return ApiResponse::success(
            OwnedBookResource::make($ownedBook->fresh()->load(['classLevel', 'textbook', 'listing'])),
            'Book listed for sale',
            201
        );
    }

    private function authorizeOwner(Request $request, OwnedBook $ownedBook): void
    {
        abort_unless($ownedBook->user_id === $request->user()->id, 403, 'You cannot manage this book.');
    }
}
