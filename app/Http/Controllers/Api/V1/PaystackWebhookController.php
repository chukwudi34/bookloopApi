<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Payment;
use App\Models\PaystackWebhookEvent;
use App\Services\Checkout\CheckoutService;
use App\Services\Paystack\PaystackException;
use App\Services\Paystack\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaystackWebhookController
{
    public function __construct(
        private readonly PaystackService $paystack,
        private readonly CheckoutService $checkout,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('x-paystack-signature');

        if (! $this->paystack->isValidWebhookSignature($rawBody, $signature)) {
            Log::warning('Rejected Paystack webhook with invalid signature', ['ip' => $request->ip()]);

            return response()->json(['success' => false, 'message' => 'Invalid signature'], 401);
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($rawBody, true) ?: [];
        $event = (string) ($payload['event'] ?? 'unknown');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $eventKey = $event.':'.($data['id'] ?? $data['reference'] ?? hash('sha256', $rawBody));

        $record = PaystackWebhookEvent::query()->firstOrCreate(
            ['event_key' => $eventKey],
            ['event' => $event, 'payload' => $payload, 'status' => 'received']
        );

        if (! $record->wasRecentlyCreated && $record->status === 'processed') {
            return response()->json(['success' => true, 'message' => 'Already processed']);
        }

        try {
            DB::transaction(function () use ($event, $data, $record): void {
                match ($event) {
                    'charge.success' => $this->handleChargeSuccess($data),
                    'refund.processed' => $this->handleRefundProcessed($data),
                    default => null,
                };

                $record->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            });
        } catch (PaystackException $e) {
            $record->forceFill(['status' => 'failed', 'error' => $e->getMessage()])->save();

            Log::error('Paystack webhook processing failed', ['event' => $event, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Processing failed'], 500);
        }

        return response()->json(['success' => true, 'message' => 'Webhook processed']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleChargeSuccess(array $data): void
    {
        $reference = $data['reference'] ?? null;

        if (! is_string($reference) || $reference === '') {
            return;
        }

        $payment = Payment::query()->where('reference', $reference)->first();

        if ($payment === null) {
            Log::warning('Paystack webhook for unknown payment reference', ['reference' => $reference]);

            return;
        }

        if ($payment->isSuccessful()) {
            return;
        }

        // Never trust the webhook payload alone: confirm with the Paystack API.
        $transaction = $this->paystack->verifyTransaction($reference);

        if (($transaction['status'] ?? null) !== 'success') {
            return;
        }

        if ((int) ($transaction['amount'] ?? 0) !== $payment->amount_kobo) {
            Log::warning('Paystack webhook amount mismatch', [
                'reference' => $reference,
                'expected' => $payment->amount_kobo,
                'received' => $transaction['amount'] ?? null,
            ]);

            return;
        }

        $payment->forceFill([
            'channel' => $transaction['channel'] ?? null,
            'provider_reference' => $transaction['reference'] ?? $payment->provider_reference,
            'gateway_response' => $transaction,
        ])->save();

        $this->checkout->markOrderPaid($payment->order, $payment);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleRefundProcessed(array $data): void
    {
        $reference = $data['transaction_reference'] ?? $data['transaction']['reference'] ?? null;

        if (! is_string($reference)) {
            return;
        }

        $payment = Payment::query()->where('reference', $reference)->first();

        if ($payment === null) {
            return;
        }

        $payment->forceFill(['status' => 'refunded'])->save();

        $payment->order?->forceFill(['status' => 'refunded'])->save();
    }
}
