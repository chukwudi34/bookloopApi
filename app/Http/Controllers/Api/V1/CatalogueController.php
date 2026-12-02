<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ListingResource;
use App\Http\Resources\TextbookResource;
use App\Models\AcademicSession;
use App\Models\ClassLevel;
use App\Models\Subject;
use App\Models\Textbook;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogueController
{
    public function classLevels(): JsonResponse
    {
        return ApiResponse::success(
            ClassLevel::query()->orderBy('sort_order')->get(['id', 'name', 'sort_order']),
            'Class levels retrieved'
        );
    }

    public function subjects(): JsonResponse
    {
        return ApiResponse::success(Subject::query()->orderBy('name')->get(['id', 'name', 'slug']), 'Subjects retrieved');
    }

    public function sessions(): JsonResponse
    {
        return ApiResponse::success(
            AcademicSession::query()->orderByDesc('is_current')->orderBy('name')->get(),
            'Academic sessions retrieved'
        );
    }

    public function textbooks(Request $request): JsonResponse
    {
        $textbooks = Textbook::query()
            ->with(['subject', 'classLevel'])
            ->withCount('listings')
            ->when($request->filled('class_level_id'), fn ($q) => $q->where('class_level_id', $request->integer('class_level_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->integer('subject_id')))
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(fn ($q) => $q
                    ->where('title', 'like', $term)
                    ->orWhere('author', 'like', $term)
                    ->orWhere('isbn', 'like', $term));
            })
            ->orderBy('title')
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(TextbookResource::collection($textbooks), 'Textbooks retrieved');
    }

    public function showTextbook(Textbook $textbook): JsonResponse
    {
        $textbook->load(['subject', 'classLevel'])->loadCount('listings');

        $listings = $textbook->listings()
            ->available()
            ->with(['images', 'seller', 'classLevel', 'subject', 'school'])
            ->orderByDesc('featured')
            ->orderBy('price_kobo')
            ->limit(20)
            ->get();

        return ApiResponse::success([
            'textbook' => TextbookResource::make($textbook),
            'listings' => ListingResource::collection($listings),
        ], 'Textbook retrieved');
    }

    public function byIsbn(string $isbn): JsonResponse
    {
        $textbook = Textbook::query()
            ->where('isbn', $isbn)
            ->with(['subject', 'classLevel'])
            ->first();

        if ($textbook === null) {
            return ApiResponse::error('No catalogue entry matches that ISBN.', 404);
        }

        return ApiResponse::success(TextbookResource::make($textbook), 'Textbook retrieved');
    }
}
