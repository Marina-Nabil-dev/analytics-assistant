<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\DataSources;

use Bolbol\AnalyticsAssistant\Contracts\AnalyticsDataSource;
use Bolbol\AnalyticsAssistant\Contracts\Metric;
use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\DTOs\MetricQueryResult;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ExcelDataSource implements AnalyticsDataSource
{
    public function __construct(
        private readonly int $maxGroupedResults = 50,
    ) {}

    public function sourceKey(): string
    {
        return 'excel';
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
            throw new InvalidArgumentException("Metric [{$metric->key()}] does not support Excel source.");
        }

        $importId = isset($context['import_id']) && $context['import_id'] !== null
            ? (int) $context['import_id']
            : (int) (DB::table('analytics_imports')
                ->where('status', 'completed')
                ->orderByDesc('version')
                ->orderByDesc('id')
                ->value('id') ?? 0);

        if ($importId <= 0) {
            throw new InvalidArgumentException('No completed Excel import batch found for analytics query.');
        }

        $allowedFilters = $metric->supportedFilters();
        $query = DB::table('analytics_import_rows')->where('import_id', $importId);

        foreach ($filters as $filterKey => $filterValue) {
            $key = (string) $filterKey;
            if (!in_array($key, $allowedFilters, true)) {
                throw new InvalidArgumentException("Filter [{$key}] is not registered for metric [{$metric->key()}].");
            }

            if (in_array($key, ['status', 'dealer_id'], true)) {
                $query->where($key, '=', $filterValue);
            }
        }

        $query->whereNotNull('occurred_at')
            ->where('occurred_at', '>=', $range->start->toDateString())
            ->where('occurred_at', '<=', $range->end->toDateString());

        $breakdown = [];
        $scalarValue = 0;

        if ($groupBy !== null && $groupBy !== '') {
            if (!in_array($groupBy, $metric->supportedGroupings(), true)) {
                throw new InvalidArgumentException("Grouping [{$groupBy}] is not registered for metric [{$metric->key()}].");
            }

            $groupCol = in_array($groupBy, ['status', 'dealer_id'], true) ? $groupBy : 'status';
            $aggExpr = $metric->key() === 'revenue'
                ? DB::raw('COALESCE(SUM(amount), 0) as agg_value')
                : DB::raw('COUNT(*) as agg_value');

            $grouped = (clone $query)
                ->select([$groupCol . ' as group_label', $aggExpr])
                ->groupBy($groupCol)
                ->orderBy('agg_value', $sort === 'asc' ? 'asc' : 'desc')
                ->limit(min($limit ?? $this->maxGroupedResults, $this->maxGroupedResults))
                ->get();

            foreach ($grouped as $row) {
                $val = is_numeric($row->agg_value ?? null) ? (float) $row->agg_value : 0.0;
                $scalarValue += $val;
                $breakdown[] = [
                    'label' => (string) ($row->group_label ?? 'unknown'),
                    'value' => $val,
                ];
            }
        } else {
            $aggExpr = $metric->key() === 'revenue'
                ? DB::raw('COALESCE(SUM(amount), 0) as agg_value')
                : DB::raw('COUNT(*) as agg_value');

            $row = (clone $query)->select([$aggExpr])->first();
            $rawVal = $row->agg_value ?? 0;
            $scalarValue = is_numeric($rawVal)
                ? (str_contains((string) $rawVal, '.') ? (float) $rawVal : (int) $rawVal)
                : 0;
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
            followUpChips: [
                ['label' => 'كام عدد الإعلانات المنشورة (published ads) الشهر ده؟', 'locale' => 'ar-EG'],
                ['label' => 'إجمالي المعاملات (transactions) الشهر ده كام؟', 'locale' => 'ar-EG'],
                ['label' => 'قارن الشهر ده بالشهر اللي فات', 'locale' => 'ar-EG'],
            ],
        );
    }
}
