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
        private readonly ?ExternalCodeSymbolInspector $externalInspector = null,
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

        $result = [];
        foreach ($byModel as $tbl => $info) {
            $result[(string) $tbl] = is_array($info) ? $info : [];
        }

        $ignoredTables = array_map(
            static fn (string $t): string => strtolower(trim($t)),
            [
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
            ]
        );

        try {
            $dbTables = Schema::getTables();
            foreach ($dbTables as $dbTable) {
                $name = $this->extractName($dbTable);
                if ($name === '' || in_array(strtolower($name), $ignoredTables, true)) {
                    continue;
                }

                $columns = $this->inspectColumns($name);
                $foreignKeys = $this->inspectForeignKeys($name);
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
            // Keep model-inspected tables if DB schema inspection is unavailable
        }


        $extInspector = $this->externalInspector ?? new ExternalCodeSymbolInspector();
        $scanDirs = array_values(array_unique(array_filter([
            $modelsDir,
            function_exists('app_path') ? app_path('Models') : null,
            function_exists('app_path') ? app_path('Traits') : null,
            function_exists('app_path') ? app_path('Concerns') : null,
            function_exists('base_path') && is_dir(base_path('Modules')) ? base_path('Modules') : null,
        ])));
        $externalSymbols = $extInspector->scanDirectories($scanDirs);

        foreach ($result as $tbl => &$tblInfo) {
            if (!is_array($tblInfo)) {
                continue;
            }
            $mClass = (string) ($tblInfo['model'] ?? '');
            if ($mClass !== '' && class_exists($mClass)) {
                foreach (($externalSymbols['scopes'] ?? []) as $sName => $sMeta) {
                    $scopeMethod = 'scope' . Str::studly((string) $sName);
                    if (method_exists($mClass, $scopeMethod) && !isset($tblInfo['scopes'][$sName])) {
                        $tblInfo['scopes'][$sName] = $sMeta;
                    }
                }
                foreach (($externalSymbols['relations'] ?? []) as $rName => $rMeta) {
                    if (method_exists($mClass, (string) $rName) && !isset($tblInfo['relations'][$rName])) {
                        $tblInfo['relations'][$rName] = $rMeta;
                    }
                }
            }
        }
        unset($tblInfo);

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private function inspectColumns(string $tableName): array
    {
        $columns = [];
        try {
            foreach (Schema::getColumns($tableName) as $col) {
                $colName = $this->extractName($col);
                if ($colName !== '') {
                    $columns[] = $colName;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return array_values(array_unique($columns));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function inspectForeignKeys(string $tableName): array
    {
        $foreignKeys = [];
        try {
            foreach (Schema::getForeignKeys($tableName) as $fk) {
                $fkArr = is_array($fk) ? $fk : (array) $fk;
                $foreignKeys[] = [
                    'columns' => $fkArr['columns'] ?? [],
                    'foreign_table' => $fkArr['foreign_table'] ?? null,
                    'foreign_columns' => $fkArr['foreign_columns'] ?? [],
                ];
            }
        } catch (Throwable) {
            return [];
        }

        return $foreignKeys;
    }

    private function extractName(mixed $item): string
    {
        if (is_array($item)) {
            return trim((string) ($item['name'] ?? ''));
        }
        if (is_object($item)) {
            return trim((string) ($item->name ?? ''));
        }
        return '';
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
        if ($studlySingular === '') {
            return null;
        }

        $candidates = [
            'App\\Models\\' . $studlySingular,
            'App\\' . $studlySingular,
        ];

        foreach ($candidates as $cls) {
            if (class_exists($cls) && is_subclass_of($cls, Model::class)) {
                return $cls;
            }
        }

        if ($modelsDir !== '' && is_dir($modelsDir)) {
            $file = rtrim($modelsDir, '/\\') . DIRECTORY_SEPARATOR . $studlySingular . '.php';
            if (is_file($file)) {
                $candidate = 'App\\Models\\' . $studlySingular;
                if (class_exists($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
