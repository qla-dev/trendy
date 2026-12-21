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

    // Google / Apple sign-in for the eNalog mobile app. client_ids is the allow-list an incoming
    // token's `aud` must match; leave the envs empty in local dev to skip the audience check.
    'google' => [
        'client_ids' => array_values(array_unique(array_filter([
            ...array_map('trim', explode(',', (string) env('GOOGLE_CLIENT_IDS', ''))),
            trim((string) env('GOOGLE_WEB_CLIENT_ID', '')),
            trim((string) env('GOOGLE_IOS_CLIENT_ID', '')),
            trim((string) env('GOOGLE_ANDROID_CLIENT_ID', '')),
        ]))),
    ],

    'apple' => [
        'client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('APPLE_CLIENT_IDS', ''))
        ))),
        'sign_in_client_id' => env('APPLE_SIGN_IN_CLIENT_ID'),
        'sign_in_client_secret' => env('APPLE_SIGN_IN_CLIENT_SECRET'),
    ],

];
