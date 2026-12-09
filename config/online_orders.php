<?php

return [
    /*
    | Placeholder email domain for the Paystack payer. Customers have no email, so each payment is
    | sent as {phone}@{domain}. Confirm Paystack accepts the domain in test mode before go-live.
    */
    'email_domain' => env('ONLINE_ORDER_EMAIL_DOMAIN', 'customers.example.com'),

    // A payment not completed within this many minutes cancels the order (it never reaches the boards).
    'payment_window_minutes' => (int) env('ONLINE_ORDER_PAYMENT_WINDOW', 30),

    // Rate limits, counted when an order is placed.
    'limits' => [
        'phone_per_hour' => (int) env('ONLINE_ORDER_PHONE_PER_HOUR', 3),
        'phone_open' => (int) env('ONLINE_ORDER_PHONE_OPEN', 2),
        'device_per_hour' => (int) env('ONLINE_ORDER_DEVICE_PER_HOUR', 6),
        'ip_per_hour' => (int) env('ONLINE_ORDER_IP_PER_HOUR', 10),
    ],

    // Minimum seconds between opening the order page and submitting it (stops instant bots).
    'min_form_seconds' => (int) env('ONLINE_ORDER_MIN_FORM_SECONDS', 3),

    'max_lines' => 30,
];
