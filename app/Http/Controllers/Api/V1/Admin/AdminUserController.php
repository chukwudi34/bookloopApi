<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController
{
    public function index(Request $request): JsonResponse
    {
        $users = User::query()
            ->with('school')
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('role'), fn ($q) => $q->where('is_admin', $request->string('role')->toString() === 'admin'))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(UserResource::collection($users), 'Users retrieved');
    }

    public function show(User $user): JsonResponse
    {
        return ApiResponse::success(
            UserResource::make($user->load(['school', 'reviewsReceived'])),
            'User retrieved'
        );
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'is_admin' => ['sometimes', 'boolean'],
            'is_verified_seller' => ['sometimes', 'boolean'],
            'wallet_balance_kobo' => ['sometimes', 'integer', 'min:0'],
        ]);

        $user->fill($data)->save();

        AuditLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'admin.user.update',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'meta' => $data,
            'ip_address' => $request->ip(),
        ]);

        return ApiResponse::success(UserResource::make($user->fresh()->load('school')), 'User updated');
    }
}
