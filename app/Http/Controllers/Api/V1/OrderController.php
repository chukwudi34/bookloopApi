<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Checkout\CheckoutService;
use App\Services\Settlement\SettlementService;
use App\Services\Orders\DeliveryCodeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderController
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly SettlementService $settlements,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $deliveryOption = $request->string('delivery_option', 'community')->toString();
        $discount = max(0, (int) $request->integer('discount_kobo', 0));

        return ApiResponse::success(
            $this->checkout->summary($request->user(), $deliveryOption, $discount),
            'Checkout summary calculated'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'delivery_option' => ['required', 'string', Rule::in(['school', 'community', 'home'])],
            'delivery_address' => ['required', 'string', 'max:255'],
            'payment_method' => ['nullable', 'string', Rule::in(['paystack', 'transfer', 'wallet'])],
            'discount_kobo' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = $this->checkout->createOrder($request->user(), $data);

        return ApiResponse::success(
            OrderResource::make($order->load('items.listing')),
            'Order created successfully',
            201
        );
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $request->user()->orders()
            ->with(['items.listing', 'latestPayment'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::paginated(OrderResource::collection($orders), 'Orders retrieved');
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOwner($request, $order);

        return ApiResponse::success(
            OrderResource::make($order->load(['items.listing', 'latestPayment', 'refunds'])),
            'Order retrieved'
        );
    }

    public function status(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOwner($request, $order);

        return ApiResponse::success([
            'reference' => $order->reference,
            'status' => $order->status,
            'paid' => $order->isPaid(),
            'cancellable' => $order->isCancellable(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ], 'Order status retrieved');
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOwner($request, $order);

        abort_unless($order->isCancellable(), 422, 'This order can no longer be cancelled.');

        DB::transaction(function () use ($order): void {
            $order->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ])->save();

            $this->settlements->markRefunded($order);
        });

        return ApiResponse::success(OrderResource::make($order->fresh()->load('items')), 'Order cancelled');
    }

    public function confirmDelivery(
        Request $request,
        Order $order,
        DeliveryCodeService $deliveryCodes,
    ): JsonResponse {
        $this->authorizeOwner($request, $order);

        abort_unless($order->isPaid(), 422, 'Only paid orders can be marked as delivered.');

        $data = $request->validate([
            'code' => ['required', 'string', 'digits:'.DeliveryCodeService::CODE_LENGTH],
        ]);

        if ($order->delivered_at !== null) {
            return ApiResponse::success(
                OrderResource::make($order->load('items')),
                'This order was already confirmed as received.'
            );
        }

        if (! $deliveryCodes->verify($order, $data['code'])) {
            return ApiResponse::error(
                'That handover code is incorrect. Ask the seller for the 4-digit code they received by email.',
                422
            );
        }

        $this->settlements->releaseForOrder($order->refresh());

        return ApiResponse::success(
            OrderResource::make($order->fresh()->load('items')),
            'Books received. The seller has been paid out.'
        );
    }

    private function authorizeOwner(Request $request, Order $order): void
    {
        abort_unless(
            $order->user_id === $request->user()->id || $request->user()->is_admin,
            403,
            'You cannot access this order.'
        );
    }
}
