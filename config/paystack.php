<?php

return [
    /*
    | Paystack hosted checkout for online orders (mobile money). Keys come from the environment only.
    | config:cache writes these values to bootstrap/cache/config.php, so treat that file as secret.
    */
    'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    'public_key' => env('PAYSTACK_PUBLIC_KEY'),
    'secret_key' => env('PAYSTACK_SECRET_KEY'),
    // Optional: the webhook signing secret (whsec_...). Without it only the legacy header can be checked.
    'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
    'timeout' => (int) env('PAYSTACK_TIMEOUT', 20),
    'currency' => env('PAYSTACK_CURRENCY', 'GHS'),
];
