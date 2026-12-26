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
        'driver' => env('PAYMENT_GATEWAY', 'cashfree'),
        'mock_enabled' => env('MOCK_PAYMENT_ENABLED', false),
        'mock_database' => env('MOCK_PAYMENT_DATABASE'),
    ],

    'cashfree' => [
        'env' => env('CASHFREE_ENV', 'sandbox'),
        'app_id' => env('CASHFREE_APP_ID'),
        'secret_key' => env('CASHFREE_SECRET_KEY'),
        'api_version' => env('CASHFREE_API_VERSION', '2025-01-01'),
    ],

    'razorpay' => [
        'key' => env('RAZORPAY_KEY'),
        'secret' => env('RAZORPAY_SECRET'),
        // Legacy webhook secret — retain until historical Razorpay orders are reconciled.
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],
    'currency' => [
        'api_url' => env('CURRENCY_API_URL', 'https://api.exchangerate-api.com/v4/latest/INR'),
        'cache_duration' => env('CURRENCY_CACHE_DURATION', 3600),
    ],

];
