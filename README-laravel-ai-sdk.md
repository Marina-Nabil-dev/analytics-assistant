# Laravel AI SDK Integration (`bolbol/analytics-assistant`)

## What Changed
1. Added `"laravel/ai": "^1.0"` to `composer.json` so host Laravel applications automatically pull in the official Laravel AI SDK.
2. Added `Bolbol\AnalyticsAssistant\Agents\AnalyticsIntentAgent` implementing `Agent` and `HasStructuredOutput` to parse Arabic, Egyptian Arabic, English, and Arabizi questions into validated JSON intent objects.
3. Updated `Bolbol\AnalyticsAssistant\Services\QueryResolverEngine` to validate AI-parsed scopes, columns, operators, and time windows against your inspected schema before executing `->count()`.
4. Added `config/analytics-assistant.php` for configuring provider, model, failover providers, timeout, and intent/snapshot cache TTLs.
