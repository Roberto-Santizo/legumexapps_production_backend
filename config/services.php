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

    'microsoft_graph' => [
        'tenant_id' => env('MICROSOFT_GRAPH_TENANT_ID'),
        'client_id' => env('MICROSOFT_GRAPH_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_GRAPH_CLIENT_SECRET'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'biometric' => [
        'url' => env('BIOMETRICO_URL'),
        'key' => env('BIOMETRICO_APP_KEY'),
        'new_url' => env('NEW_BIOMETRICO_URL'),
    ],

    'weekly_plan_task_assistant' => [
        'provider' => env('AI_ASSISTANT_PROVIDER', 'anthropic'),
        'model' => env('AI_ASSISTANT_MODEL'),
        'rate_limit' => (int) env('AI_ASSISTANT_RATE_LIMIT', 20),
        'max_range_days' => (int) env('AI_ASSISTANT_MAX_RANGE_DAYS', 31),
        'audio' => [
            'provider' => env('AI_ASSISTANT_AUDIO_PROVIDER', 'gemini'),
            'model' => env('AI_ASSISTANT_AUDIO_MODEL'),
            'voice' => env('AI_ASSISTANT_AUDIO_VOICE', 'Kore'),
            'timeout' => (int) env('AI_ASSISTANT_AUDIO_TIMEOUT', 120),
            'max_chars' => (int) env('AI_ASSISTANT_AUDIO_MAX_CHARS', 4000),
        ],
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    'daily_line_reports' => [
        'timezone' => 'America/Guatemala',
        'time' => '06:00',
    ],

    'daily_line_employees_report' => [
        'timezone' => 'America/Guatemala',
        'time' => '06:30',
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
