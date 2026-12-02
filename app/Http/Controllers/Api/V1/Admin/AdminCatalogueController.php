<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Resources\TextbookResource;
use App\Http\Resources\TextbookSuggestionResource;
use App\Models\AcademicSession;
use App\Models\ClassLevel;
use App\Models\Subject;
use App\Models\Textbook;
use App\Models\TextbookSuggestion;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminCatalogueController
{
    public function storeClassLevel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'unique:class_levels,name'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $classLevel = ClassLevel::query()->create($data);

        return ApiResponse::success($classLevel, 'Class level created', 201);
    }

    public function storeSubject(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:subjects,name'],
        ]);

        $subject = Subject::query()->create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
        ]);

        return ApiResponse::success($subject, 'Subject created', 201);
    }

    public function storeSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'unique:academic_sessions,name'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        $session = AcademicSession::query()->create($data);

        return ApiResponse::success($session, 'Academic session created', 201);
    }

    public function storeTextbook(Request $request): JsonResponse
    {
        $textbook = Textbook::query()->create($this->validated($request));

        if ($request->hasFile('cover')) {
            $request->validate(['cover' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
            $path = $request->file('cover')->store('textbooks', 'public');
            $textbook->forceFill(['cover_path' => $path])->save();
        }

        return ApiResponse::success(
            TextbookResource::make($textbook->load(['subject', 'classLevel'])->loadCount('listings')),
            'Textbook created',
            201
        );
    }

    public function updateTextbook(Request $request, Textbook $textbook): JsonResponse
    {
        $textbook->update($this->validated($request, $textbook));

        return ApiResponse::success(
            TextbookResource::make($textbook->fresh()->load(['subject', 'classLevel'])),
            'Textbook updated'
        );
    }

    public function destroyTextbook(Textbook $textbook): JsonResponse
    {
        $textbook->delete();

        return ApiResponse::success(null, 'Textbook deleted');
    }

    public function suggestions(Request $request): JsonResponse
    {
        $suggestions = TextbookSuggestion::query()
            ->with('user')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(TextbookSuggestionResource::collection($suggestions), 'Suggestions retrieved');
    }

    public function reviewSuggestion(Request $request, TextbookSuggestion $textbookSuggestion): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['pending', 'approved', 'rejected'])],
        ]);

        $textbookSuggestion->update($data);

        return ApiResponse::success(
            TextbookSuggestionResource::make($textbookSuggestion->fresh()),
            'Suggestion updated'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Textbook $textbook = null): array
    {
        return $request->validate([
            'title' => [$textbook ? 'sometimes' : 'required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:200'],
            'publisher' => ['nullable', 'string', 'max:200'],
            'edition' => ['nullable', 'string', 'max:120'],
            'isbn' => ['nullable', 'string', 'max:40', 'unique:textbooks,isbn'.($textbook ? ','.$textbook->id : '')],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'new_price_kobo' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:4000'],
        ]);
    }
}
