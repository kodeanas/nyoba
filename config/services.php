<?php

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

    /*
    | Midtrans Snap (pembayaran pesanan store via QRIS). Kunci ada di dashboard Midtrans: Settings → Access Keys.
    | Sandbox dan Production punya kunci berbeda. signature_key = "Signature Secret Key" (cek keaslian
    | notifikasi); kosongkan bila dashboard tidak memisahkannya dari Server Key.
    */
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'signature_key' => env('MIDTRANS_SIGNATURE_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    ],

    'tripay' => [
        'merchant_code' => env('TRIPAY_MERCHANT_CODE'),
        'api_key' => env('TRIPAY_API_KEY'),
        'private_key' => env('TRIPAY_PRIVATE_KEY'),
        'is_production' => (bool) env('TRIPAY_IS_PRODUCTION', false),
        'customer_email_domain' => env('TRIPAY_CUSTOMER_EMAIL_DOMAIN', 'player.evertalemc.id'),
    ],

    /*
    | Secret plugin server utama (EvertaleMC) → /api/webbridge/*, dipakai selama secret di panel admin (Status Server) masih kosong.
    | Server lain membuat secret-nya di panel. Masing-masing harus sama persis dengan `secret` di config.yml plugin-nya.
    | secret: EvertaleWebStatistic (status, ekonomi, sinkron pemain). store_secret: plugin pengiriman pesanan (/deliveries/*).
    */
    'webbridge' => [
        'secret' => env('WEBBRIDGE_SECRET'),
        'store_secret' => env('WEBBRIDGE_STORE_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
