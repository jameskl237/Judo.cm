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

    // Agrégateur Mobile Money : « simulated » tant que la fédération ne l'a pas choisi.
    'payments' => [
        'gateway' => env('PAYMENT_GATEWAY', 'simulated'),
    ],

    // Serveur qui reçoit les caméras (mediamtx.yml). Adresses vides : déduites de la page ouverte.
    'video' => [
        'provider' => env('VIDEO_PROVIDER', 'mediamtx'),
        'secret' => env('VIDEO_SECRET'),
        'host' => env('VIDEO_HOST'),
        'hls_url' => env('VIDEO_HLS_URL'),
        'webrtc_url' => env('VIDEO_WEBRTC_URL'),
        'api_url' => env('VIDEO_API_URL', 'http://127.0.0.1:9997'),
        'playback_url' => env('VIDEO_PLAYBACK_URL', 'http://127.0.0.1:9996'),
    ],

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

];
