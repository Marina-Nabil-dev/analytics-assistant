<?php

declare(strict_types=1);

namespace Bolbol\AnalyticsAssistant\Contracts;

use Bolbol\AnalyticsAssistant\DTOs\DateRange;
use Bolbol\AnalyticsAssistant\Enums\AnalyticsPeriod;

interface PeriodResolver
{
    /**
     * @param array{start?: string, end?: string}|null $customRange
     */
    public function resolve(
        AnalyticsPeriod $period,
        ?string $timezone = null,
        ?array $customRange = null,
        bool $disallowFuture = true
    ): DateRange;
}
