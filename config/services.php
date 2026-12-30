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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'aopod_agent' => [
        'url' => env('AOPOD_AGENT_URL', 'http://127.0.0.1:8989'),
    ],

    'smartemr' => [
        'enabled' => (bool) env('SMART_EMR_ENABLED', true),
        'url' => env('SMART_EMR_URL', 'http://sr10.moph.go.th/api/smartemr'),
        'api_key' => env('SMART_EMR_API_KEY', ''),
        'send_logs' => (bool) env('SMART_EMR_SEND_LOGS', false),
        'connect_timeout' => (float) env('SMART_EMR_CONNECT_TIMEOUT', 2.0),
        'timeout' => (float) env('SMART_EMR_TIMEOUT', 3.5),
    ],

];
