<?php

declare(strict_types=1);

return [
    'timezone' => 'Africa/Cairo',

    'cache_ttl_seconds' => 3600,

    'keywords_path' => storage_path('app/analytics-assistant/keywords.json'),

    'ai' => [
        'enabled' => env('ANALYTICS_ASSISTANT_AI_ENABLED', false),
        'driver' => env('ANALYTICS_ASSISTANT_AI_DRIVER', 'openai'),
        'endpoint' => env('ANALYTICS_ASSISTANT_AI_ENDPOINT', 'https://api.openai.com/v1/chat/completions'),
        'api_key' => env('ANALYTICS_ASSISTANT_AI_API_KEY'),
        'model' => env('ANALYTICS_ASSISTANT_AI_MODEL', 'gpt-4o-mini'),
        'timeout' => 30,
    ],

    'morning_sync' => [
        'enabled' => true,
        'time' => '07:00',
        'timezone' => 'Africa/Cairo',
        'lock_seconds' => 300,
    ],

    'models_directory' => app_path('Models'),

    // Per-project generic configuration for tables, scopes, relations, and fixed constraints
    'tables' => [
        // Example:
        // 'ads' => [
        //     'model' => \App\Models\Ad::class,
        //     'date_column' => 'created_at',
        //     'scopes' => [
        //         'published' => null,
        //         'used' => null,
        //     ],
        //     'relations' => [
        //         'dealer' => [
        //             'relation' => 'dealer',
        //             'column' => 'status',
        //         ],
        //     ],
        //     'extra_wheres' => [],
        // ],
    ],
];
