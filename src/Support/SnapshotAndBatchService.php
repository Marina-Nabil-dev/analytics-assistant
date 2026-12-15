<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\Contracts\AnalyticsDataSource;
use Bolbol\AnalyticsAssistant\Contracts\Metric;
use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\DTOs\MetricQueryResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SnapshotAndBatchService
{
    public function __construct(
        private readonly AnalyticsDataSource $dataSource,
        private readonly TableCacheTtlPolicy $ttlPolicy,
    ) {}

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $context
     */
    public function resolveWithCache(
        Metric $metric,
        DateRange $range,
        array $filters = [],
        ?string $groupBy = null,
        ?string $sort = null,
        ?int $limit = null,
        array $context = [],
        ?int $overrideTtlSeconds = null,
    ): MetricQueryResult {
        $tableName = $this->resolveMetricTableName($metric);
        $ttl = $overrideTtlSeconds ?? $this->ttlPolicy->secondsForTable($tableName);
        $importId = isset($context['import_id']) ? (int) $context['import_id'] : null;

        ksort($filters);
        $filtersJson = json_encode($filters, JSON_UNESCAPED_UNICODE) ?: '{}';
        $filtersHash = hash('sha256', $filtersJson);

        $cacheKey = implode(':', [
            'analytics',
            $this->dataSource->sourceKey(),
            $metric->key(),
            'v' . $metric->version(),
            'imp_' . ($importId ?? 0),
            $range->period->value,
            $range->start->timestamp,
            $range->end->timestamp,
            $filtersHash,
            'grp_' . ($groupBy ?? 'none'),
        ]);

        $cached = Cache::get($cacheKey);
        if ($cached instanceof MetricQueryResult) {
            return new MetricQueryResult(
                metricKey: $cached->metricKey,
                metricLabel: $cached->metricLabel,
                period: $cached->period,
                periodLabel: $cached->periodLabel,
                value: $cached->value,
                previousValue: $cached->previousValue,
                percentageChange: $cached->percentageChange,
                breakdown: $cached->breakdown,
                fromSnapshot: true,
                staleSnapshot: false,
                calculatedAtIso: $cached->calculatedAtIso,
                followUpChips: $cached->followUpChips,
                error: $cached->error,
            );
        }

        $now = now();
        $snapshot = DB::table('analytics_metric_snapshots')
            ->where('cache_key', $cacheKey)
            ->where(function ($q) use ($now): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->first();

        if ($snapshot !== null) {
            $result = new MetricQueryResult(
                metricKey: $metric->key(),
                metricLabel: $metric->label('ar'),
                period: $range->period,
                periodLabel: $range->period->value,
                value: is_numeric($snapshot->value) ? (float) $snapshot->value : 0,
                fromSnapshot: true,
                staleSnapshot: false,
                calculatedAtIso: (string) $snapshot->calculated_at,
                followUpChips: [],
            );
            Cache::put($cacheKey, $result, $ttl);

            return $result;
        }

        $result = $this->dataSource->execute(
            metric: $metric,
            range: $range,
            filters: $filters,
            groupBy: $groupBy,
            sort: $sort,
            limit: $limit,
            context: $context,
        );

        $expiresAt = $now->copy()->addSeconds($ttl);

        DB::table('analytics_metric_snapshots')->updateOrInsert(
            ['cache_key' => $cacheKey],
            [
                'metric_key' => $metric->key(),
                'source' => $this->dataSource->sourceKey(),
                'import_id' => $importId,
                'period_key' => $range->period->value,
                'period_start' => $range->start->utc()->toDateTimeString(),
                'period_end' => $range->end->utc()->toDateTimeString(),
                'filters_json' => $filtersJson,
                'filters_hash' => $filtersHash,
                'grouping' => $groupBy,
                'value' => (float) $result->value,
                'metric_version' => $metric->version(),
                'calculated_at' => $now->toDateTimeString(),
                'expires_at' => $expiresAt->toDateTimeString(),
                'updated_at' => $now->toDateTimeString(),
                'created_at' => $now->toDateTimeString(),
            ]
        );

        Cache::put($cacheKey, $result, $ttl);

        return $result;
    }

    /**
     * Batches multiple conditional counts/sums on the same table and date range
     * into a single SQL query to minimize database load.
     *
     * @param array<int, array{key: string, column?: string, condition_col?: string, condition_val?: mixed, agg?: string}> $specs
     * @return array<string, float|int>
     */
    public function executeCombinedTableQuery(
        string $table,
        string $dateColumn,
        DateRange $range,
        array $specs,
    ): array {
        if ($specs === []) {
            return [];
        }

        $selects = [];
        $bindings = [];

        foreach ($specs as $spec) {
            $alias = preg_replace('/[^A-Za-z0-9_]/', '', (string) $spec['key']) ?: 'metric';
            $agg = strtoupper((string) ($spec['agg'] ?? 'COUNT'));
            $col = preg_replace('/[^A-Za-z0-9_*]/', '', (string) ($spec['column'] ?? '*')) ?: '*';

            if (!empty($spec['condition_col'])) {
                $condCol = preg_replace('/[^A-Za-z0-9_]/', '', (string) $spec['condition_col']) ?: 'id';
                $condVal = $spec['condition_val'] ?? 1;

                if ($agg === 'SUM') {
                    $selects[] = "COALESCE(SUM(CASE WHEN {$condCol} = ? THEN {$col} ELSE 0 END), 0) as {$alias}";
                } else {
                    $selects[] = "COALESCE(SUM(CASE WHEN {$condCol} = ? THEN 1 ELSE 0 END), 0) as {$alias}";
                }
                $bindings[] = $condVal;
            } else {
                $selects[] = $agg === 'SUM'
                    ? "COALESCE(SUM({$col}), 0) as {$alias}"
                    : "COUNT({$col}) as {$alias}";
            }
        }

        $row = DB::table($table)
            ->selectRaw(implode(', ', $selects), $bindings)
            ->whereBetween($dateColumn, [
                $range->start->utc()->toDateTimeString(),
                $range->end->utc()->toDateTimeString(),
            ])
            ->first();

        $output = [];
        foreach ($specs as $spec) {
            $alias = preg_replace('/[^A-Za-z0-9_]/', '', (string) $spec['key']) ?: 'metric';
            $raw = $row->{$alias} ?? 0;
            $output[$spec['key']] = is_numeric($raw)
                ? (str_contains((string) $raw, '.') ? (float) $raw : (int) $raw)
                : 0;
        }

        return $output;
    }

    private function resolveMetricTableName(Metric $metric): string
    {
        if (method_exists($metric, 'tableName')) {
            return (string) $metric->tableName();
        }

        $dateCol = $metric->dateColumn();
        if (str_contains($dateCol, '.')) {
            return explode('.', $dateCol)[0];
        }

        return $metric->key();
    }
}
