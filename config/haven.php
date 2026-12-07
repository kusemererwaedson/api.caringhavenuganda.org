<?php

return [
    'web_url' => env('WEB_URL', 'http://127.0.0.1:5173/app'),
    'cloudflare' => [
        'account_id' => env('R2_ACCOUNT_ID'),
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
    ],
    'counselling' => [
        // Shown to members straight after sign in / sign up. Stored in the
        // settings table under the "counselling_packages" key and edited from
        // Admin -> Counselling. Prices are in UGX: null means "price on
        // request" until an admin sets a real amount, 0 means free.
        // minutes = length of one session, compare_at_ugx = optional "was" price.
        'packages' => [
            ['name' => 'Single Session', 'sessions' => 1, 'minutes' => 50, 'price_ugx' => null, 'compare_at_ugx' => null, 'description' => 'One confidential session with a caring counsellor who will listen, pray, and walk with you.', 'active' => true],
            ['name' => '4-Session Journey', 'sessions' => 4, 'minutes' => 50, 'price_ugx' => null, 'compare_at_ugx' => null, 'description' => 'Four sessions of steady support for a difficult season, with follow-up between meetings.', 'active' => true],
            ['name' => '8-Session Journey', 'sessions' => 8, 'minutes' => 50, 'price_ugx' => null, 'compare_at_ugx' => null, 'description' => 'Eight sessions for deeper, ongoing care, restoration, and lasting change.', 'active' => true],
        ],
    ],
    'pesapal' => [
        'environment' => env('PESAPAL_ENV', 'sandbox'),
        'url' => env('PESAPAL_URL') ?: (strtolower(env('PESAPAL_ENV', 'sandbox')) === 'live'
            ? 'https://pay.pesapal.com/v3/api'
            : 'https://cybqa.pesapal.com/pesapalv3/api'),
        'key' => env('PESAPAL_CONSUMER_KEY'),
        'secret' => env('PESAPAL_CONSUMER_SECRET'),
        'ipn_id' => env('PESAPAL_IPN_ID'),
        'ipn_url' => env('PESAPAL_IPN_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/ipn'),
        'currency' => strtoupper(env('PESAPAL_CURRENCY', 'UGX')),
        'country_code' => strtoupper(env('PESAPAL_COUNTRY_CODE', 'UG')),
        'callback_url' => env('PESAPAL_CALLBACK_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/response-page'),
        'cancellation_url' => env('PESAPAL_CANCELLATION_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/payment/cancelled'),
        'counselling_callback_url' => env('PESAPAL_COUNSELLING_CALLBACK_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/response-page/counselling'),
        'counselling_cancellation_url' => env('PESAPAL_COUNSELLING_CANCELLATION_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/payment/cancelled/counselling'),
    ],
];
