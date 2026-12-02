<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Resources\SchoolResource;
use App\Models\School;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminSchoolController
{
    public function index(Request $request): JsonResponse
    {
        $schools = School::query()
            ->withCount('booklists')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))
            ->orderBy('name')
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(SchoolResource::collection($schools), 'Schools retrieved');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $school = School::query()->create([
            ...$data,
            'slug' => Str::slug($data['name']),
        ]);

        return ApiResponse::success(SchoolResource::make($school), 'School created', 201);
    }

    public function show(School $school): JsonResponse
    {
        return ApiResponse::success(
            SchoolResource::make($school->loadCount('booklists')),
            'School retrieved'
        );
    }

    public function update(Request $request, School $school): JsonResponse
    {
        $data = $this->validated($request, $school);

        $school->update([...$data, 'slug' => Str::slug($data['name'] ?? $school->name)]);

        return ApiResponse::success(SchoolResource::make($school->fresh()), 'School updated');
    }

    public function destroy(School $school): JsonResponse
    {
        $school->delete();

        return ApiResponse::success(null, 'School deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?School $school = null): array
    {
        return $request->validate([
            'name' => [$school ? 'sometimes' : 'required', 'string', 'max:160', 'unique:schools,name'.($school ? ','.$school->id : '')],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'],
        ]);
    }
}
