<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(
            UserResource::make($request->user()->load(['school', 'children.school', 'children.classLevel', 'children.academicSession'])),
            'Profile retrieved'
        );
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'handle' => ['sometimes', 'string', 'max:60', 'unique:users,handle,'.$user->id, 'regex:/^@?[A-Za-z0-9_]+$/'],
            'school_id' => ['sometimes', 'nullable', 'integer', 'exists:schools,id'],
            'response_time_label' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);

        if (array_key_exists('handle', $data) && $data['handle'] !== null) {
            $data['handle'] = ltrim($data['handle'], '@');
        }

        $user->fill($data)->save();

        return ApiResponse::success(
            UserResource::make($user->fresh()->load(['school', 'children.classLevel'])),
            'Profile updated'
        );
    }

    public function avatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $path = $request->file('avatar')->store('avatars', 'public');
        $user->forceFill(['avatar_path' => $path])->save();

        return ApiResponse::success(['avatar_url' => url(Storage::disk('public')->url($path))], 'Avatar updated');
    }

    public function publicProfile(User $user): JsonResponse
    {
        return ApiResponse::success(
            UserResource::make($user->load(['school', 'reviewsReceived'])),
            'User retrieved'
        );
    }
}
