<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DataSources;

use Bolbol\AnalyticsAssistant\Contracts\AnalyticsDataSource;
use Bolbol\AnalyticsAssistant\Contracts\Metric;
use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\DTOs\MetricQueryResult;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsAggregation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class DatabaseDataSource implements AnalyticsDataSource
{
    public function __construct(
        private readonly int $maxGroupedResults = 50,
        private readonly int $maxQueryLimit = 100,
        private readonly float $slowQueryThresholdMs = 500.0,
    ) {}

    public function sourceKey(): string
    {
        return 'database';
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $context
     */
    public function execute(
        Metric $metric,
        DateRange $range,
        array $filters = [],
        ?string $groupBy = null,
        ?string $sort = null,
        ?int $limit = null,
        array $context = []
    ): MetricQueryResult {
        if (!in_array($this->sourceKey(), $metric->supportedSources(), true)) {
            throw new InvalidArgumentException("Metric [{$metric->key()}] does not support database source.");
        }

        $allowedFilters = $metric->supportedFilters();
        $safeFilters = [];
        foreach ($filters as $filterKey => $filterValue) {
            if (!in_array((string) $filterKey, $allowedFilters, true)) {
                throw new InvalidArgumentException("Filter [{$filterKey}] is not registered for metric [{$metric->key()}].");
            }
            $safeFilters[(string) $filterKey] = $filterValue;
        }

        $safeGroupBy = null;
        if ($groupBy !== null && $groupBy !== '') {
            if (!in_array($groupBy, $metric->supportedGroupings(), true)) {
                throw new InvalidArgumentException("Grouping [{$groupBy}] is not registered for metric [{$metric->key()}].");
            }
            $safeGroupBy = $groupBy;
        }

        $effectiveLimit = $limit !== null
            ? min(max(1, $limit), $this->maxQueryLimit)
            : $this->maxGroupedResults;

        $startedAt = microtime(true);

        $query = $this->resolveBaseQuery($metric, $safeFilters, $context);
        $this->applyDateRange($query, $metric, $range);

        $aggregation = $this->resolveAggregation($metric);
        $targetColumn = $this->resolveTargetColumn($metric);

        $breakdown = [];
        $scalarValue = 0;

        if ($safeGroupBy !== null) {
            $groupColumn = $this->resolveGroupColumn($metric, $safeGroupBy);
            $groupedQuery = clone $query;
            $groupedQuery->select([
                DB::raw("{$groupColumn} as group_label"),
                $this->buildAggregateExpression($aggregation, $targetColumn),
            ])
                ->groupBy(DB::raw($groupColumn))
                ->limit(min($effectiveLimit, $this->maxGroupedResults));

            if ($sort === 'asc') {
                $groupedQuery->orderBy('agg_value', 'asc');
            } else {
                $groupedQuery->orderBy('agg_value', 'desc');
            }

            $rows = $groupedQuery->get();
            foreach ($rows as $row) {
                $val = is_numeric($row->agg_value ?? null) ? (float) $row->agg_value : 0.0;
                $scalarValue += $val;
                $breakdown[] = [
                    'label' => (string) ($row->group_label ?? 'unknown'),
                    'value' => $val,
                ];
            }
        } else {
            $aggQuery = clone $query;
            $aggQuery->select([$this->buildAggregateExpression($aggregation, $targetColumn)]);
            $row = $aggQuery->first();
            $rawVal = $row->agg_value ?? 0;
            $scalarValue = is_numeric($rawVal)
                ? (str_contains((string) $rawVal, '.') ? (float) $rawVal : (int) $rawVal)
                : 0;
        }

        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);
        Log::debug('analytics-assistant.database.query_executed', [
            'metric' => $metric->key(),
            'period' => $range->period->value,
            'duration_ms' => $durationMs,
        ]);

        if ($durationMs >= $this->slowQueryThresholdMs) {
            Log::warning('analytics-assistant.database.slow_query', [
                'metric' => $metric->key(),
                'period' => $range->period->value,
                'duration_ms' => $durationMs,
            ]);
        }

        $nowCairo = now()->timezone($range->timezone);

        return new MetricQueryResult(
            metricKey: $metric->key(),
            metricLabel: $metric->label('ar'),
            period: $range->period,
            periodLabel: $range->period->value,
            value: $scalarValue,
            breakdown: $breakdown,
            fromSnapshot: false,
            staleSnapshot: false,
            calculatedAtIso: $nowCairo->toIso8601String(),
            followUpChips: $this->buildPostReportChips($metric->key()),
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $context
     */
    private function resolveBaseQuery(Metric $metric, array $filters, array $context): Builder|QueryBuilder
    {
        if (method_exists($metric, 'query')) {
            $built = $metric->query($filters, $context);
            if ($built instanceof Builder || $built instanceof QueryBuilder) {
                return $built;
            }
        }

        throw new InvalidArgumentException("Metric [{$metric->key()}] must provide a query(array \$filters, array \$context) method for DatabaseDataSource.");
    }

    private function applyDateRange(Builder|QueryBuilder $query, Metric $metric, DateRange $range): void
    {
        $column = $metric->dateColumn();
        if (preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/', $column) !== 1) {
            throw new InvalidArgumentException("Invalid date column identifier [{$column}].");
        }

        $query->whereBetween($column, [
            $range->start->utc()->toDateTimeString(),
            $range->end->utc()->toDateTimeString(),
        ]);
    }

    private function resolveAggregation(Metric $metric): AnalyticsAggregation
    {
        if (method_exists($metric, 'aggregation')) {
            $agg = $metric->aggregation();
            if ($agg instanceof AnalyticsAggregation) {
                return $agg;
            }
        }

        return AnalyticsAggregation::COUNT;
    }

    private function resolveTargetColumn(Metric $metric): string
    {
        if (method_exists($metric, 'aggregateColumn')) {
            $col = (string) $metric->aggregateColumn();
            if ($col !== '' && preg_match('/^[A-Za-z0-9_*]+(\.[A-Za-z0-9_*]+)?$/', $col) === 1) {
                return $col;
            }
        }

        return '*';
    }

    private function resolveGroupColumn(Metric $metric, string $groupKey): string
    {
        if (method_exists($metric, 'groupColumns')) {
            $map = (array) $metric->groupColumns();
            if (isset($map[$groupKey]) && preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/', (string) $map[$groupKey]) === 1) {
                return (string) $map[$groupKey];
            }
        }

        if (preg_match('/^[A-Za-z0-9_]+$/', $groupKey) === 1) {
            return $groupKey;
        }

        throw new InvalidArgumentException("Unsafe grouping column [{$groupKey}].");
    }

    private function buildAggregateExpression(AnalyticsAggregation $aggregation, string $column): \Illuminate\Database\Query\Expression
    {
        return match ($aggregation) {
            AnalyticsAggregation::COUNT => DB::raw("COUNT({$column}) as agg_value"),
            AnalyticsAggregation::DISTINCT_COUNT => DB::raw("COUNT(DISTINCT {$column}) as agg_value"),
            AnalyticsAggregation::SUM => DB::raw("COALESCE(SUM({$column}), 0) as agg_value"),
            AnalyticsAggregation::AVG => DB::raw("COALESCE(AVG({$column}), 0) as agg_value"),
            AnalyticsAggregation::MIN => DB::raw("MIN({$column}) as agg_value"),
            AnalyticsAggregation::MAX => DB::raw("MAX({$column}) as agg_value"),
        };
    }

    /**
     * @return array<int, array{label: string, locale: string}>
     */
    private function buildPostReportChips(string $currentMetricKey): array
    {
        $catalog = [
            'published_vehicles' => [
                ['label' => 'كام عدد الإعلانات المنشورة (published ads) الشهر ده؟', 'locale' => 'ar-EG'],
                ['label' => 'إجمالي المعاملات (transactions) الشهر ده كام؟', 'locale' => 'ar-EG'],
                ['label' => 'قارن العربيات المنشورة الشهر ده بالشهر اللي فات', 'locale' => 'ar-EG'],
                ['label' => 'How many published ads this month?', 'locale' => 'en'],
            ],
            'published_products' => [
                ['label' => 'كام عدد الإعلانات المنشورة (published ads) الشهر ده؟', 'locale' => 'ar-EG'],
                ['label' => 'إجمالي المعاملات (transactions) الشهر ده كام؟', 'locale' => 'ar-EG'],
                ['label' => 'قارن المنتجات المنشورة الشهر ده بالشهر اللي فات', 'locale' => 'ar-EG'],
                ['label' => 'Show transactions for this month', 'locale' => 'en'],
            ],
            'published_ads' => [
                ['label' => 'إجمالي المعاملات (transactions) الشهر ده كام؟', 'locale' => 'ar-EG'],
                ['label' => 'عندنا كام طلب ترويج مستني؟', 'locale' => 'ar-EG'],
                ['label' => 'قارن اشتراكات التجار الشهر ده بالشهر اللي فات', 'locale' => 'ar-EG'],
            ],
        ];

        $default = [
            ['label' => 'كام عدد الإعلانات المنشورة (published ads) الشهر ده؟', 'locale' => 'ar-EG'],
            ['label' => 'إجمالي المعاملات (transactions) الشهر ده كام؟', 'locale' => 'ar-EG'],
            ['label' => 'قارن الشهر ده بالشهر اللي فات', 'locale' => 'ar-EG'],
        ];

        $chips = $catalog[$currentMetricKey] ?? $default;

        return array_values(array_filter(
            $chips,
            static fn (array $chip): bool => !str_contains($chip['label'], $currentMetricKey)
        ));
    }
}
