<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\NotificationResource;
use App\Models\NotificationPreference;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()
            ->notifications()
            ->when($request->boolean('unread_only'), fn ($q) => $q->whereNull('read_at'))
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::success([
            'items' => NotificationResource::collection($notifications->items())->resolve(),
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ], 'Notifications retrieved', 200, ApiResponse::metaFromPaginator($notifications));
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();

        return ApiResponse::success(
            ['unread_count' => $request->user()->unreadNotifications()->count()],
            'Notification marked as read'
        );
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return ApiResponse::success(['unread_count' => 0], 'All notifications marked as read');
    }

    public function preferences(Request $request): JsonResponse
    {
        $preferences = NotificationPreference::query()->firstOrCreate(['user_id' => $request->user()->id]);

        return ApiResponse::success($preferences->only([
            'messages', 'offers', 'orders', 'wishlist_matches', 'reuse_reminders',
        ]), 'Notification preferences retrieved');
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'messages' => ['sometimes', 'boolean'],
            'offers' => ['sometimes', 'boolean'],
            'orders' => ['sometimes', 'boolean'],
            'wishlist_matches' => ['sometimes', 'boolean'],
            'reuse_reminders' => ['sometimes', 'boolean'],
        ]);

        $preferences = NotificationPreference::query()->firstOrCreate(['user_id' => $request->user()->id]);
        $preferences->fill($data)->save();

        return ApiResponse::success($preferences->only([
            'messages', 'offers', 'orders', 'wishlist_matches', 'reuse_reminders',
        ]), 'Notification preferences updated');
    }
}
