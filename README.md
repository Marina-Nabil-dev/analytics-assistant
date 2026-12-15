# Bolbol Analytics Assistant

A generic Laravel analytics package designed around **a single question snapshot table**, **daily morning database count synchronization**, **table-prefixed filter metric keys**, **project-specific model scopes/relations**, and **AI-assisted keyword JSON generation**.

## Features

- **Single Table (`analytics_question_snapshots`)**: Stores one record per unique question (`question_hash`) with `count_today`, `count_7_days`, `count_30_days`, `scopes`, `filters`, `payload`, and `synced_at` — no extra tables required.
- **Daily Morning Count Sync Schedule**: Runs every morning (default `07:00` in `Africa/Cairo` timezone) to recalculate `count_today`, `count_7_days`, and `count_30_days` directly from database counts and update each question record.
- **Question Snapshot Service (`QuestionSnapshotService`)**: Resolves new and repeated questions in one query, caches responses, and persists/updates the single question record automatically.
- **Table-Prefixed Filter Metric Keys (`MetricKeyBuilder`)**: Builds consistent metric keys starting with the database table name followed by sorted filter/scope tokens (for example: `ads_published_used`, `products_active`, `transactions_paid`).
- **Generic Project Scopes & Relations (`GenericQueryApplier`)**: Applies per-project Eloquent local scopes, relation filters (`whereHas`), column filters, and fixed constraints configured in `config/analytics-assistant.php`.
- **Model Scope/Relation Inspector & AI Keywords JSON Generator**: Scans project Eloquent models for local scopes, relations, and columns, and generates `keywords.json` via AI (with an automatic deterministic fallback when AI is disabled or unreachable).

## Steps to Install

### 1. Require the Package
Add the package path or repository to your Laravel application's `composer.json` and require it:

```bash
composer require bolbol/analytics-assistant
```

### 2. Publish Config & Migration
Run the install command to publish `config/analytics-assistant.php` and the single `analytics_question_snapshots` migration:

```bash
php artisan analytics-assistant:install
```

### 3. Run Migrations
Create the `analytics_question_snapshots` table:

```bash
php artisan migrate
```

### 4. Configure Tables, Scopes, and Relations
Edit `config/analytics-assistant.php` to map your project tables, models, scopes, and relations:

```php
'tables' => [
    'ads' => [
        'model' => \App\Models\Ad::class,
        'date_column' => 'created_at',
        'scopes' => [
            'published' => null,
            'used' => null,
        ],
        'relations' => [
            'dealer' => [
                'relation' => 'dealer',
                'column' => 'status',
            ],
        ],
    ],
],
```

### 5. Generate `keywords.json`
Inspect your project models and generate `keywords.json` (uses AI when `ANALYTICS_ASSISTANT_AI_ENABLED=true` and an API key is configured, or falls back automatically):

```bash
php artisan analytics-assistant:generate-keywords
```

### 6. Enable Laravel Scheduler
Ensure the Laravel cron scheduler is running on your server:

```bash
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

You can also test the morning sync manually at any time:

```bash
php artisan analytics-assistant:sync-morning-counts
```
