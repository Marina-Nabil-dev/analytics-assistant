<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI Intent Parser Driver
    |--------------------------------------------------------------------------
    |
    | Supported drivers:
    | - "auto": Uses Laravel AI SDK (laravel/ai) when installed (Laravel 12/13),
    |           and automatically falls back to the built-in Laravel Http
    |           structured-output driver on Laravel 11.
    | - "laravel-ai": Force Laravel AI SDK Agent driver.
    | - "http": Force built-in HTTP driver (works on Laravel 11, 12, 13).
    |
    */
    'ai' => [
        'driver' => env('ANALYTICS_ASSISTANT_AI_DRIVER', 'auto'),
        'provider' => env('ANALYTICS_ASSISTANT_AI_PROVIDER', 'gemini'),
        'model' => env('ANALYTICS_ASSISTANT_AI_MODEL', 'gemini-2.5-flash'),
        'api_key' => env('ANALYTICS_ASSISTANT_AI_API_KEY', env('GEMINI_API_KEY', env('OPENAI_API_KEY'))),
        'base_url' => env('ANALYTICS_ASSISTANT_AI_BASE_URL', null),
        'failover_providers' => array_filter(array_map(
            'trim',
            explode(',', (string) env('ANALYTICS_ASSISTANT_AI_FAILOVER', ''))
        )),
        'timeout' => (int) env('ANALYTICS_ASSISTANT_AI_TIMEOUT', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Snapshot & Intent Cache TTLs
    |--------------------------------------------------------------------------
    */
    'snapshot_ttl_minutes' => (int) env('ANALYTICS_ASSISTANT_SNAPSHOT_TTL', 10),
    'intent_cache_ttl_minutes' => (int) env('ANALYTICS_ASSISTANT_INTENT_TTL', 43200), // 30 days
    'manifest_max_tables' => (int) env('ANALYTICS_ASSISTANT_MAX_TABLES', 10),
];
