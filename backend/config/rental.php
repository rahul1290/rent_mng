<?php

return [
    'currency_symbol' => env('RENTAL_CURRENCY_SYMBOL', '₹'),
    'private_disk' => env('PRIVATE_FILESYSTEM_DRIVER', 'private'),
    'high_consumption_multiplier' => 2.5,
    'high_consumption_fallback_units' => 500,
    'whatsapp_driver' => env('WHATSAPP_DRIVER', 'click_to_chat'),
    'whatsapp_cloud' => [
        'enabled' => env('WHATSAPP_CLOUD_ENABLED', false),
        'phone_number_id' => env('WHATSAPP_CLOUD_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_CLOUD_ACCESS_TOKEN'),
        'api_version' => env('WHATSAPP_CLOUD_API_VERSION', 'v18.0'),
    ],
];
