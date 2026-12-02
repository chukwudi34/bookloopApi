<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Marketplace currency
    |--------------------------------------------------------------------------
    |
    | All monetary values are stored and returned in integer minor units
    | (kobo for NGN). Never use floating point values for money.
    |
    */

    'currency' => env('BOOKLOOP_CURRENCY', 'NGN'),

    'currency_symbol' => '₦',

    /*
    |--------------------------------------------------------------------------
    | Delivery fees (kobo)
    |--------------------------------------------------------------------------
    */

    'delivery_fees_kobo' => [
        'school' => 50_000,
        'community' => 30_000,
        'home' => 100_000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Paystack
    |--------------------------------------------------------------------------
    |
    | Secret keys are only ever used server side. The webhook secret is the
    | secret key Paystack signs webhook payloads with.
    |
    */

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET', env('PAYSTACK_SECRET_KEY')),
        'callback_url' => env('PAYSTACK_CALLBACK_URL'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Frontend
    |--------------------------------------------------------------------------
    */

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    /*
    |--------------------------------------------------------------------------
    | Settlements
    |--------------------------------------------------------------------------
    |
    | Seller funds are held until the order is delivered plus the hold period.
    |
    */

    'settlement_hold_hours' => (int) env('BOOKLOOP_SETTLEMENT_HOLD_HOURS', 48),

    /*
    |--------------------------------------------------------------------------
    | Listing reservation window (hours)
    |--------------------------------------------------------------------------
    */

    'reservation_hours' => (int) env('BOOKLOOP_RESERVATION_HOURS', 24),

];
