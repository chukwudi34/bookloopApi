<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Donation;
use App\Models\Exchange;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardController
{
    public function stats(): JsonResponse
    {
        return ApiResponse::success([
            'users' => User::query()->count(),
            'listings' => [
                'total' => Listing::query()->count(),
                'available' => Listing::query()->where('status', 'available')->count(),
                'sold' => Listing::query()->where('status', 'sold')->count(),
            ],
            'orders' => [
                'total' => Order::query()->count(),
                'paid' => Order::query()->whereIn('status', ['paid', 'processing', 'shipped', 'delivered'])->count(),
                'pending' => Order::query()->where('status', 'pending')->count(),
                'cancelled' => Order::query()->where('status', 'cancelled')->count(),
            ],
            'revenue_kobo' => (int) Payment::query()->where('status', 'success')->sum('amount_kobo'),
            'refunds' => [
                'pending' => Refund::query()->where('status', 'pending')->count(),
                'requested_kobo' => (int) Refund::query()->where('status', 'pending')->sum('amount_kobo'),
            ],
            'community' => [
                'exchanges' => Exchange::query()->count(),
                'donations' => Donation::query()->count(),
            ],
        ], 'Dashboard statistics retrieved');
    }

    public function reports(): JsonResponse
    {
        $daily = Payment::query()
            ->where('status', 'success')
            ->where('paid_at', '>=', now()->subDays(30))
            ->selectRaw('date(paid_at) as day, count(*) as payments, sum(amount_kobo) as amount_kobo')
            ->groupBy(DB::raw('date(paid_at)'))
            ->orderBy('day')
            ->get();

        $topSellers = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', ['paid', 'processing', 'shipped', 'delivered'])
            ->selectRaw('order_items.seller_id, count(*) as items, sum(order_items.subtotal_kobo) as gross_kobo')
            ->groupBy('order_items.seller_id')
            ->orderByDesc('gross_kobo')
            ->limit(10)
            ->get();

        return ApiResponse::success([
            'daily_payments' => $daily,
            'top_sellers' => $topSellers,
            'currency' => config('bookloop.currency'),
        ], 'Reports generated');
    }
}
