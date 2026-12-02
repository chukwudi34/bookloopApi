<?php

namespace App\Services\Paystack;

use RuntimeException;

class PaystackException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, public array $context = [])
    {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('Paystack is not configured. Set PAYSTACK_SECRET_KEY before accepting payments.');
    }
}
