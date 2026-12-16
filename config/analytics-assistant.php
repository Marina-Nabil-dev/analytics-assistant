<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Laravel AI SDK Settings
    |--------------------------------------------------------------------------
    |
    | Configure the AI provider, model, and optional failover chain passed
    | through to Laravel AI SDK agents. Leave null to inherit host app defaults
    | from config/ai.php.
    |
    */
    'ai' => [
        'provider' => env('ANALYTICS_ASSISTANT_AI_PROVIDER', null),
        'model' => env('ANALYTICS_ASSISTANT_AI_MODEL', null),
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
