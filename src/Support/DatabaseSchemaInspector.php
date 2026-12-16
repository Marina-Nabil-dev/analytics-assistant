<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class DatabaseSchemaInspector
{
    public function __construct(
        private readonly ModelScopeRelationInspector $modelInspector,
    ) {}

    /**
     * Inspects database tables, columns, and foreign keys and merges them with Eloquent model scopes/relations.
     *
     * @param array<string, mixed> $configuredTables
     * @return array<string, array<string, mixed>>
     */
    public function inspectAll(string $modelsDir, array $configuredTables = []): array
    {
        $byModel = $this->modelInspector->inspect($modelsDir, $configuredTables);

        $tableToModel = [];
        foreach ($byModel as $tbl => $info) {
            $tableToModel[(string) $tbl] = $info;
        }

        $ignoredTables = [
            'migrations',
            'password_reset_tokens',
            'password_resets',
            'sessions',
            'cache',
            'cache_locks',
            'jobs',
            'job_batches',
            'failed_jobs',
            'personal_access_tokens',
            (string) config('analytics-assistant.snapshot_table', 'analytics_question_snapshots'),
        ];

        $result = $tableToModel;

        try {
            $dbTables = Schema::getTables();
            foreach ($dbTables as $dbTable) {
                $name = is_array($dbTable)
                    ? (string) ($dbTable['name'] ?? '')
                    : (string) ($dbTable->name ?? '');

                if ($name === '' || in_array(strtolower($name), array_map('strtolower', $ignoredTables), true)) {
                    continue;
                }

                $columns = [];
                try {
                    foreach (Schema::getColumns($name) as $col) {
                        $colName = is_array($col) ? (string) ($col['name'] ?? '') : (string) ($col->name ?? '');
                        if ($colName !== '') {
                            $columns[] = $colName;
                        }
                    }
                } catch (Throwable) {
                    $columns = [];
                }

                $foreignKeys = [];
                try {
                    foreach (Schema::getForeignKeys($name) as $fk) {
                        $fkArr = is_array($fk) ? $fk : (array) $fk;
                        $foreignKeys[] = [
                            'columns' => $fkArr['columns'] ?? [],
                            'foreign_table' => $fkArr['foreign_table'] ?? null,
                            'foreign_columns' => $fkArr['foreign_columns'] ?? [],
                        ];
                    }
                } catch (Throwable) {
                    $foreignKeys = [];
                }

                $dateColumn = $this->detectDateColumn($columns);
                $existing = $result[$name] ?? [];
                $mergedCols = array_values(array_unique(array_merge(
                    (array) ($existing['columns'] ?? []),
                    $columns
                )));

                $result[$name] = [
                    'model' => $existing['model'] ?? $this->guessModelClass($modelsDir, $name),
                    'table' => $name,
                    'date_column' => $existing['date_column'] ?? $dateColumn,
                    'columns' => $mergedCols,
                    'foreign_keys' => $foreignKeys,
                    'scopes' => $existing['scopes'] ?? [],
                    'relations' => $existing['relations'] ?? [],
                ];
            }
        } catch (Throwable) {
            // If DB inspection fails in an offline/unconfigured environment, keep model-inspected tables
        }

        return $result;
    }

    /**
     * @param array<int, string> $columns
     */
    private function detectDateColumn(array $columns): string
    {
        foreach (['created_at', 'published_at', 'updated_at'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        foreach ($columns as $col) {
            if (str_ends_with($col, '_at') || str_ends_with($col, '_date')) {
                return $col;
            }
        }

        return 'created_at';
    }

    private function guessModelClass(string $modelsDir, string $tableName): ?string
    {
        $studlySingular = Str::studly(Str::singular($tableName));
        $candidates = [
            'App\Models\' . $studlySingular,
            'App\' . $studlySingular,
        ];

        foreach ($candidates as $cls) {
            if (class_exists($cls) && is_subclass_of($cls, Model::class)) {
                return $cls;
            }
        }

        if (is_dir($modelsDir)) {
            $file = rtrim($modelsDir, '/\\') . DIRECTORY_SEPARATOR . $studlySingular . '.php';
            if (is_file($file)) {
                return 'App\Models\' . $studlySingular;
            }
        }

        return null;
    }
}
