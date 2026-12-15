<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Support\Facades\Schema;

final class SafeSchemaInspector
{
    /** @var array<int, string> */
    private const IGNORED_TABLES = [
        'migrations',
        'failed_jobs',
        'jobs',
        'job_batches',
        'cache',
        'cache_locks',
        'sessions',
        'password_reset_tokens',
        'personal_access_tokens',
        'analytics_intents',
        'analytics_intent_examples',
        'analytics_intent_keywords',
        'analytics_period_phrases',
        'analytics_metric_aliases',
        'analytics_imports',
        'analytics_import_sheets',
        'analytics_import_columns',
        'analytics_import_rows',
        'analytics_conversations',
        'analytics_report_runs',
        'analytics_report_values',
        'analytics_metric_snapshots',
        'analytics_messages',
        'analytics_ai_usage',
    ];

    /** @var array<int, string> */
    private const SENSITIVE_COLUMN_PATTERNS = [
        'password',
        'secret',
        'token',
        'otp',
        'pin',
        'national_id',
        'ssn',
        'card',
        'iban',
        'remember_token',
    ];

    /**
     * @param array<int, string> $allowedTablesWhitelist
     * @return array<string, array<int, array{name: string, type: string}>>
     */
    public function inspect(array $allowedTablesWhitelist = []): array
    {
        $tables = Schema::getTableListing();
        $result = [];

        foreach ($tables as $table) {
            $shortName = str_contains($table, '.') ? explode('.', $table)[1] : $table;

            if (in_array($shortName, self::IGNORED_TABLES, true)) {
                continue;
            }

            if ($allowedTablesWhitelist !== [] && !in_array($shortName, $allowedTablesWhitelist, true)) {
                continue;
            }

            $columns = [];
            foreach (Schema::getColumns($shortName) as $col) {
                $colName = strtolower((string) $col['name']);
                if ($this->isSensitiveColumn($colName)) {
                    continue;
                }

                $columns[] = [
                    'name' => $col['name'],
                    'type' => $col['type_name'] ?? $col['type'] ?? 'unknown',
                ];
            }

            if ($columns !== []) {
                $result[$shortName] = $columns;
            }
        }

        return $result;
    }

    private function isSensitiveColumn(string $column): bool
    {
        foreach (self::SENSITIVE_COLUMN_PATTERNS as $pattern) {
            if (str_contains($column, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
