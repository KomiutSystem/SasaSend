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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Advanta / QuickSMS gateway. Per-provider credentials live on the Provider
    // model; only the base domain is global config.
    'advanta' => [
        'base_url' => env('ADVANTA_SMS_BASE_URL', 'https://quicksms.advantasms.com'),
    ],

    // Safaricom Daraja (M-Pesa) STK Push. Platform-level credentials: tenants
    // pay invoices into the platform's till. Safe defaults keep tests running
    // without real credentials (Http is faked in tests).
    'mpesa' => [
        'env'             => env('MPESA_ENV', 'sandbox'), // sandbox | production
        'consumer_key'    => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        'shortcode'       => env('MPESA_SHORTCODE'),
        'passkey'         => env('MPESA_PASSKEY'),
        'callback_url'    => env('MPESA_CALLBACK_URL'),

        // CustomerPayBillOnline (paybill) | CustomerBuyGoodsOnline (till
        // under a store/HO shortcode — PartyB is then the receiving till).
        'transaction_type' => env('MPESA_TRANSACTION_TYPE', 'CustomerPayBillOnline'),

        // C2B (customers paying branch tills). All tills sit under one store
        // shortcode; defaults to the STK shortcode when unset.
        'c2b_shortcode'        => env('MPESA_C2B_SHORTCODE', env('MPESA_SHORTCODE')),
        'c2b_confirmation_url' => env('MPESA_C2B_CONFIRMATION_URL'),
        'c2b_validation_url'   => env('MPESA_C2B_VALIDATION_URL'),

        'sandbox_url'     => 'https://sandbox.safaricom.co.ke',
        'production_url'  => 'https://api.safaricom.co.ke',
    ],

];
