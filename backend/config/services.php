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

    // App registration for mail via Microsoft Graph (ADR 0019). The secret comes from GRAPH_CLIENT_SECRET_FILE in the container.
    'microsoft_graph' => [
        'tenant_id' => (string) env('GRAPH_TENANT_ID', ''),
        'client_id' => (string) env('GRAPH_CLIENT_ID', ''),
        'client_secret' => (string) env('GRAPH_CLIENT_SECRET', ''),
    ],

    // The old Node storefront's internal address for shop view models (ADR 0154); nginx serves /__shop-vm/ only there.
    'storefront' => [
        'url' => (string) env('SHOP_STOREFRONT_URL', 'http://hub-nginx:8082'),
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
