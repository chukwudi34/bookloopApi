<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\BooklistResource;
use App\Models\Booklist;
use App\Models\Listing;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BooklistController
{
    public function index(Request $request): JsonResponse
    {
        $booklists = Booklist::query()
            ->with(['school', 'classLevel', 'academicSession'])
            ->when($request->filled('school_id'), fn ($q) => $q->where('school_id', $request->integer('school_id')))
            ->when($request->filled('class_level_id'), fn ($q) => $q->where('class_level_id', $request->integer('class_level_id')))
            ->when($request->filled('school'), fn ($q) => $q->whereHas('school', fn ($s) => $s->where('name', 'like', '%'.$request->string('school').'%')))
            ->when($request->filled('class_level'), fn ($q) => $q->whereHas('classLevel', fn ($s) => $s->where('name', $request->string('class_level'))))
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(BooklistResource::collection($booklists), 'Booklists retrieved');
    }

    public function show(Booklist $booklist): JsonResponse
    {
        $booklist->load(['school', 'classLevel', 'academicSession', 'items.textbook.subject', 'items.textbook.classLevel']);

        return ApiResponse::success(BooklistResource::make($booklist), 'Booklist retrieved');
    }

    public function availability(Request $request, Booklist $booklist): JsonResponse
    {
        $booklist->load('items.textbook');

        $ownedTextbookIds = $request->user()
            ?->ownedBooks()
            ->whereIn('textbook_id', $booklist->items->pluck('textbook_id'))
            ->pluck('textbook_id')
            ->all() ?? [];

        $items = $booklist->items->map(function ($item) use ($ownedTextbookIds): array {
            $available = Listing::query()
                ->available()
                ->where('textbook_id', $item->textbook_id)
                ->when($item->textbook?->class_level_id, fn (Builder $q) => $q->where('class_level_id', $item->textbook->class_level_id))
                ->count();

            return [
                'booklist_item_id' => $item->id,
                'textbook_id' => $item->textbook_id,
                'title' => $item->textbook?->title,
                'available_listings' => $available,
                'already_owned' => in_array($item->textbook_id, $ownedTextbookIds, true),
            ];
        });

        return ApiResponse::success([
            'booklist_id' => $booklist->id,
            'items' => $items,
            'total_required' => $booklist->items->where('is_required', true)->count(),
            'matched' => $items->where('available_listings', '>', 0)->count(),
        ], 'Booklist availability retrieved');
    }

    public function matches(Request $request, Booklist $booklist): JsonResponse
    {
        $booklist->load(['items.textbook.subject', 'items.textbook.classLevel', 'school', 'classLevel', 'academicSession']);

        $ownedTextbookIds = $request->user()
            ?->ownedBooks()
            ->pluck('textbook_id')
            ->all() ?? [];

        $textbookIds = $booklist->items->pluck('textbook_id');

        $cheapest = Listing::query()
            ->available()
            ->whereIn('textbook_id', $textbookIds)
            ->selectRaw('textbook_id, min(price_kobo) as price_kobo, min(uuid) as uuid')
            ->groupBy('textbook_id')
            ->get()
            ->keyBy('textbook_id');

        foreach ($booklist->items as $item) {
            $match = $cheapest->get($item->textbook_id);

            $item->setAttribute('matched_listing_uuid', $match?->uuid);
            $item->setAttribute('matched_price_kobo', $match?->price_kobo);
            $item->setAttribute('already_owned', in_array($item->textbook_id, $ownedTextbookIds, true));
        }

        return ApiResponse::success(BooklistResource::make($booklist), 'Booklist matched with marketplace listings');
    }
}
