<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Order;
use App\Services\Orders\DeliveryCodeService;
use App\Services\Settlement\SettlementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SellerOrderController
{
    /**
     * Orders that contain at least one of the signed-in user's listings.
     */
    public function index(Request $request): JsonResponse
    {
        $sellerId = $request->user()->id;

        $orders = Order::query()
            ->whereHas('items', fn ($query) => $query->where('seller_id', $sellerId))
            ->with([
                'user:id,name,handle',
                'items' => fn ($query) => $query->where('seller_id', $sellerId),
            ])
            ->latest('id')
            ->limit(60)
            ->get();

        return ApiResponse::success(
            $orders->map(fn (Order $order) => $this->present($order, $sellerId)),
            'Seller orders retrieved'
        );
    }

    /**
     * Earnings summary built from the seller's settlements.
     */
    public function earnings(Request $request, SettlementService $settlements): JsonResponse
    {
        $balances = $settlements->balancesFor($request->user());

        return ApiResponse::success([
            ...$balances,
            'released_kobo' => $balances['available_kobo'] + $balances['paid_out_kobo'],
            'earned_kobo' => $balances['available_kobo'] + $balances['pending_kobo'] + $balances['paid_out_kobo'],
        ], 'Seller earnings retrieved');
    }

    /**
     * Re-send the handover code to the seller who asks for it.
     */
    public function resendCode(Request $request, Order $order, DeliveryCodeService $deliveryCodes): JsonResponse
    {
        $sellerId = $request->user()->id;

        abort_unless(
            $order->items()->where('seller_id', $sellerId)->exists(),
            403,
            'You cannot access this order.'
        );

        abort_if($order->delivered_at !== null, 422, 'This order has already been confirmed as received.');

        abort_if($order->delivery_code === null, 422, 'This order has no handover code yet.');

        if (! $deliveryCodes->resend($order->loadMissing('items.seller', 'user'))) {
            return ApiResponse::error('We could not send the handover code right now. Try again shortly.', 502);
        }

        return ApiResponse::success(
            ['delivery_code' => $order->delivery_code],
            'Handover code re-sent to your email.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Order $order, int $sellerId): array
    {
        $items = $order->items->map(fn ($item) => [
            'id' => $item->id,
            'title' => $item->title,
            'cover_image_url' => $item->cover_path
                ? url(Storage::disk('public')->url($item->cover_path))
                : null,
            'quantity' => $item->quantity,
            'unit_price_kobo' => $item->unit_price_kobo,
            'subtotal_kobo' => $item->subtotal_kobo,
            'settlement_status' => $item->settlement_status,
        ])->values();

        $settlementStatuses = $order->items->pluck('settlement_status')->unique();
        $payoutStatus = $settlementStatuses->contains('refunded')
            ? 'refunded'
            : ($settlementStatuses->isNotEmpty() && $settlementStatuses->every(fn ($status) => $status === 'released')
                ? 'released'
                : 'pending');

        return [
            'id' => $order->id,
            'reference' => $order->reference,
            'status' => $order->status,
            'payout_status' => $payoutStatus,
            'payout_amount_kobo' => $items->sum('subtotal_kobo'),
            'buyer' => [
                'id' => $order->user?->id,
                'name' => $order->user?->name,
                'handle' => $order->user?->handle,
            ],
            'items' => $items,
            'seller_subtotal_kobo' => $items->sum('subtotal_kobo'),
            'delivery_option' => $order->delivery_option,
            'delivery_address' => $order->delivery_address,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'delivered_at' => $order->delivered_at?->toIso8601String(),
            // Only the sellers of this order can read the handover code.
            'delivery_code' => $order->delivered_at ? null : $order->delivery_code,
            'can_resend_code' => $order->delivery_code !== null && $order->delivered_at === null,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
