<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\BooklistResource;
use App\Http\Resources\SchoolResource;
use App\Models\School;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchoolController
{
    public function index(Request $request): JsonResponse
    {
        $schools = School::query()
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->orderBy('name')
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(SchoolResource::collection($schools), 'Schools retrieved');
    }

    public function show(School $school): JsonResponse
    {
        $school->load(['booklists.classLevel', 'booklists.academicSession']);

        return ApiResponse::success([
            'school' => SchoolResource::make($school),
            'booklists' => BooklistResource::collection($school->booklists),
        ], 'School retrieved');
    }
}
