<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Checkout\CheckoutService;
use App\Services\Paystack\PaystackException;
use App\Services\Paystack\PaystackService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController
{
    public function __construct(
        private readonly PaystackService $paystack,
        private readonly CheckoutService $checkout,
    ) {}

    public function initialize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:60'],
            'order_reference' => ['nullable', 'string', 'max:60'],
        ]);

        $order = $this->resolveOrder($request, $data);

        abort_if($order->isPaid(), 422, 'This order has already been paid.');
        abort_if($order->status === 'cancelled', 422, 'This order was cancelled.');

        $payment = $order->payments()->where('status', 'pending')->latest()->first();
        $reference = $payment?->reference
            ?? $this->checkout->generateReference().'-'.strtoupper(bin2hex(random_bytes(2)));

        try {
            $transaction = $this->paystack->initializeTransaction([
                'email' => $order->user->email,
                'amount' => $order->total_kobo,
                'currency' => $order->currency,
                'reference' => $reference,
                'callback_url' => config('bookloop.paystack.callback_url'),
                'metadata' => [
                    'order_id' => $order->id,
                    'order_reference' => $order->reference,
                    'user_id' => $order->user_id,
                ],
            ]);
        } catch (PaystackException $e) {
            return ApiResponse::error($e->getMessage(), 502, ['provider' => [$e->getMessage()]]);
        }

        $payment ??= $order->payments()->make([
            'user_id' => $order->user_id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => $order->total_kobo,
            'currency' => $order->currency,
            'status' => 'pending',
        ]);

        $payment->forceFill([
            'authorization_url' => $transaction['authorization_url'],
            'provider_reference' => $transaction['reference'] ?? $reference,
        ])->save();

        return ApiResponse::success([
            'payment' => PaymentResource::make($payment),
            'authorization_url' => $transaction['authorization_url'],
            'access_code' => $transaction['access_code'] ?? null,
            'reference' => $payment->reference,
            'amount_kobo' => $payment->amount_kobo,
            'currency' => $payment->currency,
        ], 'Payment initialised');
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:120'],
        ]);

        $payment = Payment::query()
            ->where('reference', $data['reference'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($payment->isSuccessful()) {
            return ApiResponse::success(
                OrderResource::make($payment->order->load('items')),
                'Payment already verified'
            );
        }

        try {
            $transaction = $this->paystack->verifyTransaction($payment->reference);
        } catch (PaystackException $e) {
            return ApiResponse::error($e->getMessage(), 502);
        }

        if (($transaction['status'] ?? null) !== 'success') {
            $payment->forceFill([
                'status' => 'failed',
                'gateway_response' => $transaction,
            ])->save();

            return ApiResponse::error('Payment was not successful.', 422);
        }

        if ((int) ($transaction['amount'] ?? 0) !== $payment->amount_kobo) {
            Log::warning('Paystack amount mismatch', [
                'payment' => $payment->reference,
                'expected' => $payment->amount_kobo,
                'received' => $transaction['amount'] ?? null,
            ]);

            return ApiResponse::error('Payment amount did not match the order total.', 422);
        }

        if (($transaction['currency'] ?? $payment->currency) !== $payment->currency) {
            return ApiResponse::error('Payment currency did not match the order currency.', 422);
        }

        DB::transaction(function () use ($payment, $transaction): void {
            $payment->forceFill([
                'channel' => $transaction['channel'] ?? null,
                'provider_reference' => $transaction['reference'] ?? $payment->provider_reference,
                'gateway_response' => $transaction,
            ])->save();

            $this->checkout->markOrderPaid($payment->order, $payment);
        });

        return ApiResponse::success(
            OrderResource::make($payment->order->fresh()->load(['items', 'latestPayment'])),
            'Payment verified successfully'
        );
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $request->user()->orders()
            ->with(['latestPayment'])
            ->whereHas('payments')
            ->latest()
            ->paginate((int) $request->integer('per_page', 20));

        $items = $orders->getCollection()->map(fn (Order $order) => [
            'order_reference' => $order->reference,
            'total_kobo' => $order->total_kobo,
            'order_status' => $order->status,
            'payment' => $order->latestPayment ? PaymentResource::make($order->latestPayment) : null,
        ])->all();

        return ApiResponse::success($items, 'Payment history retrieved', 200, ApiResponse::metaFromPaginator($orders));
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        abort_unless(
            $payment->user_id === $request->user()->id || $request->user()->is_admin,
            403,
            'You cannot access this payment.'
        );

        return ApiResponse::success(PaymentResource::make($payment), 'Payment retrieved');
    }

    public function refund(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 403, 'You cannot request this refund.');
        abort_unless($payment->isSuccessful(), 422, 'Only successful payments can be refunded.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'amount_kobo' => ['nullable', 'integer', 'min:1'],
        ]);

        $alreadyRequested = Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', ['pending', 'processing', 'processed'])
            ->exists();

        abort_if($alreadyRequested, 422, 'A refund for this payment is already in progress.');

        $refund = Refund::query()->create([
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'amount_kobo' => min((int) ($data['amount_kobo'] ?? $payment->amount_kobo), $payment->amount_kobo),
            'reason' => $data['reason'],
            'status' => 'pending',
            'requested_by' => $request->user()->id,
        ]);

        return ApiResponse::success($refund, 'Refund requested. An administrator will review it.', 201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveOrder(Request $request, array $data): Order
    {
        $query = Order::query()->where('user_id', $request->user()->id)->with('user');

        if (! empty($data['order_id'])) {
            return $query->findOrFail($data['order_id']);
        }

        $reference = $data['order_reference'] ?? $data['reference'] ?? null;

        abort_if($reference === null, 422, 'An order id or order reference is required.');

        return $query->where('reference', $reference)->firstOrFail();
    }
}
