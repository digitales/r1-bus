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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tfl' => [
        'base_url' => env('TFL_BASE_URL', 'https://api.tfl.gov.uk'),
        'app_key' => env('TFL_APP_KEY'),
    ],

    // The Live Departure Board product on the Rail Data Marketplace. The address
    // is on the product's Specification tab and changes with its version.
    'national_rail' => [
        'base_url' => env('NATIONAL_RAIL_BASE_URL', 'https://api1.raildata.org.uk/1010-live-departure-board-dep1_2/LDBWS'),
        'key' => env('NATIONAL_RAIL_API_KEY'),
    ],

    'met_norway' => [
        'base_url' => env('MET_NORWAY_BASE_URL', 'https://api.met.no'),
    ],

    'openrouter' => [
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'anthropic/claude-haiku-5.5'),
    ],

];
