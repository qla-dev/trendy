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

    'ai_order' => [
        'target_connection' => env('AI_ORDER_TARGET_CONNECTION', 'sqlsrv'),
    ],

    'work_order' => [
        'target_connection' => env('WORK_ORDER_TARGET_CONNECTION', 'work_order_target'),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Only accept tokens issued to an eNalog client.
    'google' => [
        // Same public Web application client as mobile/app.json (extra.googleAuth.webClientId).
        'web_client_id' => env('GOOGLE_WEB_CLIENT_ID', '235202093780-r4idgg7ejuoj6aklj3idc2aq7j690vq2.apps.googleusercontent.com'),
        'client_ids' => [
            '235202093780-feojgjgetngs3m2etu61i7pufkjf5k0c.apps.googleusercontent.com',
            '235202093780-r4idgg7ejuoj6aklj3idc2aq7j690vq2.apps.googleusercontent.com',
        ],
    ],

    'apple' => [
        'web_client_id' => env('APPLE_WEB_CLIENT_ID'),
        'web_redirect_uri' => env('APPLE_WEB_REDIRECT_URI', 'https://enalog.app/moj-profil'),
        'client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('APPLE_CLIENT_IDS', 'enalog.qla.dev'))
        ))),
        'sign_in_client_id' => env('APPLE_SIGN_IN_CLIENT_ID'),
        'sign_in_client_secret' => env('APPLE_SIGN_IN_CLIENT_SECRET'),
    ],

];
