<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ChildResource;
use App\Models\Child;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChildController
{
    private const RELATIONS = ['school', 'classLevel', 'academicSession'];

    public function index(Request $request): JsonResponse
    {
        $children = $request->user()->children()->with(self::RELATIONS)->get();

        return ApiResponse::success(ChildResource::collection($children), 'Children retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $child = $request->user()->children()->create($data);

        return ApiResponse::success(
            ChildResource::make($child->load(self::RELATIONS)),
            'Child profile added',
            201
        );
    }

    public function update(Request $request, Child $child): JsonResponse
    {
        $this->authorizeOwner($request, $child);

        $child->update($this->validated($request));

        return ApiResponse::success(
            ChildResource::make($child->fresh()->load(self::RELATIONS)),
            'Child profile updated'
        );
    }

    public function destroy(Request $request, Child $child): JsonResponse
    {
        $this->authorizeOwner($request, $child);

        $child->delete();

        return ApiResponse::success(null, 'Child profile removed');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'academic_session_id' => ['nullable', 'integer', 'exists:academic_sessions,id'],
        ]);
    }

    private function authorizeOwner(Request $request, Child $child): void
    {
        abort_unless($child->user_id === $request->user()->id, 403, 'You cannot manage this child profile.');
    }
}
