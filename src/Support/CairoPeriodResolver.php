<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Support;

use Bolbol\AnalyticsAssistant\Contracts\PeriodResolver;
use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class CairoPeriodResolver implements PeriodResolver
{
    public function __construct(
        private readonly string $defaultTimezone = 'Africa/Cairo',
        private readonly int $maxCustomRangeDays = 366,
    ) {}

    public function resolve(
        AnalyticsPeriod $period,
        ?string $timezone = null,
        ?array $customRange = null,
        bool $disallowFuture = true
    ): DateRange {
        $tz = $timezone ?: $this->defaultTimezone;
        $now = CarbonImmutable::now($tz);

        return match ($period) {
            AnalyticsPeriod::TODAY => new DateRange($period, $now->startOfDay(), $now->endOfDay(), $tz, true),
            AnalyticsPeriod::YESTERDAY => new DateRange($period, $now->subDay()->startOfDay(), $now->subDay()->endOfDay(), $tz, true),
            AnalyticsPeriod::CURRENT_WEEK => new DateRange($period, $now->startOfWeek(CarbonImmutable::SATURDAY)->startOfDay(), $now->endOfWeek(CarbonImmutable::FRIDAY)->endOfDay(), $tz, true),
            AnalyticsPeriod::PREVIOUS_WEEK => new DateRange($period, $now->subWeek()->startOfWeek(CarbonImmutable::SATURDAY)->startOfDay(), $now->subWeek()->endOfWeek(CarbonImmutable::FRIDAY)->endOfDay(), $tz, true),
            AnalyticsPeriod::CURRENT_MONTH => new DateRange($period, $now->startOfMonth()->startOfDay(), $now->endOfMonth()->endOfDay(), $tz, true),
            AnalyticsPeriod::MONTH_TO_DATE => new DateRange($period, $now->startOfMonth()->startOfDay(), $now, $tz, false),
            AnalyticsPeriod::PREVIOUS_MONTH => new DateRange($period, $now->subMonthNoOverflow()->startOfMonth()->startOfDay(), $now->subMonthNoOverflow()->endOfMonth()->endOfDay(), $tz, true),
            AnalyticsPeriod::CURRENT_QUARTER => new DateRange($period, $now->firstOfQuarter()->startOfDay(), $now->lastOfQuarter()->endOfDay(), $tz, true),
            AnalyticsPeriod::PREVIOUS_QUARTER => new DateRange($period, $now->subQuarterNoOverflow()->firstOfQuarter()->startOfDay(), $now->subQuarterNoOverflow()->lastOfQuarter()->endOfDay(), $tz, true),
            AnalyticsPeriod::CURRENT_YEAR => new DateRange($period, $now->startOfYear()->startOfDay(), $now->endOfYear()->endOfDay(), $tz, true),
            AnalyticsPeriod::YEAR_TO_DATE => new DateRange($period, $now->startOfYear()->startOfDay(), $now, $tz, false),
            AnalyticsPeriod::PREVIOUS_YEAR => new DateRange($period, $now->subYearNoOverflow()->startOfYear()->startOfDay(), $now->subYearNoOverflow()->endOfYear()->endOfDay(), $tz, true),
            AnalyticsPeriod::LAST_7_DAYS => new DateRange($period, $now->subDays(6)->startOfDay(), $now->endOfDay(), $tz, true),
            AnalyticsPeriod::LAST_30_DAYS => new DateRange($period, $now->subDays(29)->startOfDay(), $now->endOfDay(), $tz, true),
            AnalyticsPeriod::CUSTOM_DATE_RANGE => $this->resolveCustomRange($customRange, $tz, $now, $disallowFuture),
        };
    }

    /**
     * @param array{start?: string, end?: string}|null $customRange
     */
    private function resolveCustomRange(?array $customRange, string $tz, CarbonImmutable $now, bool $disallowFuture): DateRange
    {
        if (empty($customRange['start']) || empty($customRange['end'])) {
            throw new InvalidArgumentException('Custom date range requires both start and end dates.');
        }

        $start = CarbonImmutable::parse($customRange['start'], $tz)->startOfDay();
        $end = CarbonImmutable::parse($customRange['end'], $tz)->endOfDay();

        if ($start->greaterThan($end)) {
            throw new InvalidArgumentException('Start date must be before or equal to end date.');
        }

        if (($start->diffInDays($end) + 1) > $this->maxCustomRangeDays) {
            throw new InvalidArgumentException("Custom date range exceeds maximum allowed {$this->maxCustomRangeDays} days.");
        }

        if ($disallowFuture && $end->greaterThan($now)) {
            $end = $now;
        }

        return new DateRange(AnalyticsPeriod::CUSTOM_DATE_RANGE, $start, $end, $tz, true);
    }
}
