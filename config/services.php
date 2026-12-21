<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'consultation_gateway' => [
        'driver' => env('PAYMENT_GATEWAY', 'razorpay'),
        'mock_enabled' => env('MOCK_PAYMENT_ENABLED', false),
        'mock_database' => env('MOCK_PAYMENT_DATABASE'),
    ],

    'razorpay' => [
        'key' => env('RAZORPAY_KEY'),
        'secret' => env('RAZORPAY_SECRET'),
        // Webhook secret is server-only. Leave empty until the Razorpay dashboard
        // webhook is registered for final production activation.
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],
    'currency' => [
        'api_url' => env('CURRENCY_API_URL', 'https://api.exchangerate-api.com/v4/latest/INR'),
        'cache_duration' => env('CURRENCY_CACHE_DURATION', 3600),
    ],

];
