<?php

namespace App\Services\Paystack;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaystackService
{
    /**
     * Paystack expects amounts in the currency subunit (kobo for NGN).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function initializeTransaction(array $payload): array
    {
        $response = $this->request('post', '/transaction/initialize', $payload);

        $data = $response['data'] ?? null;

        if (! is_array($data) || ! isset($data['authorization_url'], $data['reference'])) {
            throw new PaystackException('Paystack did not return an authorization URL.', $response);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyTransaction(string $reference): array
    {
        $response = $this->request('get', '/transaction/verify/'.rawurlencode($reference));

        $data = $response['data'] ?? null;

        if (! is_array($data)) {
            throw new PaystackException('Paystack returned an unexpected verification payload.', $response);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function refund(string $transactionReference, int $amountKobo, string $reason = ''): array
    {
        $response = $this->request('post', '/refund', [
            'transaction' => $transactionReference,
            'amount' => $amountKobo,
            'merchant_note' => $reason,
        ]);

        return $response['data'] ?? $response;
    }

    /**
     * Verify the x-paystack-signature header against the raw request body.
     */
    public function isValidWebhookSignature(string $rawBody, ?string $signature): bool
    {
        $secret = $this->webhookSecret();

        if ($secret === null || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature);
    }

    public function isConfigured(): bool
    {
        return filled($this->secretKey());
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $payload = []): array
    {
        $secret = $this->secretKey();

        if ($secret === null) {
            throw PaystackException::notConfigured();
        }

        $url = rtrim((string) config('bookloop.paystack.base_url'), '/').$path;

        try {
            /** @var Response $response */
            $response = Http::withToken($secret)
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->$method($url, $payload);
        } catch (ConnectionException $e) {
            Log::error('Paystack connection failed', ['path' => $path, 'error' => $e->getMessage()]);

            throw new PaystackException('Unable to reach Paystack. Please try again.', []);
        }

        if ($response->failed()) {
            Log::warning('Paystack request failed', [
                'path' => $path,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            $message = $response->json('message') ?: 'Paystack rejected the request.';

            throw new PaystackException($message, $response->json() ?? []);
        }

        return $response->json() ?? [];
    }

    private function secretKey(): ?string
    {
        $key = config('bookloop.paystack.secret_key');

        return filled($key) ? (string) $key : null;
    }

    private function webhookSecret(): ?string
    {
        $secret = config('bookloop.paystack.webhook_secret') ?? config('bookloop.paystack.secret_key');

        return filled($secret) ? (string) $secret : null;
    }
}
