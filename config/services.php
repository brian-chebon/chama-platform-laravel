<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    // SMS (SPEC §11): `log` in development, `array` in tests, `africastalking` in production.
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
    ],

    // M-Pesa (SPEC §10). `fake` never calls Safaricom: tests use it, and the demo with MPESA_FAKE_COMPLETE_AFTER set so
    // every prompt is "paid" a few seconds later. `daraja` calls the sandbox or production per MPESA_ENV.
    // The consumer key, secret, shortcode and passkey here are the platform's sandbox test app, used only when a group
    // has no M-Pesa settings of its own and MPESA_ENV=sandbox. Each group's real paybill lives in mpesa_settings.
    // The Android app, for join links (app SPEC §3.11): /.well-known/assetlinks.json names these packages and the
    // SHA-256 of their signing certificate (Play Console → App integrity), comma-separated. The store link is shown on
    // the join page to people without the app.
    'android' => [
        'packages' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('ANDROID_APP_PACKAGES', 'io.github.brianchebon.chama_ledger'))))),
        'sha256' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('ANDROID_APP_SHA256', ''))))),
        'store_url' => env('ANDROID_APP_STORE_URL'),
    ],

    // Push to the app (SPEC §11): fcm, log or array. The key file stays outside the repository.
    'push' => [
        'driver' => env('PUSH_DRIVER', 'log'),
        'credentials' => env('FCM_CREDENTIALS', ''),
    ],

    'mpesa' => [
        'driver' => env('MPESA_DRIVER', 'fake'),
        'env' => env('MPESA_ENV', 'sandbox'),
        'consumer_key' => env('MPESA_CONSUMER_KEY'),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET'),
        'shortcode' => env('MPESA_SHORTCODE'),
        'passkey' => env('MPESA_PASSKEY'),
        // Public HTTPS base for callbacks (a tunnel locally); APP_URL when empty.
        'callback_base_url' => env('MPESA_CALLBACK_BASE_URL'),
        // The secret path segment of the callback URL: at least 32 random characters, or callbacks are refused.
        'callback_secret' => env('MPESA_CALLBACK_SECRET', ''),
        // Optional allowlist of Safaricom's callback IPs, comma-separated. Empty allows any (the secret still applies).
        'callback_ips' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('MPESA_CALLBACK_IPS', ''))))),
        // Seconds after a prompt before its status is queried if no callback has come.
        'query_after' => (int) env('MPESA_QUERY_AFTER', 90),
        'fake_complete_after' => env('MPESA_FAKE_COMPLETE_AFTER'),
        // Outside production only: the slug of the group that C2B payments to an unknown shortcode go to, since sandbox
        // groups share the platform's test shortcode (C2bGroupLocator).
        'c2b_group' => env('MPESA_C2B_GROUP'),
    ],

    // Username `sandbox` sends through the Africa's Talking sandbox (its simulator shows the texts).
    'africastalking' => [
        'username' => env('AFRICASTALKING_USERNAME', 'sandbox'),
        'api_key' => env('AFRICASTALKING_API_KEY', ''),
        'from' => env('AFRICASTALKING_FROM'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
