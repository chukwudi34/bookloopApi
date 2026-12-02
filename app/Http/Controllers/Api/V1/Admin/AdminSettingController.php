<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\PlatformSetting;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingController
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'settings' => PlatformSetting::query()->pluck('value', 'key'),
            'runtime' => [
                'currency' => config('bookloop.currency'),
                'delivery_fees_kobo' => config('bookloop.delivery_fees_kobo'),
                'settlement_hold_hours' => config('bookloop.settlement_hold_hours'),
                'reservation_hours' => config('bookloop.reservation_hours'),
                'payments_configured' => filled(config('bookloop.paystack.secret_key')),
            ],
        ], 'Settings retrieved');
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable'],
        ]);

        foreach ($data['settings'] as $key => $value) {
            PlatformSetting::put((string) $key, $value);
        }

        return ApiResponse::success(
            PlatformSetting::query()->pluck('value', 'key'),
            'Settings updated'
        );
    }
}
