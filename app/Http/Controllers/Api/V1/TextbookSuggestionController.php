<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\TextbookSuggestion;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TextbookSuggestionController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'isbn' => ['nullable', 'string', 'max:40'],
            'subject' => ['nullable', 'string', 'max:80'],
            'class_level' => ['nullable', 'string', 'max:40'],
            'school' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $suggestion = TextbookSuggestion::query()->create([
            ...$data,
            'user_id' => $request->user()->id,
            'status' => 'pending',
        ]);

        return ApiResponse::success(
            ['id' => $suggestion->id, 'title' => $suggestion->title, 'status' => $suggestion->status],
            'Textbook suggestion submitted',
            201
        );
    }
}
