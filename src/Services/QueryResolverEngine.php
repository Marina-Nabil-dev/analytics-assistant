<?php

namespace Bolbol\AnalyticsAssistant\Services;

use Bolbol\AnalyticsAssistant\Agents\AnalyticsIntentAgent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class QueryResolverEngine
{
    private const ALLOWED_OPERATORS = ['=', '!=', '>', '>=', '<', '<='];

    private const ALLOWED_WINDOWS = ['today', 'this_week', 'last_7_days', 'last_30_days', 'all'];

    /**
     * @param  array<string, array<string, mixed>>  $inspectedTables
     * @return array<string, mixed>
     */
    public function resolve(string $question, array $inspectedTables): array
    {
        $normalizedKey = 'analytics_assistant:intent:' . sha1(mb_strtolower(trim($question)) . ':' . md5(json_encode(array_keys($inspectedTables))));
        $intentTtl = (int) config('analytics-assistant.intent_cache_ttl_minutes', 43200);

        $intent = Cache::remember($normalizedKey, now()->addMinutes($intentTtl), function () use ($question, $inspectedTables) {
            $manifest = $this->buildCompactManifest($inspectedTables);

            $provider = config('analytics-assistant.ai.provider');
            $model = config('analytics-assistant.ai.model');
            $failover = config('analytics-assistant.ai.failover_providers', []);
            $timeout = (int) config('analytics-assistant.ai.timeout', 20);

            $agent = new AnalyticsIntentAgent($manifest);

            $promptProviders = ! empty($failover)
                ? array_values(array_filter(array_merge([$provider], $failover)))
                : $provider;

            $response = $agent->prompt(
                prompt: $question,
                provider: $promptProviders,
                model: $model,
                timeout: $timeout,
            );

            return $response->toArray();
        });

        $status = $intent['status'] ?? 'out_of_scope';

        if ($status === 'ambiguous') {
            $candidates = array_values(array_filter(
                $intent['clarification_tables'] ?? [],
                fn ($t) => isset($inspectedTables[$t])
            ));

            return [
                'status' => 'ambiguous',
                'candidates' => $candidates,
                'intent' => $intent,
            ];
        }

        if ($status !== 'resolved') {
            return [
                'status' => 'out_of_scope',
                'count' => null,
                'intent' => $intent,
            ];
        }

        $table = $intent['table'] ?? null;
        if (! is_string($table) || ! isset($inspectedTables[$table])) {
            return [
                'status' => 'out_of_scope',
                'count' => null,
                'intent' => $intent,
            ];
        }

        $tableConfig = $inspectedTables[$table];
        $modelClass = $tableConfig['model'] ?? null;

        if (! is_string($modelClass) || ! class_exists($modelClass)) {
            return [
                'status' => 'out_of_scope',
                'count' => null,
                'intent' => $intent,
            ];
        }

        /** @var Builder $query */
        $query = $modelClass::query();

        $appliedScopes = [];
        $allowedScopes = $tableConfig['scopes'] ?? [];
        foreach (($intent['scopes'] ?? []) as $scope) {
            if (! is_string($scope)) {
                continue;
            }
            $scopeName = array_is_list($allowedScopes) ? $scope : (isset($allowedScopes[$scope]) ? $scope : null);
            if ($scopeName !== null) {
                $method = 'scope' . str($scopeName)->studly();
                if (method_exists($query->getModel(), $method)) {
                    $query->{$scopeName}();
                    $appliedScopes[] = $scopeName;
                }
            }
        }

        $appliedConditions = [];
        $allowedColumns = $tableConfig['columns'] ?? [];
        foreach (($intent['conditions'] ?? []) as $condition) {
            if (! is_array($condition)) {
                continue;
            }
            $column = $condition['column'] ?? null;
            $operator = $condition['operator'] ?? null;
            $value = $condition['value'] ?? null;

            $isValidColumn = is_string($column) && (
                in_array($column, $allowedColumns, true) || array_key_exists($column, $allowedColumns)
            );

            if ($isValidColumn && is_string($operator) && in_array($operator, self::ALLOWED_OPERATORS, true) && $value !== null) {
                $query->where($column, $operator, $value);
                $appliedConditions[] = [
                    'column' => $column,
                    'operator' => $operator,
                    'value' => $value,
                ];
            }
        }

        $timeWindow = in_array($intent['time_window'] ?? 'all', self::ALLOWED_WINDOWS, true)
            ? $intent['time_window']
            : 'all';

        $dateColumn = $tableConfig['date_column'] ?? 'created_at';
        $this->applyTimeWindow($query, $dateColumn, $timeWindow);

        return [
            'status' => 'resolved',
            'table' => $table,
            'count' => $query->count(),
            'scopes' => $appliedScopes,
            'conditions' => $appliedConditions,
            'time_window' => $timeWindow,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $inspectedTables
     */
    protected function buildCompactManifest(array $inspectedTables): string
    {
        $maxTables = (int) config('analytics-assistant.manifest_max_tables', 10);
        $sliced = array_slice($inspectedTables, 0, $maxTables, true);

        $compact = [];
        foreach ($sliced as $tableName => $meta) {
            $scopes = $meta['scopes'] ?? [];
            $scopeList = array_is_list($scopes) ? $scopes : array_keys($scopes);

            $columns = $meta['columns'] ?? [];
            $columnList = array_is_list($columns) ? $columns : array_keys($columns);

            $compact[$tableName] = [
                'label_ar' => $meta['label_ar'] ?? $tableName,
                'label_en' => $meta['label_en'] ?? $tableName,
                'description' => $meta['description'] ?? '',
                'date_column' => $meta['date_column'] ?? 'created_at',
                'scopes' => $scopeList,
                'columns' => $columnList,
            ];
        }

        return (string) json_encode($compact, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    protected function applyTimeWindow(Builder $query, string $dateColumn, string $timeWindow): void
    {
        $now = Carbon::now();

        match ($timeWindow) {
            'today' => $query->where($dateColumn, '>=', $now->copy()->startOfDay()),
            'this_week' => $query->where($dateColumn, '>=', $now->copy()->startOfWeek()),
            'last_7_days' => $query->where($dateColumn, '>=', $now->copy()->subDays(7)),
            'last_30_days' => $query->where($dateColumn, '>=', $now->copy()->subDays(30)),
            default => null,
        };
    }
}
