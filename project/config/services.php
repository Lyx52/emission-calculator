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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    // Latvian intercity and regional bus timetable, published by Autotransporta direkcija (CC0)
    'gtfs' => [
        'url' => env('GTFS_URL', 'https://www.atd.lv/sites/default/files/GTFS/gtfs-latvia-lv.zip'),
    ],

    'google' => [
        'maps' => [
            'public_key' => env('GOOGLE_MAPS_API_PUBLIC_KEY'),
            'key' => env('GOOGLE_MAPS_API_KEY'),
            'url' => env('GOOGLE_MAPS_API_URL') ?: 'https://maps.googleapis.com',
            // How long each cached Directions leg is used, counted from when it was fetched
            'cache_days' => (int) (env('GOOGLE_DIRECTIONS_CACHE_DAYS') ?: 30),
        ]
    ],

];
