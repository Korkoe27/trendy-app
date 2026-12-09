<?php

return [
    /*
    | Order text messages to customers. "none" sends nothing, "log" writes them to the log (local),
    | "arkesel" sends them through Arkesel. The Hubtel SMS used for PIN resets is separate.
    */
    'driver' => env('SMS_DRIVER', 'none'),

    // Alphanumeric sender id: at most 11 characters, registered with Arkesel.
    'sender' => env('SMS_SENDER', 'Trendy'),

    // Numbers without a country code are taken to be in this one.
    'default_country_code' => env('SMS_COUNTRY_CODE', '233'),

    'arkesel' => [
        'api_key' => env('ARKESEL_API_KEY'),
        'base_url' => env('ARKESEL_BASE_URL', 'https://sms.arkesel.com'),
    ],
];
