<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        $database = 'ok';

        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $database = 'unavailable';
        }

        $healthy = $database === 'ok';

        return response()->json([
            'success' => $healthy,
            'message' => $healthy ? 'BookLoop API is healthy' : 'BookLoop API is degraded',
            'data' => [
                'status' => $healthy ? 'ok' : 'degraded',
                'database' => $database,
                'payments_configured' => filled(config('bookloop.paystack.secret_key')),
                'timestamp' => now()->toIso8601String(),
            ],
        ], $healthy ? 200 : 503);
    }
}
